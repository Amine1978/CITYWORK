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

    public function prefixe(): string
    {
        return match ($this) {
            self::Facture => 'FA',
            self::Devis => 'DV',
            self::Avoir => 'AV',
        };
    }
}
