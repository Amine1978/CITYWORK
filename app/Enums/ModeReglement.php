<?php

namespace App\Enums;

enum ModeReglement: string
{
    case Especes = 'especes';
    case Cheque = 'cheque';
    case Virement = 'virement';
    case Carte = 'carte';
    case EnLigne = 'en_ligne';
    case Traite = 'traite';
    case RetenueSource = 'retenue';
    case Caution = 'caution';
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
            self::EnLigne => 'globe-alt',
            self::Traite => 'document-text',
            self::RetenueSource => 'receipt-percent',
            self::Caution => 'shield-check',
            self::Autre => 'ellipsis-horizontal-circle',
        };
    }

    /** Chèque ou traite : le numéro est obligatoire. */
    public function exigeNumero(): bool
    {
        return $this === self::Cheque || $this === self::Traite;
    }

    /**
     * Retenue à la source : le client retient une part de la facture et la verse à l'État ;
     * il remet un certificat de retenue. Ni caisse ni banque, pas de rapprochement.
     */
    public function estRetenue(): bool
    {
        return $this === self::RetenueSource;
    }

    /**
     * Dépôt de garantie imputé sur une facture : créé seulement au solde de la caution,
     * jamais saisi à la main.
     */
    public function estCaution(): bool
    {
        return $this === self::Caution;
    }

    /**
     * Paiement en ligne (Konnect, Flouci, ClicToPay…) : créé seulement à la confirmation du
     * prestataire, jamais saisi à la main.
     */
    public function estEnLigne(): bool
    {
        return $this === self::EnLigne;
    }

    /**
     * Modes proposés à la saisie d'un règlement.
     *
     * @return list<self>
     */
    public static function saisissables(): array
    {
        return array_values(array_filter(self::cases(), fn (self $m) => $m !== self::Caution && $m !== self::EnLigne));
    }

    public function exigeEcheance(): bool
    {
        return $this === self::Traite;
    }
}
