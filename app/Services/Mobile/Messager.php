<?php

namespace App\Services\Mobile;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envoi d'un SMS ou d'un message WhatsApp par le connecteur configuré (simulation par défaut).
 * Les numéros sont au format international (E.164).
 */
class Messager
{
    public const SMS = 'sms';

    public const WHATSAPP = 'whatsapp';

    public function fournisseur(string $canal): string
    {
        return (string) config('citywork.mobile.'.$canal, 'simulation');
    }

    public function envoyer(string $canal, string $numero, string $message): Resultat
    {
        $fournisseur = $this->fournisseur($canal);
        try {
            return match ([$canal, $fournisseur]) {
                [self::SMS, 'twilio'] => $this->twilio($numero, $message, false),
                [self::WHATSAPP, 'twilio'] => $this->twilio($numero, $message, true),
                [self::WHATSAPP, 'meta'] => $this->meta($numero, $message),
                [self::SMS, 'http'] => $this->http($numero, $message),
                default => $this->simuler($canal, $numero, $message),
            };
        } catch (Throwable $e) {
            return Resultat::echec($e->getMessage());
        }
    }

    /**
     * Normalise un numéro : 8 chiffres tunisiens → +216XXXXXXXX ; 00 → + ; espaces retirés.
     * Renvoie null si le numéro n'est pas valide.
     */
    public static function normaliser(?string $numero): ?string
    {
        $n = preg_replace('/[\s().-]/', '', (string) $numero) ?? '';
        if ($n === '') {
            return null;
        }
        if (str_starts_with($n, '00')) {
            $n = '+'.substr($n, 2);
        }
        if (preg_match('/^\d{8}$/', $n)) {
            $n = config('citywork.mobile.indicatif', '+216').$n;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $n) ? $n : null;
    }

    /** Connecteurs réellement configurés (pour l'affichage dans Paramètres). */
    public function pret(string $canal): bool
    {
        return match ($this->fournisseur($canal)) {
            'twilio' => filled(config('citywork.mobile.twilio.sid')) && filled(config('citywork.mobile.twilio.token'))
                && filled(config('citywork.mobile.twilio.'.($canal === self::SMS ? 'sms_from' : 'whatsapp_from'))),
            'meta' => filled(config('citywork.mobile.meta.token')) && filled(config('citywork.mobile.meta.phone_number_id')),
            'http' => filled(config('citywork.mobile.http.url')),
            default => true,
        };
    }

    private function simuler(string $canal, string $numero, string $message): Resultat
    {
        Log::info('Message '.$canal.' simulé', ['numero' => $numero, 'message' => $message]);

        return new Resultat(Resultat::SIMULE, 'simulation');
    }

    private function twilio(string $numero, string $message, bool $whatsapp): Resultat
    {
        $c = (array) config('citywork.mobile.twilio');
        $from = (string) ($whatsapp ? $c['whatsapp_from'] : $c['sms_from']);
        $r = Http::asForm()->timeout(15)->withBasicAuth((string) $c['sid'], (string) $c['token'])
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode((string) $c['sid']).'/Messages.json', [
                'To' => $whatsapp ? 'whatsapp:'.$numero : $numero,
                'From' => $whatsapp && ! str_starts_with($from, 'whatsapp:') ? 'whatsapp:'.$from : $from,
                'Body' => $message,
            ]);

        return $r->successful() ? Resultat::envoye($r->json('sid')) : Resultat::echec($this->erreur($r, 'message'));
    }

    private function meta(string $numero, string $message): Resultat
    {
        $c = (array) config('citywork.mobile.meta');
        $r = Http::withToken((string) $c['token'])->timeout(15)
            ->post('https://graph.facebook.com/'.$c['version'].'/'.$c['phone_number_id'].'/messages', [
                'messaging_product' => 'whatsapp',
                'to' => ltrim($numero, '+'),
                'type' => 'template',
                'template' => [
                    'name' => $c['template'],
                    'language' => ['code' => $c['langue']],
                    'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $message]]]],
                ],
            ]);

        return $r->successful() ? Resultat::envoye($r->json('messages.0.id')) : Resultat::echec($this->erreur($r, 'error.message'));
    }

    private function http(string $numero, string $message): Resultat
    {
        $c = (array) config('citywork.mobile.http');
        $donnees = [$c['champ_destinataire'] => $numero, $c['champ_message'] => $message, $c['champ_expediteur'] => $c['expediteur']];
        $requete = Http::timeout(15)->when(filled($c['token']), fn ($h) => $h->withToken((string) $c['token']));
        $r = strtoupper((string) $c['methode']) === 'GET' ? $requete->get((string) $c['url'], $donnees) : $requete->post((string) $c['url'], $donnees);

        return $r->successful() ? Resultat::envoye((string) ($r->json('id') ?? $r->json('message_id') ?? '')) : Resultat::echec($this->erreur($r, 'message'));
    }

    private function erreur(Response $r, string $cle): string
    {
        return 'HTTP '.$r->status().' : '.(string) ($r->json($cle) ?? mb_substr($r->body(), 0, 300));
    }
}
