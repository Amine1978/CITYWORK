<?php

namespace App\Enums;

/**
 * État d'une ligne de relevé bancaire dans le rapprochement.
 */
enum StatutLigneReleve: string
{
    /** Crédit à affecter à une facture (avec ou sans suggestion). */
    case ATraiter = 'a_traiter';
    /** Chèque ou traite déjà saisi, reconnu et marqué rapproché à l'import. */
    case Rapprochee = 'rapprochee';
    /** Règlement créé à partir de la ligne. */
    case Validee = 'validee';
    /** Même date, montant et référence qu'une ligne déjà importée. */
    case Doublon = 'doublon';
    /** Écartée par l'utilisateur. */
    case Ignoree = 'ignoree';

    public function label(): string
    {
        return __('rapprochement.statuts.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::ATraiter => 'warning',
            self::Rapprochee, self::Validee => 'success',
            self::Doublon => 'danger',
            self::Ignoree => 'neutral',
        };
    }

    public function estTraitee(): bool
    {
        return $this !== self::ATraiter;
    }
}
