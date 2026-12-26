<?php

namespace App\Enums;

/**
 * Activité du centre à laquelle se rattache une ligne de vente (analyse du chiffre d'affaires).
 */
enum Activite: string
{
    case Domiciliation = 'domiciliation';
    case Bureaux = 'bureaux';
    case Flex = 'flex';
    case Salles = 'salles';
    case Services = 'services';

    public function label(): string
    {
        return __('direction.activites.'.$this->value);
    }

    /** Activité d'une pièce dont les lignes ne portent pas de formule. */
    public static function duType(TypeFacture $type): self
    {
        return match ($type) {
            TypeFacture::Salle => self::Salles,
            TypeFacture::Carnet => self::Flex,
            default => self::Services,
        };
    }
}
