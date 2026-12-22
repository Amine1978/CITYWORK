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
}
