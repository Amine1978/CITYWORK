<?php

namespace App\Enums;

use App\Models\Centre;

enum ModeleFacture: string
{
    case Classique = 'classique';
    case Moderne = 'moderne';
    case Sobre = 'sobre';

    public function label(): string
    {
        return __('factures.modeles.'.$this->value);
    }

    public static function parDefaut(): self
    {
        return self::tryFrom((string) Centre::current()->modele_facture) ?? self::Classique;
    }
}
