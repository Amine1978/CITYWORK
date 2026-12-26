<?php

namespace App\Services\Direction;

use App\Enums\Activite;
use App\Enums\NatureFacture;
use App\Enums\StatutFacture;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Chiffre d'affaires HT = factures émises (date de facture), hors factures annulées, moins
 * les avoirs partiels à leur date. Un mémoire de règlement n'est pas du chiffre d'affaires
 * tant qu'il n'est pas édité en facture. Calculs en millimes.
 *
 * @phpstan-type Part array{cle: string, libelle: string, montant: Money, part: float}
 */
final class ChiffreAffaires
{
    public function total(CarbonImmutable $du, CarbonImmutable $au): Money
    {
        return Money::ofMillimes((int) $this->factures($du, $au)->sum('factures.total_ht') - (int) $this->avoirs($du, $au)->sum('avoirs.total_ht'));
    }

    /**
     * CA de chaque mois de l'année, en millimes, janvier d'abord ; après $jusqua : 0.
     *
     * @return list<int>
     */
    public function parMois(int $annee, ?CarbonImmutable $jusqua = null): array
    {
        $du = CarbonImmutable::create($annee, 1, 1)->startOfDay();
        $au = $du->endOfYear()->startOfDay();
        $au = $jusqua !== null ? $au->min($jusqua) : $au;
        $mois = array_fill(1, 12, 0);
        if ($au->lessThan($du)) {
            return array_values($mois);
        }
        // Regroupement par jour en SQL puis par mois ici : indépendant du moteur de base.
        foreach ($this->factures($du, $au)->selectRaw('factures.date as d, sum(factures.total_ht) as s')->groupBy('factures.date')->get() as $l) {
            $mois[(int) substr((string) $l->d, 5, 2)] += (int) $l->s;
        }
        foreach ($this->avoirs($du, $au)->selectRaw('avoirs.date as d, sum(avoirs.total_ht) as s')->groupBy('avoirs.date')->get() as $l) {
            $mois[(int) substr((string) $l->d, 5, 2)] -= (int) $l->s;
        }

        return array_values($mois);
    }

    /**
     * CA par activité et par formule. La somme des parts est égale au CA de la période : un
     * avoir partiel (résiliation) diminue l'activité de la première ligne de sa facture.
     *
     * @return array{activites: list<Part>, formules: list<Part>}
     */
    public function repartition(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $ventes = $this->factures($du, $au)->join('facture_lignes as l', 'l.facture_id', '=', 'factures.id')
            ->selectRaw('l.activite, l.formule_id, sum(l.montant) as s')->groupBy('l.activite', 'l.formule_id')->get();
        $credits = $this->avoirs($du, $au)
            ->join('facture_lignes as l', fn ($j) => $j->on('l.facture_id', '=', 'factures.id')->where('l.position', 1))
            ->selectRaw('l.activite, l.formule_id, sum(avoirs.total_ht) as s')->groupBy('l.activite', 'l.formule_id')->get();

        $activites = array_fill_keys(array_map(fn (Activite $a) => $a->value, Activite::cases()), 0);
        $formules = [];
        foreach ([[$ventes, 1], [$credits, -1]] as [$lignes, $signe]) {
            foreach ($lignes as $l) {
                $activite = Activite::tryFrom((string) $l->activite) ?? Activite::Services;
                $activites[$activite->value] += $signe * (int) $l->s;
                $cle = $l->formule_id !== null ? 'f'.$l->formule_id : $activite->value;
                $formules[$cle] = ($formules[$cle] ?? 0) + $signe * (int) $l->s;
            }
        }
        $noms = DB::table('formules')->pluck('nom', 'id');
        $total = array_sum($activites);
        $part = fn (string $cle, string $libelle, int $s) => [
            'cle' => $cle, 'libelle' => $libelle, 'montant' => Money::ofMillimes($s), 'part' => self::pourcent($s, $total),
        ];

        $parActivite = $parFormule = [];
        foreach ($activites as $cle => $s) {
            if ($s !== 0) {
                $parActivite[] = $part($cle, Activite::from($cle)->label(), $s);
            }
        }
        arsort($formules);
        foreach ($formules as $cle => $s) {
            if ($s !== 0) {
                $parFormule[] = $part($cle, str_starts_with($cle, 'f') && isset($noms[(int) substr($cle, 1)])
                    ? (string) $noms[(int) substr($cle, 1)]
                    : __('direction.hors_formule.'.$cle), $s);
            }
        }
        usort($parActivite, fn (array $a, array $b) => $b['montant']->millimes <=> $a['montant']->millimes);

        return ['activites' => $parActivite, 'formules' => $parFormule];
    }

