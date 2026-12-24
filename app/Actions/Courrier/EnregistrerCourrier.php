<?php

namespace App\Actions\Courrier;

use App\Enums\TypeCourrier;
use App\Models\Client;
use App\Models\Courrier;
use App\Services\AvisCourrier;
use App\Services\Numerisation;
use Illuminate\Http\UploadedFile;

class EnregistrerCourrier
{
    public function __construct(
        private readonly AvisCourrier $avis,
        private readonly Numerisation $numerisation,
    ) {}

    /**
     * Enregistre une réception. Numérisation d'office si le client l'a choisie (ou si un
     * scan est joint) ; avis sur les canaux du client si demandé : « scan disponible » quand
     * le scan est joint, sinon « courrier reçu ».
     *
     * @param  list<UploadedFile>  $scans
     */
    public function handle(Client $client, TypeCourrier $type, string $recuLe, ?string $expediteur = null, bool $notifier = false, array $scans = []): Courrier
    {
        $courrier = $client->courriers()->create([
            'type' => $type,
            'recu_le' => $recuLe,
            'expediteur' => filled($expediteur) ? trim($expediteur) : null,
            'scan_statut' => $client->numerisation_auto || $scans !== [] ? Courrier::SCAN_DEMANDE : null,
            'scan_demande_le' => $client->numerisation_auto || $scans !== [] ? now() : null,
        ]);

        if ($scans !== []) {
            return $this->numerisation->joindre($courrier, $scans, notifier: $notifier);
        }
        if ($notifier) {
            $this->avis->notifier($courrier, AvisCourrier::RECU);
        }

        return $courrier->refresh();
    }
}
