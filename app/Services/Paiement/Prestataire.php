<?php

namespace App\Services\Paiement;

use App\Models\PaiementEnLigne;

/**
 * Passerelle de paiement en ligne : crée la session de paiement et vérifie son état
 * directement auprès du prestataire (jamais sur la seule foi d'une redirection).
 */
interface Prestataire
{
    /**
     * @param  array{retour: string, webhook: string, description: string, nom: string, email: string|null, telephone: string|null}  $contexte
     */
    public function initier(PaiementEnLigne $paiement, array $contexte): Initiation;

    public function verifier(PaiementEnLigne $paiement): Verification;

    /** Identifiants renseignés (affichage dans Paramètres). */
    public function pret(): bool;
}
