<?php

namespace App\Enums;

enum StatutDepense: string
{
    /** Préparée par une dépense récurrente : ne compte nulle part avant confirmation. */
    case Brouillon = 'brouillon';
    case APayer = 'a_payer';
    case Partiel = 'partiel';
    case Payee = 'payee';

    public function label(): string
    {
        return __('depenses.statuts.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Brouillon => 'info',
            self::APayer, self::Partiel => 'warning',
            self::Payee => 'success',
        };
    }

    /**
     * @return list<string>
     */
    public static function ouverts(): array
    {
        return [self::APayer->value, self::Partiel->value];
    }
}
