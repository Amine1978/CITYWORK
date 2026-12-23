<?php

namespace App\Enums;

/**
 * État d'un avis d'échéance : émis ou annulé. Le suivi de l'envoi (EnvoiAvis) et la pièce
 * émise ensuite pour le mois (facture ou mémoire) s'y ajoutent à l'affichage.
 */
enum StatutAvis: string
{
    case Emis = 'emis';
    case Annule = 'annule';
}
