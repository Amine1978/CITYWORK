<?php

namespace App\Services;

use App\Enums\ModeReglement;
use App\Enums\StatutFacture;
use App\Models\Bureau;
use App\Models\Facture;
use App\Models\Occupation;
use App\Models\Reglement;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Séries du tableau de bord sur les derniers mois : facturation et encaissements, modes
 * d'encaissement, taux d'occupation. Calculs en millimes ; conversion en dinars (nombres)
 * seulement pour l'affichage des graphiques.
 *
 * @phpstan-type Mois array{cle: string, libelle: string, debut: CarbonImmutable, fin: CarbonImmutable}
 */
final class TableauDeBord
{
    /**
     * @return list<Mois>
     */
    public function mois(int $nombre = 12, ?CarbonInterface $today = null): array
    {
        $fin = CarbonImmutable::instance($today ?? CarbonImmutable::today())->startOfMonth();
        $mois = [];
        for ($i = $nombre - 1; $i >= 0; $i--) {
            $m = $fin->subMonthsNoOverflow($i);
            $mois[] = ['cle' => $m->format('Y-m'), 'libelle' => ucfirst($m->translatedFormat('M y')), 'debut' => $m, 'fin' => $m->endOfMonth()];
        }

        return $mois;
    }

    /**
     * Facturé (TTC, hors factures annulées) et encaissé par mois, en millimes.
     *
     * @return array{categories: list<string>, facture: list<int>, encaisse: list<int>}
     */
    public function facturation(int $nombre = 12, ?CarbonInterface $today = null): array
    {
        $mois = $this->mois($nombre, $today);
        $du = $mois[0]['debut']->toDateString();
        $au = end($mois)['fin']->toDateString();
        $mk = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', date)" : "date_format(date, '%Y-%m')";

        $facture = Facture::query()->whereBetween('date', [$du, $au])->where('statut', '!=', StatutFacture::Annulee->value)
            ->selectRaw("$mk as m, sum(total_ht + tva) as s")->groupBy('m')->toBase()->pluck('s', 'm');
        $encaisse = Reglement::query()->whereBetween('date', [$du, $au])
            ->selectRaw("$mk as m, sum(montant) as s")->groupBy('m')->toBase()->pluck('s', 'm');

        return [
            'categories' => array_column($mois, 'libelle'),
            'facture' => array_map(fn ($m) => (int) ($facture[$m['cle']] ?? 0), $mois),
            'encaisse' => array_map(fn ($m) => (int) ($encaisse[$m['cle']] ?? 0), $mois),
        ];
    }

    /**
     * Encaissements par mode sur la période, en millimes (modes sans règlement omis).
     *
     * @return array<string, int> libellé du mode => millimes
     */
    public function parMode(CarbonInterface $du, CarbonInterface $au): array
    {
        $sommes = Reglement::query()->whereBetween('date', [$du->toDateString(), $au->toDateString()])
            ->selectRaw('mode, sum(montant) as s')->groupBy('mode')->toBase()->pluck('s', 'mode');

        $resultat = [];
        foreach (ModeReglement::cases() as $mode) {
            if ((int) ($sommes[$mode->value] ?? 0) > 0) {
                $resultat[$mode->label()] = (int) $sommes[$mode->value];
            }
        }

        return $resultat;
    }

    /**
     * Taux d'occupation moyen par mois (en %) : jours-bureau réservés ÷ (bureaux × jours du mois).
     * Le nombre de bureaux est celui d'aujourd'hui.
     *
     * @return array{categories: list<string>, taux: list<float>}
     */
    public function occupation(int $nombre = 12, ?CarbonInterface $today = null): array
    {
        $mois = $this->mois($nombre, $today);
        $bureaux = Bureau::query()->count();
        $occupations = Occupation::query()
            ->whereDate('du', '<=', end($mois)['fin']->toDateString())
            ->whereDate('au', '>=', $mois[0]['debut']->toDateString())
            ->get(['bureau_id', 'du', 'au']);

        $taux = [];
        foreach ($mois as $m) {
            $jours = 0;
            foreach ($occupations as $o) {
                $debut = $o->du->max($m['debut']);
                $fin = $o->au->min($m['fin']);
                if ($debut->lessThanOrEqualTo($fin)) {
                    $jours += (int) $debut->diffInDays($fin) + 1;
                }
            }
            $capacite = $bureaux * $m['debut']->daysInMonth;
            $taux[] = $capacite > 0 ? round(min(100, $jours * 100 / $capacite), 1) : 0.0;
        }

        return ['categories' => array_column($mois, 'libelle'), 'taux' => $taux];
    }
}
