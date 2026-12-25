<?php

namespace App\Services\Paiement;

use App\Models\PaiementEnLigne;
use Illuminate\Support\Facades\Cache;

/**
 * Prestataire fictif : une page de CITYWORK joue le rôle de la page de paiement
 * (boutons « paiement accepté » ou « refusé »). Pour tester le parcours sans contrat.
 */
class Simulation implements Prestataire
{
    public static function cle(PaiementEnLigne $paiement): string
    {
        return 'paiement-simulation:'.$paiement->uuid;
    }

    public function initier(PaiementEnLigne $paiement, array $contexte): Initiation
    {
        return new Initiation(route('paiement.simulation', $paiement), 'SIM-'.strtoupper(substr($paiement->uuid, 0, 8)));
    }

    public function verifier(PaiementEnLigne $paiement): Verification
    {
        return match (Cache::get(self::cle($paiement))) {
            'paye' => new Verification(Verification::PAYE, $paiement->montant->millimes, 'simulation'),
            'echoue' => new Verification(Verification::ECHOUE, null, null, __('paiements.simulation.refused')),
            default => new Verification(Verification::EN_ATTENTE),
        };
    }

    public function pret(): bool
    {
        return true;
    }
}
