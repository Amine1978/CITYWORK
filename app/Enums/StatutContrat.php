<?php

namespace App\Enums;

/**
 * Statut enregistré d'un contrat. Un contrat renouvelé reste en base (historique)
 * et pointe vers son successeur.
 */
enum StatutContrat: string
{
    case Actif = 'actif';
    case Renouvele = 'renouvele';

    /** Contrat annulé avant son début (annulation de la réservation) : jamais facturé. */
    case Annule = 'annule';

    /** Contrat résilié : il prend fin à la date de sortie (date_fin), facturé jusque-là. */
    case Resilie = 'resilie';

    /** Période close par un avenant : le contrat se poursuit dans la période suivante (successeur). */
    case Modifie = 'modifie';
}
