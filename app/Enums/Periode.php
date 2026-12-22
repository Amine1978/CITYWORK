<?php

namespace App\Enums;

/**
 * Période de saisie du prix d'une formule. La facturation est toujours mensuelle,
 * sur l'équivalent mensuel = prix × périodes par an ÷ 12.
 */
enum Periode: string
{
    case Jour = 'jour';
    case Semaine = 'semaine';
    case Mois = 'mois';
    case Trimestre = 'trimestre';
    case Semestre = 'semestre';
    case Annee = 'annee';

    public function parAn(): int
    {
        return match ($this) {
            self::Jour => 365,
            self::Semaine => 52,
            self::Mois => 12,
            self::Trimestre => 4,
            self::Semestre => 2,
            self::Annee => 1,
        };
    }

    public function label(): string
    {
        return __('formules.periodes.'.$this->value);
    }

    /** « / mois », « / an »… */
    public function suffix(): string
    {
        return __('formules.par.'.$this->value);
    }
}
