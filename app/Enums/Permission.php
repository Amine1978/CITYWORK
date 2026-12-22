<?php

namespace App\Enums;

/**
 * Permissions fines (spatie/laravel-permission). Les valeurs servent de noms en base.
 */
enum Permission: string
{
    case TableauDeBordVoir = 'tableau-de-bord.voir';

    case ParametresGerer = 'parametres.gerer';
    case UtilisateursGerer = 'utilisateurs.gerer';
    case AuditVoir = 'audit.voir';

    case FormulesVoir = 'formules.voir';
    case FormulesGerer = 'formules.gerer';

    case ClientsVoir = 'clients.voir';
    case ClientsGerer = 'clients.gerer';

    case ContratsVoir = 'contrats.voir';
    case ContratsGerer = 'contrats.gerer';

    case BureauxVoir = 'bureaux.voir';
    case BureauxGerer = 'bureaux.gerer';

    case CourrierVoir = 'courrier.voir';
    case CourrierGerer = 'courrier.gerer';

    case FacturesVoir = 'factures.voir';
    case FacturesGerer = 'factures.gerer';

    case ReglementsGerer = 'reglements.gerer';
    case RapprochementGerer = 'rapprochement.gerer';
    case JournauxVoir = 'journaux.voir';
    case ExportsVoir = 'exports.voir';
    case RelancesGerer = 'relances.gerer';

    case PortailAcces = 'portail.acces';
}
