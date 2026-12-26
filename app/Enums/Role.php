<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Accueil = 'accueil';
    case Comptable = 'comptable';
    case Client = 'client';

    public function label(): string
    {
        return __('roles.'.$this->value);
    }

    public function description(): string
    {
        return __('roles.descriptions.'.$this->value);
    }

    /**
     * Rôles du personnel (accès au back-office).
     *
     * @return list<self>
     */
    public static function staff(): array
    {
        return [self::Admin, self::Accueil, self::Comptable];
    }

    /**
     * La double authentification est proposée à ces rôles.
     */
    public function offersTwoFactor(): bool
    {
        return in_array($this, [self::Admin, self::Comptable], true);
    }

    /**
     * Permissions accordées à chaque rôle. L'administrateur reçoit tout sauf l'accès au portail client.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => array_filter(
                Permission::cases(),
                fn (Permission $p) => $p !== Permission::PortailAcces,
            ),
            self::Accueil => [
                Permission::TableauDeBordVoir,
                Permission::ClientsVoir,
                Permission::ProspectsGerer,
                Permission::DossiersGerer,
                Permission::CourrierVoir,
                Permission::CourrierGerer,
                Permission::DemandesGerer,
                Permission::VisiteursGerer,
                Permission::BureauxVoir,
                Permission::BureauxGerer,
                Permission::FlexPointer,
                Permission::ServicesVoir,
                Permission::ConsommationsSaisir,
            ],
            self::Comptable => [
                Permission::TableauDeBordVoir,
                Permission::ClientsVoir,
                Permission::FormulesVoir,
                Permission::ContratsVoir,
                Permission::BureauxVoir,
                Permission::CourrierVoir,
                Permission::FacturesVoir,
                Permission::ServicesVoir,
                Permission::DepensesVoir,
                Permission::DepensesGerer,
                Permission::ReglementsGerer,
                Permission::ReglementsSupprimer,
                Permission::RapprochementGerer,
                Permission::JournauxVoir,
                Permission::ExportsVoir,
                Permission::ComptabiliteExporter,
            ],
            self::Client => [Permission::PortailAcces],
        };
    }
}
