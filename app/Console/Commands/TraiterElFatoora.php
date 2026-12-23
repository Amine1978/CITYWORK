<?php

namespace App\Console\Commands;

use App\Enums\StatutElFatoora;
use App\Models\FactureElectronique;
use App\Services\ElFatoora\ElFatoora;
use Illuminate\Console\Command;

/**
 * Suivi périodique El Fatoora : consulte TTN pour les pièces déposées, envoie les pièces en
 * attente et retente les envois en erreur (dans la limite des tentatives).
 */
class TraiterElFatoora extends Command
{
    protected $signature = 'citywork:elfatoora';

    protected $description = 'Consulte TTN (El Fatoora) et envoie les factures électroniques en attente';

    public function handle(ElFatoora $elfatoora): int
    {
        if (! $elfatoora->actif()) {
            $this->info('El Fatoora désactivé (ELFATOORA_ACTIF=false).');

            return self::SUCCESS;
        }

        $consultees = 0;
        foreach (FactureElectronique::query()->where('statut', StatutElFatoora::Envoyee)->orderBy('id')->lazyById() as $suivi) {
            $elfatoora->consulter($suivi);
            $consultees++;
        }

        $envoyees = 0;
        $max = (int) config('citywork.elfatoora.tentatives_max');
        foreach (FactureElectronique::query()
            ->where(fn ($q) => $q->where('statut', StatutElFatoora::EnAttente)
                ->orWhere(fn ($e) => $e->where('statut', StatutElFatoora::Erreur)->where('tentatives', '<', $max)))
            ->orderBy('id')->lazyById() as $suivi) {
            $elfatoora->envoyer($suivi);
            $envoyees++;
        }

        $this->info("El Fatoora : {$consultees} pièce(s) consultée(s), {$envoyees} envoi(s) traité(s).");

        return self::SUCCESS;
    }
}
