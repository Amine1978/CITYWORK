<?php

namespace App\Services;

use App\Jobs\EnvoyerAvisMobile;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Courrier;
use App\Models\EnvoiNotification;
use App\Notifications\CourrierRecu;
use App\Support\Fmt;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Avis au client sur les canaux qu'il a choisis (e-mail, SMS, WhatsApp) : courrier reçu ou
 * scan disponible. Chaque envoi est inscrit au journal des envois.
 */
class AvisCourrier
{
    public const RECU = 'recu';

    public const SCAN = 'scan';

    /**
     * @return list<string> canaux utilisés
     */
    public function notifier(Courrier $courrier, string $evenement = self::RECU): array
    {
        $courrier->loadMissing('client');
        $client = $courrier->client;
        $canaux = $client->canauxAvis();
        $texte = $this->texte($courrier, $evenement);

        foreach ($canaux as $canal) {
            if ($canal === 'email') {
                $this->email($client, $courrier, $evenement, $texte);
            } else {
                EnvoyerAvisMobile::dispatch($client->id, $courrier->id, $canal, (string) $client->mobile, $texte);
            }
        }
        if ($canaux !== []) {
            $courrier->forceFill(['notifie_le' => now()])->saveQuietly();
        }

        return $canaux;
    }

    /** Message court (SMS / WhatsApp, une ligne de l'e-mail). */
    public function texte(Courrier $courrier, string $evenement): string
    {
        $centre = Centre::current();
        $type = mb_strtolower($courrier->type->label());
        $de = $courrier->expediteur ? ' '.__('courrier.sms.from', ['expediteur' => $courrier->expediteur]) : '';

        return $evenement === self::SCAN
            ? __('courrier.sms.scan', ['centre' => $centre->nom, 'type' => $type, 'de' => $de, 'date' => Fmt::date($courrier->recu_le), 'lien' => route('portal.courrier')])
            : __('courrier.sms.recu', ['centre' => $centre->nom, 'type' => $type, 'de' => $de, 'date' => Fmt::date($courrier->recu_le)]);
    }

    private function email(Client $client, Courrier $courrier, string $evenement, string $texte): void
    {
        $statut = 'envoye';
        $erreur = null;
        try {
            Notification::route('mail', [(string) $client->email => $client->contact ?: $client->raison_sociale])
                ->notify(new CourrierRecu($courrier, $evenement === self::SCAN));
        } catch (Throwable $e) {
            [$statut, $erreur] = ['echec', mb_substr($e->getMessage(), 0, 500)];
        }
        EnvoiNotification::query()->create([
            'client_id' => $client->id, 'courrier_id' => $courrier->id, 'canal' => 'email', 'fournisseur' => (string) config('mail.default'),
            'destinataire' => (string) $client->email, 'message' => $texte, 'statut' => $statut, 'erreur' => $erreur,
        ]);
    }
}
