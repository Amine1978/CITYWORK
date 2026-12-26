<?php

namespace App\Enums;

/**
 * État affiché d'un contrat, calculé à partir de ses dates et de son statut.
 */
enum EtatContrat: string
{
    case AVenir = 'a_venir';
    case Actif = 'actif';
    case BientotExpire = 'bientot_expire';
    case Expire = 'expire';
    case Renouvele = 'renouvele';
    case Annule = 'annule';
    case Resilie = 'resilie';
    case Modifie = 'modifie';

    public function color(): string
    {
        return match ($this) {
            self::AVenir => 'info',
            self::Actif => 'success',
            self::BientotExpire => 'warning',
            self::Expire => 'danger',
            self::Renouvele => 'neutral',
            self::Annule => 'neutral',
            self::Resilie => 'warning',
            self::Modifie => 'neutral',
        };
    }
}
