<?php

namespace App\Actions\Facturation;

use App\Enums\StatutDevis;
use App\Models\Devis;
use DomainException;

/**
 * Supprime un devis non converti. Le devis n'étant pas une pièce comptable, son numéro
 * reste inutilisé.
 */
class SupprimerDevis
{
    public function handle(Devis $devis): void
    {
        if ($devis->statut === StatutDevis::Converti || $devis->facture()->exists()) {
            throw new DomainException(__('devis.errors.delete_converted'));
        }

        $devis->delete();
    }
}
