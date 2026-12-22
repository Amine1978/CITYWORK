<?php

namespace App\Enums;

enum StatutFacture: string
{
    case APayer = 'a_payer';
    case Partiel = 'partiel';
    case Payee = 'payee';
    case Annulee = 'annulee';

    public function label(): string
    {
        return __('factures.statuts.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::APayer => 'warning',
            self::Partiel => 'info',
            self::Payee => 'success',
            self::Annulee => 'neutral',
        };
    }

    public function estOuverte(): bool
    {
        return $this === self::APayer || $this === self::Partiel;
    }

    /**
     * @return list<string>
     */
    public static function ouvertes(): array
    {
        return [self::APayer->value, self::Partiel->value];
    }
}
