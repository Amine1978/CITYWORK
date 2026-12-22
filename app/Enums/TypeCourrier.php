<?php

namespace App\Enums;

enum TypeCourrier: string
{
    case Lettre = 'lettre';
    case Recommande = 'recommande';
    case Colis = 'colis';

    public function label(): string
    {
        return __('courrier.types.'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Lettre => 'envelope',
            self::Recommande => 'envelope-open',
            self::Colis => 'cube',
        };
    }
}
