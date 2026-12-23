<?php

namespace App\Enums;

/**
 * Pièces numérotées : préfixe et compteur annuel propre à chaque type.
 */
enum TypeDocument: string
{
    case Facture = 'facture';
    case Devis = 'devis';
    case Avoir = 'avoir';
    case Memoire = 'memoire';
    case AvisEcheance = 'avis'; // colonne type sur 12 caractères

    public function prefixe(): string
    {
        return match ($this) {
            self::Facture => 'FA',
            self::Devis => 'DV',
            self::Avoir => 'AV',
            self::Memoire => 'MR',
            self::AvisEcheance => 'AE',
        };
    }
}
