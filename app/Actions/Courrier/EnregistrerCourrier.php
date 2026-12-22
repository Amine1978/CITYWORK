<?php

namespace App\Actions\Courrier;

use App\Enums\TypeCourrier;
use App\Models\Client;
use App\Models\Courrier;
use App\Notifications\CourrierRecu;
use Illuminate\Support\Facades\Notification;

class EnregistrerCourrier
{
    /**
     * Enregistre une réception et prévient le client par e-mail si demandé.
     */
    public function handle(Client $client, TypeCourrier $type, string $recuLe, ?string $expediteur = null, bool $notifier = false): Courrier
    {
        $courrier = $client->courriers()->create([
            'type' => $type,
            'recu_le' => $recuLe,
            'expediteur' => filled($expediteur) ? trim($expediteur) : null,
        ]);

        if ($notifier && filled($client->email)) {
            Notification::route('mail', [$client->email => $client->contact ?: $client->raison_sociale])
                ->notify(new CourrierRecu($courrier));
            $courrier->update(['notifie_le' => now()]);
        }

        return $courrier;
    }
}
