<?php

namespace App\Enums;

/**
 * État affiché d'un devis : le statut stocké, plus l'expiration calculée.
 */
enum EtatDevis: string
{
    case EnAttente = 'en_attente';
    case Expire = 'expire';
    case Converti = 'converti';

    public function label(): string
    {
        return __('devis.etats.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::EnAttente => 'primary',
            self::Expire => 'neutral',
            self::Converti => 'success',
        };
    }
}
