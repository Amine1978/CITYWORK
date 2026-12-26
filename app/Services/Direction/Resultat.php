<?php

namespace App\Services\Direction;

use App\Enums\ModeReglement;
use App\Enums\StatutDepense;
use App\Models\Depense;
use App\Models\DepensePaiement;
use App\Models\DepenseRecurrente;
use App\Services\Depenses\Depenses;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Résultat : chiffre d'affaires HT moins les dépenses confirmées de la période, à leur coût
 * (HT, timbre et TVA non déductible). Les investissements sont montrés à part ; ni
 * amortissements ni impôt sur les bénéfices.
 */
final class Resultat
{
    public function __construct(private readonly ChiffreAffaires $ca, private readonly Depenses $depenses) {}

    /**
     * @return array{ca: Money, charges: Money, resultat: Money, marge: float|null}
     */
    public function periode(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $ca = $this->ca->total($du, $au);
        $charges = $this->cout($du, $au, true);
        $resultat = $ca->minus($charges);

        return ['ca' => $ca, 'charges' => $charges, 'resultat' => $resultat, 'marge' => self::part($resultat->millimes, $ca->millimes)];
    }

    /** Part en %, à une décimale ; null si la base est nulle. */
    private static function part(int $montant, int $base): ?float
    {
        if ($base <= 0) {
            return null;
        }
        $dixiemes = Money::roundHalfUp(abs($montant) * 1000, $base);

        return ($montant < 0 ? -$dixiemes : $dixiemes) / 10;
    }

    /**
     * @return array<string, mixed>
     */
    public function au(PeriodeDirection $p): array
    {
        $n1 = PeriodeDirection::unAnAvant(...);
        $janvier = $p->mois->startOfYear();
        $mois = [];
        for ($i = 0; $i < $p->mois->month; $i++) {
            $debut = $janvier->addMonthsNoOverflow($i);
            $mois[] = ['cle' => $debut->format('Y-m'), 'libelle' => ucfirst($debut->translatedFormat('F'))]
                + $this->periode($debut, $debut->endOfMonth()->startOfDay()->min($p->au));
        }

        return [
            'mois' => $this->periode($p->mois, $p->au),
            'mois_n1' => $this->periode($n1($p->mois), $n1($p->au)),
            'annee' => $this->periode($janvier, $p->au),
            'annee_n1' => $this->periode($n1($janvier), $n1($p->au)),
            'evolution' => $mois,
            'categories' => $this->categories($p),
            'investissements' => $this->cout($p->du(), $p->au, false),
            'a_confirmer' => Depense::query()->where('statut', StatutDepense::Brouillon->value)->count(),
        ];
    }

    /**
     * Charges par catégorie sur l'étendue choisie, avec le budget de la même durée.
     *
     * @return list<array{libelle: string, montant: Money, part: float, budget: Money|null, ecart: Money|null, depasse: bool}>
     */
    private function categories(PeriodeDirection $p): array
    {
        $lignes = array_values(array_filter($this->depenses->budgets($p->du(), $p->au, $p->nombreMois()),
            fn (array $l) => $l['categorie']->charge && ($l['depense']->isPositive() || $l['budget'] !== null)));
        $total = (int) array_sum(array_map(fn (array $l) => $l['depense']->millimes, $lignes));
        usort($lignes, fn (array $a, array $b) => $b['depense']->millimes <=> $a['depense']->millimes);

        return array_map(fn (array $l) => ['libelle' => $l['categorie']->nom, 'montant' => $l['depense'],
            'part' => self::part($l['depense']->millimes, $total) ?? 0.0,
            'budget' => $l['budget'], 'ecart' => $l['ecart'], 'depasse' => $l['depasse']], $lignes);
    }

    private function cout(CarbonImmutable $du, CarbonImmutable $au, bool $charge): Money
    {
        return Money::ofMillimes((int) Depense::query()->confirmees()->join('depense_categories', 'depense_categories.id', '=', 'depenses.categorie_id')
            ->where('depense_categories.charge', $charge)->whereBetween('depenses.date', [$du->toDateString(), $au->toDateString()])->sum('depenses.cout'));
    }

    /**
     * Sorties prévues d'ici la fin du mois puis sur les 3 mois suivants, à la date d'échéance :
     * dépenses à payer, dépenses récurrentes à venir, chèques et traites émis pas encore
     * débités, retenues à la source à reverser le mois suivant. Les retards sont à part.
     *
     * @return array{mois: list<array<string, mixed>>, retard: Money, total: Money}
     */
    public function sorties(CarbonImmutable $aujourdhui, int $nombre = 3): array
    {
        $debut = $aujourdhui->startOfMonth();
        $mois = [];
        for ($i = 0; $i <= $nombre; $i++) {
            $mois[$debut->addMonthsNoOverflow($i)->format('Y-m')] = ['depenses' => 0, 'recurrentes' => 0, 'effets' => 0, 'retenues' => 0];
        }
        $limite = (string) array_key_last($mois);
        $ajouter = function (CarbonImmutable $date, string $flux, int $montant) use (&$mois, $aujourdhui): void {
            $cle = $date->max($aujourdhui)->format('Y-m');
            if (isset($mois[$cle])) {
                $mois[$cle][$flux] += $montant;
            }
        };

        $retard = 0;
        foreach (Depense::query()->ouvertes()->get(['id', 'echeance', 'net', 'montant_regle', 'statut']) as $d) {
            if ($d->echeance->lessThan($aujourdhui)) {
                $retard += $d->reste()->millimes;
            } else {
                $ajouter($d->echeance, 'depenses', $d->reste()->millimes);
            }
        }
        foreach (Depense::query()->where('statut', StatutDepense::Brouillon->value)->get(['id', 'echeance', 'net', 'statut']) as $d) {
            $ajouter($d->echeance, 'recurrentes', $d->net->millimes);
        }
        foreach (DepenseRecurrente::query()->actives()->get() as $r) {
            foreach ($r->moisJusqua($limite) as $m) {
                $ajouter($r->dateDuMois($m)->addDays($r->echeance_jours), 'recurrentes', $r->net()->millimes);
            }
        }
        foreach (DepensePaiement::query()->aDebiter()->get(['id', 'mode', 'echeance', 'montant']) as $e) {
            $ajouter($e->mode === ModeReglement::Traite && $e->echeance !== null ? $e->echeance : $aujourdhui, 'effets', $e->montant->millimes);
        }
        foreach (DepensePaiement::query()->retenues()->whereNull('reverse_le')->get(['id', 'date', 'montant']) as $e) {
            $ajouter($e->date->startOfMonth()->addMonthNoOverflow(), 'retenues', $e->montant->millimes);
        }

        $lignes = [];
        $total = 0;
        foreach ($mois as $cle => $m) {
            $somme = array_sum($m);
            $total += $somme;
            $lignes[] = ['cle' => $cle, 'libelle' => ucfirst(CarbonImmutable::parse($cle.'-01')->translatedFormat('F Y'))]
                + array_map(Money::ofMillimes(...), $m) + ['total' => Money::ofMillimes($somme)];
        }

        return ['mois' => $lignes, 'retard' => Money::ofMillimes($retard), 'total' => Money::ofMillimes($total)];
    }
}
