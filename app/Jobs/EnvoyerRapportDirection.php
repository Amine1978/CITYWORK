<?php

namespace App\Jobs;

use App\Mail\RapportDirectionMail;
use App\Models\RapportEnvoi;
use App\Services\Direction\PeriodeDirection;
use App\Services\Direction\RapportDirection;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Prépare le rapport de direction en PDF et l'envoie à ses destinataires : un seul message,
 * pour qu'une nouvelle tentative ne l'envoie pas deux fois aux premiers.
 */
class EnvoyerRapportDirection implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public RapportEnvoi $envoi) {}

    public function handle(RapportDirection $rapport): void
    {
        $periode = PeriodeDirection::pour($this->envoi->mois);
        Mail::to($this->envoi->destinataires)->send(new RapportDirectionMail(
            $periode, $rapport->synthese($periode), $rapport->pdf($periode), $rapport->fichier($periode).'.pdf',
        ));

        $this->envoi->update(['statut' => RapportEnvoi::ENVOYE, 'envoye_le' => now(), 'erreur' => null]);
    }

    public function failed(Throwable $e): void
    {
        $this->envoi->update(['statut' => RapportEnvoi::ECHEC, 'erreur' => mb_substr($e->getMessage(), 0, 250)]);
    }
}
