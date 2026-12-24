<?php

namespace App\Console\Commands;

use App\Services\Dossiers;
use Illuminate\Console\Command;

/**
 * Relance quotidienne des dossiers de domiciliation incomplets ou à renouveler.
 */
class RelancerDossiers extends Command
{
    protected $signature = 'citywork:dossiers';

    protected $description = 'Relance les clients domiciliés dont le dossier est incomplet ou à renouveler';

    public function handle(Dossiers $dossiers): int
    {
        $r = $dossiers->relancesAutomatiques();
        $this->info(__('dossiers.command.done', ['relances' => $r['relances'], 'ignores' => $r['ignores']]));

        return self::SUCCESS;
    }
}
