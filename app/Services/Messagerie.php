<?php

namespace App\Services;

use App\Mail\TestMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Configuration d'envoi des e-mails (lue depuis config/mail.php, donc depuis le .env) et
 * e-mail de test envoyé immédiatement, hors file d'attente, pour vérifier le serveur SMTP.
 */
final class Messagerie
{
    /**
     * @return array{mailer: string, hote: string|null, port: int|null, chiffrement: string, identifiant: bool, expediteur: string|null, nom: string|null, mode_test: bool}
     */
    public function configuration(): array
    {
        $mailer = (string) config('mail.default');
        $conf = (array) config('mail.mailers.'.$mailer, []);
        $hote = isset($conf['host']) ? (string) $conf['host'] : null;
        $port = isset($conf['port']) ? (int) $conf['port'] : null;

        return [
            'mailer' => $mailer,
            'hote' => $hote,
            'port' => $port,
            'chiffrement' => $this->chiffrement($conf, $port),
            'identifiant' => filled($conf['username'] ?? null),
            'expediteur' => config('mail.from.address'),
            'nom' => config('mail.from.name'),
            'mode_test' => $this->estModeTest($mailer, $hote, $port),
        ];
    }

    /**
     * Envoie l'e-mail de test sans passer par la file d'attente.
     *
     * @throws \RuntimeException message lisible si le serveur refuse l'envoi
     */
    public function envoyerTest(string $destinataire, ?User $par = null): void
    {
        try {
            Mail::to($destinataire)->send(new TestMail($this->configuration(), $par?->name));
        } catch (Throwable $e) {
            throw new \RuntimeException($this->resumer($e), previous: $e);
        }

        activity('parametres')->causedBy($par)
            ->withProperties(['destinataire' => $destinataire, 'serveur' => $this->configuration()['hote']])
            ->log('E-mail de test envoyé');
    }

    /**
     * E-mails capturés localement (Mailpit, journal, tableau) : aucun envoi réel.
     */
    private function estModeTest(string $mailer, ?string $hote, ?int $port): bool
    {
        return in_array($mailer, ['log', 'array'], true)
            || ($mailer === 'smtp' && in_array($hote, ['127.0.0.1', 'localhost', 'mailpit'], true) && $port === 1025);
    }

    /**
     * @param  array<string, mixed>  $conf
     */
    private function chiffrement(array $conf, ?int $port): string
    {
        $scheme = $conf['scheme'] ?? null;

        return match (true) {
            $scheme === 'smtps' || $port === 465 => 'SSL/TLS',
            $port === 587 => 'STARTTLS',
            default => __('messagerie.none'),
        };
    }

    /**
     * Première ligne du message d'erreur du transport, sans trace.
     */
    private function resumer(Throwable $e): string
    {
        $message = trim(strtok($e->getMessage(), "\n") ?: $e->getMessage());

        return mb_strimwidth($message, 0, 300, '…');
    }
}
