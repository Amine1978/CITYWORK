<?php

namespace App\Jobs;

use App\Models\FactureElectronique;
use App\Services\ElFatoora\ElFatoora;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Prépare, signe et dépose une pièce chez El Fatoora (TTN). Les incidents sont enregistrés
 * sur la pièce (statut « Erreur ») et repris par la commande citywork:elfatoora.
 */
class EnvoyerElFatoora implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $suiviId) {}

    public function uniqueId(): string
    {
        return (string) $this->suiviId;
    }

    public function handle(ElFatoora $elfatoora): void
    {
        $suivi = FactureElectronique::query()->find($this->suiviId);
        if ($suivi) {
            $elfatoora->envoyer($suivi);
        }
    }
}
