<?php

namespace App\Console\Commands;

use App\Services\PaiementsEnLigne;
use Illuminate\Console\Command;

/**
 * Vérifie auprès du prestataire les paiements en ligne restés en attente.
 */
class VerifierPaiements extends Command
{
    protected $signature = 'citywork:paiements';

    protected $description = 'Vérifie les paiements en ligne en attente auprès du prestataire';

    public function handle(PaiementsEnLigne $paiements): int
    {
        $s = $paiements->verifierEnAttente();
        $this->info("Paiements vérifiés : {$s['verifies']} · confirmés : {$s['payes']} · abandonnés : {$s['abandonnes']}");

        return self::SUCCESS;
    }
}
