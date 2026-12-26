<?php

namespace App\Services\Direction;

use App\Enums\StatutContrat;
use App\Models\Contrat;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Revenu mensuel récurrent : prix mensuel HT des contrats en cours à une date, services
 * mensuels compris. Son évolution d'un mois à l'autre se décompose par client : nouveaux,
 * hausses, baisses et départs. Un contrat compte jusqu'à sa date de fin ; s'il n'est pas
 * renouvelé, son client est un départ.
 *
 * @phpstan-type Mouvement array{cle: string, libelle: string, revenu: int, clients: int, nouveaux: int, nb_nouveaux: int, hausses: int, baisses: int, departs: int, nb_departs: int}
 */
final class RevenuRecurrent
{
    /** @var Collection<int, Contrat>|null */
    private ?Collection $contrats = null;

    /**
     * Contrats non annulés, du plus ancien au plus récent (chargés une fois).
     *
     * @return Collection<int, Contrat>
     */
    public function contrats(): Collection
    {
        return $this->contrats ??= Contrat::query()->withoutGlobalScopes()->with(['formule', 'services'])
            ->where('statut', '!=', StatutContrat::Annule->value)
            ->orderBy('date_debut')->orderBy('id')->get()->toBase();
    }

    public static function montant(Contrat $contrat): Money
    {
        return $contrat->prixMensuelEffectif()->plus($contrat->totalServices());
    }

    /**
     * Contrat en cours de chaque client à une date (le plus ancien s'ils se chevauchent,
     * comme pour la facturation).
     *
     * @return array<int, Contrat> client => contrat
     */
    public function enCoursLe(CarbonImmutable $date): array
    {
        $r = [];
        foreach ($this->contrats() as $c) {
            if (! isset($r[$c->client_id]) && $c->date_debut->lessThanOrEqualTo($date) && $c->date_fin->greaterThanOrEqualTo($date)) {
                $r[$c->client_id] = $c;
            }
        }

        return $r;
    }

    /**
     * @return array{revenu: Money, clients: int, moyenne: Money}
     */
    public function au(CarbonImmutable $date): array
    {
        $revenus = $this->parClient($date);
        $total = array_sum($revenus);

        return [
            'revenu' => Money::ofMillimes($total),
            'clients' => count($revenus),
            'moyenne' => $revenus === [] ? Money::zero() : Money::ofMillimes(Money::roundHalfUp($total, count($revenus))),
        ];
    }

    /**
     * Mouvements des derniers mois : revenu de fin de mois = revenu précédent + nouveaux
     * + hausses − baisses − départs. Le dernier mois s'arrête à $au.
     *
     * @return list<Mouvement>
     */
    public function mouvements(CarbonImmutable $au, int $nombre = 12): array
    {
        $dernier = $au->startOfMonth();
        $avant = $this->parClient($dernier->subMonthsNoOverflow($nombre - 1)->subDay());
        $mois = [];
        for ($i = $nombre - 1; $i >= 0; $i--) {
            $m = $dernier->subMonthsNoOverflow($i);
            $apres = $this->parClient($i === 0 ? $au : $m->endOfMonth()->startOfDay());
            $l = ['nouveaux' => 0, 'nb_nouveaux' => 0, 'hausses' => 0, 'baisses' => 0, 'departs' => 0, 'nb_departs' => 0];
            foreach ($apres as $client => $montant) {
                if (! array_key_exists($client, $avant)) {
                    $l['nouveaux'] += $montant;
                    $l['nb_nouveaux']++;
                } elseif ($montant > $avant[$client]) {
                    $l['hausses'] += $montant - $avant[$client];
                } else {
                    $l['baisses'] += $avant[$client] - $montant;
                }
            }
            foreach (array_diff_key($avant, $apres) as $montant) {
                $l['departs'] += $montant;
                $l['nb_departs']++;
            }
            $mois[] = ['cle' => $m->format('Y-m'), 'libelle' => ucfirst($m->translatedFormat('M y')),
                'revenu' => array_sum($apres), 'clients' => count($apres)] + $l;
            $avant = $apres;
        }

        return $mois;
    }

    /**
     * Nouveaux clients de chaque mois de l'année jusqu'à $au (mois => nombre).
     *
     * @return array<string, int>
     */
    public function nouveauxParMois(CarbonImmutable $au): array
    {
        return array_column($this->mouvements($au, $au->month), 'nb_nouveaux', 'cle');
    }

    /**
     * Contrats arrivés à leur fin sur 12 mois : renouvelés ou non (expirés, résiliés), et
     * part des clients partis. Les périodes closes par un avenant ne sont pas des fins.
     *
     * @return array{termines: int, renouveles: int, resilies: int, expires: int, taux: float|null, clients_debut: int, partis: int, taux_depart: float|null}
     */
    public function fidelite(CarbonImmutable $au): array
    {
        $du = $au->startOfMonth()->subMonthsNoOverflow(11);
        $hier = CarbonImmutable::today()->subDay();
        $n = ['renouveles' => 0, 'resilies' => 0, 'expires' => 0];
        foreach ($this->contrats() as $c) {
            if ($c->date_fin->lessThan($du) || $c->date_fin->greaterThan($au)) {
                continue;
            }
            match (true) {
                $c->statut === StatutContrat::Renouvele => $n['renouveles']++,
                $c->statut === StatutContrat::Resilie => $n['resilies']++,
                $c->statut === StatutContrat::Actif && $c->date_fin->lessThanOrEqualTo($hier) => $n['expires']++,
                default => null,
            };
        }
        $termines = array_sum($n);
        $debut = $this->parClient($du->subDay());
        $partis = count(array_diff_key($debut, $this->parClient($au)));

        return ['termines' => $termines] + $n + [
            'taux' => $termines > 0 ? ChiffreAffaires::pourcent($n['renouveles'], $termines) : null,
            'clients_debut' => count($debut),
            'partis' => $partis,
            'taux_depart' => $debut !== [] ? ChiffreAffaires::pourcent($partis, count($debut)) : null,
        ];
    }

    /**
     * Revenu des contrats actifs qui se terminent dans les prochains jours.
     *
     * @return array{nombre: int, revenu: Money}
     */
    public function aRenouveler(CarbonImmutable $aujourdhui, int $jours = 90): array
    {
        $limite = $aujourdhui->addDays($jours);
        $contrats = $this->contrats()->filter(fn (Contrat $c) => $c->statut === StatutContrat::Actif
            && $c->date_fin->greaterThanOrEqualTo($aujourdhui) && $c->date_fin->lessThanOrEqualTo($limite));

        return ['nombre' => $contrats->count(), 'revenu' => Money::ofMillimes((int) $contrats->sum(fn (Contrat $c) => self::montant($c)->millimes))];
    }

    /**
     * @return array<int, int> client => millimes par mois
     */
    private function parClient(CarbonImmutable $date): array
    {
        return array_map(fn (Contrat $c) => self::montant($c)->millimes, $this->enCoursLe($date));
    }
}
