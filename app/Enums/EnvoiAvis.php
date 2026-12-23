<?php

namespace App\Enums;

/**
 * Envoi par e-mail d'un avis d'échéance.
 */
enum EnvoiAvis: string
{
    case EnCours = 'en_cours';
    case Envoye = 'envoye';
    case Echec = 'echec';
    case SansEmail = 'sans_email';

    public function label(): string
    {
        return __('avis.envoi.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Envoye => 'success',
            self::EnCours => 'info',
            self::Echec => 'danger',
            self::SansEmail => 'warning',
        };
    }
}
