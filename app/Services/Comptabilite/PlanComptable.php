<?php

namespace App\Services\Comptabilite;

use App\Models\Centre;
use App\Models\DepenseCategorie;

/**
 * Comptes et journaux de l'export comptable : plan tunisien standard (config) complété
 * par les réglages du centre.
 */
final class PlanComptable
{
    public const COMPTES = ['ventes', 'tva', 'timbre', 'banque', 'caisse', 'cheques', 'effets', 'retenues', 'cautions', 'en_ligne', 'frais_bancaires',
        'tva_deductible', 'fournisseurs', 'effets_a_payer', 'retenues_operees'];

    public const JOURNAUX = ['ventes', 'achats', 'banque', 'caisse', 'od'];

    /** @var array<string, string>|null comptes de charge => nom de la catégorie de dépense */
    private ?array $categories = null;

    /**
     * @return array{comptes: array<string, string>, journaux: array<string, string>, comptes_attente: bool, collectif_clients: string}
     */
    public function reglages(?Centre $centre = null): array
    {
        /** @var array{comptes: array<string, string>, journaux: array<string, string>, comptes_attente: bool} $defaut */
        $defaut = config('citywork.comptabilite');
        $centre ??= Centre::current();
        $perso = is_array($centre->comptabilite) ? $centre->comptabilite : [];

        $comptes = [];
        foreach (self::COMPTES as $cle) {
            $comptes[$cle] = (string) (filled($perso['comptes'][$cle] ?? null) ? $perso['comptes'][$cle] : $defaut['comptes'][$cle]);
        }
        $journaux = [];
        foreach (self::JOURNAUX as $cle) {
            $journaux[$cle] = (string) (filled($perso['journaux'][$cle] ?? null) ? $perso['journaux'][$cle] : $defaut['journaux'][$cle]);
        }

        return [
            'comptes' => $comptes,
            'journaux' => $journaux,
            'comptes_attente' => (bool) ($perso['comptes_attente'] ?? $defaut['comptes_attente']),
            'collectif_clients' => (string) ($perso['collectif_clients'] ?? ''),
        ];
    }

    /**
     * Intitulé d'un compte pour les formats qui le demandent (FEC, Ciel).
     */
    public function intitule(string $compte, ?string $tiers = null): string
    {
        $cle = array_search($compte, $this->reglages()['comptes'], true);

        if ($cle !== false) {
            return __('comptabilite.accounts.'.$cle);
        }
        $this->categories ??= DepenseCategorie::query()->orderByDesc('position')->pluck('nom', 'compte')->all();

        return $this->categories[$compte] ?? $tiers ?? $compte;
    }

    public function compte(string $cle): string
    {
        return $this->reglages()['comptes'][$cle];
    }

    public function journal(string $cle): string
    {
        return $this->reglages()['journaux'][$cle];
    }
}
