<?php

namespace App\Console\Commands;

use App\Services\Visiteurs;
use Illuminate\Console\Command;

/**
 * Registre des visiteurs : annonces non honorées, départs non pointés, anonymisation.
 */
class EntretenirVisiteurs extends Command
{
    protected $signature = 'citywork:visiteurs';

    protected $description = 'Clôt la journée du registre des visiteurs et anonymise les fiches anciennes';

    public function handle(Visiteurs $visiteurs): int
    {
        $this->info(__('visiteurs.command.done', $visiteurs->entretien()));

        return self::SUCCESS;
    }
}