    /**
     * Premiers clients de la période et part du CA qu'ils représentent.
     *
     * @return array{clients: list<array{id: int, nom: string, montant: Money, part: float}>, part: float, nombre: int}
     */
    public function premiersClients(CarbonImmutable $du, CarbonImmutable $au, int $limite = 10): array
    {
        $sommes = [];
        foreach ($this->factures($du, $au)->selectRaw('factures.client_id as c, sum(factures.total_ht) as s')->groupBy('factures.client_id')->get() as $l) {
            $sommes[(int) $l->c] = (int) $l->s;
        }
        foreach ($this->avoirs($du, $au)->selectRaw('factures.client_id as c, sum(avoirs.total_ht) as s')->groupBy('factures.client_id')->get() as $l) {
            $sommes[(int) $l->c] = ($sommes[(int) $l->c] ?? 0) - (int) $l->s;
        }
        arsort($sommes);
        $total = array_sum($sommes);
        $premiers = array_slice(array_filter($sommes, fn (int $s) => $s > 0), 0, $limite, true);
        $noms = DB::table('clients')->whereIn('id', array_keys($premiers))->pluck('raison_sociale', 'id');

        $clients = [];
        foreach ($premiers as $id => $s) {
            $clients[] = ['id' => $id, 'nom' => (string) ($noms[$id] ?? ''), 'montant' => Money::ofMillimes($s), 'part' => self::pourcent($s, $total)];
        }

        return ['clients' => $clients, 'part' => self::pourcent(array_sum($premiers), $total), 'nombre' => count(array_filter($sommes))];
    }

    /**
     * Mémoires de règlement en cours, qui deviendront du CA une fois édités en factures.
     *
     * @return array{nombre: int, montant: Money}
     */
    public function memoiresEnAttente(): array
    {
        $r = DB::table('factures')->where('nature', NatureFacture::Memoire->value)->where('statut', '!=', StatutFacture::Annulee->value)
            ->selectRaw('count(*) as n, coalesce(sum(total_ht), 0) as s')->first();

        return ['nombre' => (int) ($r->n ?? 0), 'montant' => Money::ofMillimes((int) ($r->s ?? 0))];
    }

    /** Part en %, à une décimale (affichage). */
    public static function pourcent(int $partie, int $total): float
    {
        return $total > 0 ? round($partie * 100 / $total, 1) : 0.0;
    }

    /** Évolution en %, à une décimale ; null sans base de comparaison. */
    public static function evolution(Money $valeur, Money $reference): ?float
    {
        return $reference->isPositive() ? round(($valeur->millimes - $reference->millimes) * 100 / $reference->millimes, 1) : null;
    }

    private function factures(CarbonImmutable $du, CarbonImmutable $au): Builder
    {
        return DB::table('factures')->where('factures.nature', NatureFacture::Facture->value)
            ->where('factures.statut', '!=', StatutFacture::Annulee->value)
            ->whereBetween('factures.date', [$du->toDateString(), $au->toDateString()]);
    }

    private function avoirs(CarbonImmutable $du, CarbonImmutable $au): Builder
    {
        return DB::table('avoirs')->join('factures', 'factures.id', '=', 'avoirs.facture_id')
            ->where('avoirs.partiel', true)
            ->where('factures.nature', NatureFacture::Facture->value)
            ->where('factures.statut', '!=', StatutFacture::Annulee->value)
            ->whereBetween('avoirs.date', [$du->toDateString(), $au->toDateString()]);
    }
}
