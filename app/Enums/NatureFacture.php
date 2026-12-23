<?php

namespace App\Enums;

/**
 * Nature d'une pièce de vente : mémoire de règlement (avant paiement) ou facture.
 */
enum NatureFacture: string
{
    case Memoire = 'memoire';
    case Facture = 'facture';

    public function label(): string
    {
        return __('factures.natures.'.$this->value);
    }
}
