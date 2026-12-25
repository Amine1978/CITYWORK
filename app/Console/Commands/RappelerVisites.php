<?php

namespace App\Console\Commands;

use App\Services\Prospects;
use Illuminate\Console\Command;

/**
 * Rappel par e-mail, la veille, des visites des locaux prévues le lendemain.
 */
class RappelerVisites extends Command
{
    protected $signature = 'citywork:visites';

    protected $description = 'Rappelle aux prospects leur visite prévue demain';

    public function handle(Prospects $prospects): int
    {
        $n = $prospects->rappels();
        $this->info(trans_choice('prospects.command.done', $n, ['count' => $n]));

        return self::SUCCESS;
    }
}
