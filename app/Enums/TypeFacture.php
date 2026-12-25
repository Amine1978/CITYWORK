<?php

namespace App\Enums;

enum TypeFacture: string
{
    /** Facture mensuelle d'abonnement : une seule par client et par mois. */
    case Abonnement = 'abonnement';

    /** Facture issue d'un devis : ne compte pas comme facture d'abonnement. */
    case Devis = 'devis';

    /** Facture d'une réservation de salle de réunion : hors abonnement mensuel. */
    case Salle = 'salle';

    /** Facture des seules consommations de services (impression, café…) : hors abonnement. */
    case Services = 'services';

    /** Facture de la vente d'un carnet flex : hors abonnement. */
    case Carnet = 'carnet';

    public function label(): string
    {
        return __('factures.types.'.$this->value);
    }
}
