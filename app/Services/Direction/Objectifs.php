<?php

namespace App\Services\Direction;

use App\Enums\TypeFacture;
use App\Models\Objectif;
use App\Services\TableauDeBord;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Objectifs mensuels : réalisé, écart et projection de fin d'année.
 *
 * @phpstan-type Saisie array{ca_ht: Money|null, occupation: int|null, nouveaux_clients: int|null}
 * @phpstan-type Ligne array{cle: string, libelle: string, passe: bool, ca: Money, ca_n1: Money, objectif: Money|null, ecart: Money|null, occupation: float|null, objectif_occupation: int|null, nouveaux: int|null, objectif_nouveaux: int|null}
 */
final class Objectifs
{
    public function __construct(
        private readonly ChiffreAffaires $ca,
        private readonly RevenuRecurrent $recurrent,
        private readonly TableauDeBord $tableau,
    ) {}

    /**
     * @return array<string, Objectif> AAAA-MM => objectif
     */
    public function annee(int $annee): array
    {
        return Objectif::query()->where('mois', 'like', $annee.'-%')->orderBy('mois')->get()->keyBy('mois')->all();
    }

    /**
     * Enregistre les 12 mois ; un mois entièrement vide est retiré.
     *
     * @param  array<string, Saisie>  $saisies
     */
    public function enregistrer(array $saisies): void
    {
        DB::transaction(function () use ($saisies) {
            foreach ($saisies as $mois => $valeurs) {
                if (array_filter($valeurs, fn ($v) => $v !== null) === []) {
                    Objectif::query()->where('mois', $mois)->get()->each->delete();

                    continue;
                }
                Objectif::query()->updateOrCreate(['mois' => $mois], $valeurs);
            }
        });
    }

    /**
     * Les 12 mois de l'année de la période : réalisé jusqu'à la date, N-1 et objectifs.
     *
     * @return list<Ligne>
     */
    public function suivi(PeriodeDirection $p): array
    {
        $annee = $p->mois->year;
        $ca = $this->ca->parMois($annee, $p->au);
        $n1 = $this->ca->parMois($annee - 1);
        $objectifs = $this->annee($annee);
        $nouveaux = $this->recurrent->nouveauxParMois($p->au);
        $occupation = $this->tableau->occupation($p->mois->month, $p->au)['taux'];

        $lignes = [];
        for ($i = 0; $i < 12; $i++) {
            $m = CarbonImmutable::create($annee, $i + 1, 1);
            $cle = $m->format('Y-m');
            $o = $objectifs[$cle] ?? null;
            $passe = $i < $p->mois->month;
            $lignes[] = [
                'cle' => $cle,
                'libelle' => ucfirst($m->translatedFormat('M')),
                'passe' => $passe,
                'ca' => Money::ofMillimes($ca[$i]),
                'ca_n1' => Money::ofMillimes($n1[$i]),
                'objectif' => $o?->ca_ht,
                'ecart' => $passe && $o?->ca_ht !== null ? Money::ofMillimes($ca[$i])->minus($o->ca_ht) : null,
                'occupation' => $passe ? $occupation[$i] : null,
                'objectif_occupation' => $o?->occupation,
                'nouveaux' => $passe ? ($nouveaux[$cle] ?? 0) : null,
                'objectif_nouveaux' => $o?->nouveaux_clients,
            ];
        }

        return $lignes;
    }

    /**
     * Projection du CA de l'année : réalisé + revenu récurrent actuel sur les mois restants
     * + moyenne mensuelle des autres ventes sur les 12 derniers mois. Le mois en cours est
     * complété de ce qui manque. Hypothèse : les contrats actuels sont renouvelés.
     *
     * @return array{realise: Money, projection: Money, recurrent: Money, autres: Money, objectif: Money|null, mois_restants: int}
     */
    public function projection(PeriodeDirection $p): array
    {
        $annee = $p->mois->startOfYear();
        $realise = $this->ca->total($annee, $p->au);
        $mensuel = $this->recurrent->au($p->au)['revenu'];

        // Autres ventes : salles, carnets, services, devis (12 mois complets précédents).
        $autresVentes = fn (CarbonImmutable $du, CarbonImmutable $au): int => (int) DB::table('factures')
            ->where('nature', 'facture')->where('statut', '!=', 'annulee')->where('type', '!=', TypeFacture::Abonnement->value)
            ->whereBetween('date', [$du->toDateString(), $au->toDateString()])->sum('total_ht');
        $du = $p->mois->subMonthsNoOverflow(12);
        $premiere = DB::table('factures')->where('nature', 'facture')->min('date');
        $depuis = $premiere !== null ? $du->max(CarbonImmutable::parse($premiere)->startOfMonth()) : $du;
        $nombre = max(1, (int) round($depuis->diffInMonths($p->mois)));
        $autres = Money::ofMillimes(Money::roundHalfUp($autresVentes($depuis, $p->mois->subDay()), $nombre));

        $restants = 12 - $p->mois->month;
        $ajout = $mensuel->plus($autres)->times($restants);
        if ($p->enCours() && ! $p->au->isSameDay($p->au->endOfMonth())) {
            $abonnements = (int) DB::table('factures')->where('nature', 'facture')->where('statut', '!=', 'annulee')
                ->where('type', TypeFacture::Abonnement->value)
                ->whereBetween('date', [$p->mois->toDateString(), $p->au->toDateString()])->sum('total_ht');
            $ajout = $ajout->plus(Money::ofMillimes(max(0, $mensuel->millimes - $abonnements)))
                ->plus(Money::ofMillimes(max(0, $autres->millimes - $autresVentes($p->mois, $p->au))));
        }
        $objectifs = array_filter(array_map(fn (Objectif $o) => $o->ca_ht?->millimes, $this->annee($annee->year)), fn ($v) => $v !== null);

        return [
            'realise' => $realise,
            'projection' => $realise->plus($ajout),
            'recurrent' => $mensuel,
            'autres' => $autres,
            'objectif' => $objectifs === [] ? null : Money::ofMillimes(array_sum($objectifs)),
            'mois_restants' => $restants,
        ];
    }
}
