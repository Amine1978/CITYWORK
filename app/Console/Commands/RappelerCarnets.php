<?php

namespace App\Console\Commands;

use App\Services\CarnetsFlex;
use Illuminate\Console\Command;

/**
 * Rappel quotidien aux clients dont un carnet flex expire bientôt avec un solde.
 */
class RappelerCarnets extends Command
{
    protected $signature = 'citywork:carnets';

    protected $description = 'Prévient les clients dont un carnet flex expire bientôt';

    public function handle(CarnetsFlex $carnets): int
    {
        $r = $carnets->rappels();
        $this->info(__('flex.command.done', ['rappels' => $r['rappels'], 'ignores' => $r['ignores']]));

        return self::SUCCESS;
    }
}
