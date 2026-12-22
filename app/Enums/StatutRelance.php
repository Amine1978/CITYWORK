<?php

namespace App\Enums;

enum StatutRelance: string
{
    case EnFile = 'en_file';
    case Envoyee = 'envoyee';
    case Echec = 'echec';

    public function label(): string
    {
        return __('relances.statuts.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::EnFile => 'info',
            self::Envoyee => 'success',
            self::Echec => 'danger',
        };
    }
}
