<?php

namespace App\Enums;

enum StatutCourrier: string
{
    case Recu = 'recu';
    case Remis = 'remis';

    public function label(): string
    {
        return __('courrier.statuts.'.$this->value);
    }

    public function color(): string
    {
        return $this === self::Recu ? 'warning' : 'success';
    }
}
