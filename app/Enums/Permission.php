<?php

namespace App\Enums;

/**
 * Permissions fines (spatie/laravel-permission). Les valeurs servent de noms en base.
 * Chaque utilisateur reçoit celles de son rôle, ajustables une à une (DroitsUtilisateurs).
 */
enum Permission: string
{
    case TableauDeBordVoir = 'tableau-de-bord.voir';
    case DirectionVoir = 'direction.voir';
    case ObjectifsGerer = 'objectifs.gerer';

    case ParametresGerer = 'parametres.gerer';
    case CharteGerer = 'charte.gerer';
    case ModelesGerer = 'modeles.gerer';
    case UtilisateursGerer = 'utilisateurs.gerer';
    case AuditVoir = 'audit.voir';
    case SauvegardesGerer = 'sauvegardes.gerer';

    case FormulesVoir = 'formules.voir';
    case FormulesGerer = 'formules.gerer';

    case ClientsVoir = 'clients.voir';
    case ClientsGerer = 'clients.gerer';
    case ClientsSupprimer = 'clients.supprimer';
    case ProspectsGerer = 'prospects.gerer';

    case ContratsVoir = 'contrats.voir';
    case ContratsGerer = 'contrats.gerer';
    case ContratsSigner = 'contrats.signature';
    case DossiersGerer = 'dossiers.gerer';

    case BureauxVoir = 'bureaux.voir';
    case BureauxGerer = 'bureaux.gerer';
    case SallesGerer = 'salles.gerer';
    case FlexPointer = 'flex.pointer';
    case FlexGerer = 'flex.gerer';

    case CourrierVoir = 'courrier.voir';
    case CourrierGerer = 'courrier.gerer';
    case DemandesGerer = 'demandes.gerer';
    case VisiteursGerer = 'visiteurs.gerer';

    case FacturesVoir = 'factures.voir';
    case FacturesGerer = 'factures.gerer';
    case FacturesAnnuler = 'factures.annuler';
    case DevisGerer = 'devis.gerer';
    case AvisGerer = 'avis.gerer';
    case ServicesVoir = 'services.voir';
    case ConsommationsSaisir = 'consommations.saisir';
    case ServicesGerer = 'services.gerer';
    case ElFatooraEnvoyer = 'elfatoora.envoyer';
    case RelancesGerer = 'relances.gerer';

    case DepensesVoir = 'depenses.voir';
    case DepensesGerer = 'depenses.gerer';
    case ReglementsGerer = 'reglements.gerer';
    case ReglementsSupprimer = 'reglements.supprimer';
    case RapprochementGerer = 'rapprochement.gerer';
    case JournauxVoir = 'journaux.voir';
    case ExportsVoir = 'exports.voir';
    case ComptabiliteExporter = 'comptabilite.exporter';

    case PortailAcces = 'portail.acces';

    /** Rubrique de la grille des droits. */
    public function rubrique(): string
    {
        return match ($this) {
            self::TableauDeBordVoir, self::DirectionVoir, self::ObjectifsGerer => 'pilotage',
            self::ClientsVoir, self::ClientsGerer, self::ClientsSupprimer, self::ProspectsGerer,
            self::ContratsVoir, self::ContratsGerer, self::ContratsSigner, self::DossiersGerer,
            self::FormulesVoir, self::FormulesGerer => 'clients',
            self::BureauxVoir, self::BureauxGerer, self::SallesGerer, self::FlexPointer, self::FlexGerer,
            self::CourrierVoir, self::CourrierGerer, self::DemandesGerer, self::VisiteursGerer => 'espaces',
            self::FacturesVoir, self::FacturesGerer, self::FacturesAnnuler, self::DevisGerer,
            self::AvisGerer, self::ElFatooraEnvoyer, self::RelancesGerer,
            self::ServicesVoir, self::ConsommationsSaisir, self::ServicesGerer => 'facturation',
            self::DepensesVoir, self::DepensesGerer,
            self::ReglementsGerer, self::ReglementsSupprimer, self::RapprochementGerer,
            self::JournauxVoir, self::ExportsVoir, self::ComptabiliteExporter => 'tresorerie',
            self::ParametresGerer, self::CharteGerer, self::ModelesGerer,
            self::UtilisateursGerer, self::AuditVoir, self::SauvegardesGerer => 'administration',
            self::PortailAcces => 'portail',
        };
    }

    public function label(): string
    {
        return $this->texte('label');
    }

    public function description(): string
    {
        return $this->texte('description');
    }

    /** Les noms contiennent un point : lecture directe du tableau de traduction. */
    private function texte(string $cle): string
    {
        $textes = trans('droits.permissions');

        return is_array($textes) && isset($textes[$this->value][$cle]) ? (string) $textes[$this->value][$cle] : $this->value;
    }

    /**
     * Droits du personnel, ajustables utilisateur par utilisateur (hors accès au portail).
     *
     * @return list<self>
     */
    public static function personnel(): array
    {
        $personnel = [];
        foreach (self::cases() as $p) {
            if ($p !== self::PortailAcces) {
                $personnel[] = $p;
            }
        }

        return $personnel;
    }
}
