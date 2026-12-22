<?php

namespace App\Enums;

/**
 * Niveaux de relance, selon le nombre de relances déjà envoyées pour la facture.
 */
enum NiveauRelance: int
{
    case Rappel = 1;
    case DeuxiemeRappel = 2;
    case DernierAvis = 3;

    /** Niveau suivant après $envoyees relances (le dernier avis se répète). */
    public static function apres(int $envoyees): self
    {
        return self::from(min(max($envoyees + 1, 1), 3));
    }

    public function label(): string
    {
        return __('relances.niveaux.'.$this->value.'.label');
    }

    public function color(): string
    {
        return match ($this) {
            self::Rappel => 'info',
            self::DeuxiemeRappel => 'warning',
            self::DernierAvis => 'danger',
        };
    }
}
