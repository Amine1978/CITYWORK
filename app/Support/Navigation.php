<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Menu du back-office. Chaque module ajoute ses entrées ici ; une entrée n'apparaît
 * que si sa route existe et si l'utilisateur a la permission requise.
 */
final class Navigation
{
    /**
     * @return list<array{section: string, items: list<array{label: string, route: string, icon: string, active: string}>}>
     */
    public static function for(?User $user): array
    {
        // Sans compte, ou double authentification à activer d'abord : aucun menu.
        if (! $user || $user->deuxFacteursBloque()) {
            return [];
        }

        $sections = [
            'pilotage' => [
                ['dashboard', 'home', Permission::TableauDeBordVoir, 'dashboard'],
                ['direction.index', 'chart-bar-square', Permission::DirectionVoir, 'direction.*'],
            ],
            'gestion' => [
                ['prospects.index', 'user-plus', Permission::ProspectsGerer, 'prospects.*'],
                ['clients.index', 'users', Permission::ClientsVoir, 'clients.*'],
                ['contrats.index', 'document-text', Permission::ContratsVoir, 'contrats.*'],
                ['formules.index', 'squares-2x2', Permission::FormulesVoir, 'formules.*'],
                ['bureaux.index', 'building-office-2', Permission::BureauxVoir, 'bureaux.*'],
                ['salles.index', 'presentation-chart-bar', Permission::BureauxVoir, 'salles.*'],
                ['flex.index', 'ticket', Permission::FlexPointer, 'flex.*'],
                ['dossiers.index', 'folder-open', Permission::ClientsVoir, 'dossiers.*'],
                ['courrier.index', 'envelope', Permission::CourrierVoir, 'courrier.*'],
                ['demandes.index', 'wrench-screwdriver', Permission::DemandesGerer, 'demandes.*'],
                ['visiteurs.index', 'identification', Permission::VisiteursGerer, 'visiteurs.*'],
            ],
            'facturation' => [
                ['factures.index', 'document-currency-euro', Permission::FacturesVoir, 'factures.*'],
                ['devis.index', 'clipboard-document-list', Permission::FacturesVoir, 'devis.*'],
                ['avis.index', 'calendar-days', Permission::FacturesVoir, 'avis.*'],
                ['services.index', 'shopping-bag', Permission::ServicesVoir, 'services.*'],
                ['elfatoora.index', 'shield-check', Permission::FacturesVoir, 'elfatoora.*'],
                ['relances.index', 'bell-alert', Permission::RelancesGerer, 'relances.*'],
            ],
            'tresorerie' => [
                ['depenses.index', 'shopping-cart', Permission::DepensesVoir, 'depenses.*'],
                ['journal.index', 'banknotes', Permission::JournauxVoir, 'journal.*'],
                ['effets.index', 'credit-card', Permission::JournauxVoir, 'effets.*'],
                ['retenues.index', 'receipt-percent', Permission::JournauxVoir, 'retenues.*'],
                ['paiements.index', 'globe-alt', Permission::JournauxVoir, 'paiements.*'],
                ['depots.index', 'shield-check', Permission::JournauxVoir, 'depots.*'],
                ['rapprochement.index', 'arrows-right-left', Permission::RapprochementGerer, 'rapprochement.*'],
                ['comptabilite.export', 'calculator', Permission::ComptabiliteExporter, 'comptabilite.*'],
            ],
            'administration' => [
                // Une seule entrée « Paramètres » (onglets : centre, facturation… charte, modèles) ;
                // la charte et les modèles n'apparaissent seuls que sans le droit Paramètres.
                ['parametres', 'cog-6-tooth', Permission::ParametresGerer, 'parametres|centre.*|charte.*|modeles.*|sauvegardes.*'],
                ['charte.edit', 'swatch', Permission::CharteGerer, 'charte.*', Permission::ParametresGerer],
                ['modeles.edit', 'document-text', Permission::ModelesGerer, 'modeles.*', Permission::ParametresGerer],
                ['sauvegardes.index', 'server-stack', Permission::SauvegardesGerer, 'sauvegardes.*', Permission::ParametresGerer],
                ['users.index', 'user-group', Permission::UtilisateursGerer, 'users.*'],
                ['audit.index', 'finger-print', Permission::AuditVoir, 'audit.*'],
            ],
        ];

        $menu = [];
        foreach ($sections as $section => $entries) {
            $items = [];
            foreach ($entries as $entry) {
                [$route, $icon, $permission, $active] = $entry;
                $saufSi = $entry[4] ?? null;
                if (Route::has($route) && $user->can($permission->value) && ! ($saufSi !== null && $user->can($saufSi->value))) {
                    $items[] = [
                        'label' => __('nav.'.$route),
                        'route' => $route,
                        'icon' => $icon,
                        'active' => explode('|', $active),
                    ];
                }
            }
            if ($items) {
                $menu[] = ['section' => __('nav.sections.'.$section), 'items' => $items];
            }
        }

        return $menu;
    }
}
