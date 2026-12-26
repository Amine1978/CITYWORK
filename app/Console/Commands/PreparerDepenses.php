<?php

namespace App\Console\Commands;

use App\Services\Depenses\Depenses;
use Illuminate\Console\Command;

class PreparerDepenses extends Command
{
    protected $signature = 'citywork:depenses';

    protected $description = 'Prépare les dépenses récurrentes du mois, à confirmer';

    public function handle(Depenses $depenses): int
    {
        $n = $depenses->preparer();
        $this->info(trans_choice('depenses.recurrentes.prepared', $n, ['count' => $n]));

        return self::SUCCESS;
    }
}
