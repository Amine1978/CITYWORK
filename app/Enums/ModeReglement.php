<?php

namespace App\Enums;

enum ModeReglement: string
{
    case Especes = 'especes';
    case Cheque = 'cheque';
    case Virement = 'virement';
    case Carte = 'carte';
    case Traite = 'traite';
    case Autre = 'autre';

    public function label(): string
    {
        return __('factures.modes.'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Especes => 'banknotes',
            self::Cheque => 'pencil-square',
            self::Virement => 'arrows-right-left',
            self::Carte => 'credit-card',
            self::Traite => 'document-text',
            self::Autre => 'ellipsis-horizontal-circle',
        };
    }

    /** Chèque ou traite : le numéro est obligatoire. */
    public function exigeNumero(): bool
    {
        return $this === self::Cheque || $this === self::Traite;
    }

    public function exigeEcheance(): bool
    {
        return $this === self::Traite;
    }
}
