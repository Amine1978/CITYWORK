<?php

namespace App\Console\Commands;

use App\Services\Direction\EnvoiRapport;
use Illuminate\Console\Command;

/**
 * Rapport de direction du mois écoulé, envoyé une fois au début du mois.
 */
class EnvoyerRapportDirection extends Command
{
    protected $signature = 'citywork:rapport-direction';

    protected $description = 'Envoie le rapport de direction du mois écoulé (une fois, du 1er au 7)';

    public function handle(EnvoiRapport $envoi): int
    {
        $r = $envoi->automatique();
        $this->info($r !== null ? __('direction.command.done', ['mois' => $r->mois, 'nombre' => count($r->destinataires)]) : __('direction.command.nothing'));

        return self::SUCCESS;
    }
}
