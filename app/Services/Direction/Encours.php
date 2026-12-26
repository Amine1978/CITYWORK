<?php

namespace App\Services\Direction;

use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\ModeReglement;
use App\Enums\StatutFacture;
use App\Models\Contrat;
use App\Models\FactureMois;
use App\Support\Money;
use App\Support\Totaux;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Impayés par ancienneté, délai moyen de paiement et encaissements attendus. Factures et
 * mémoires de règlement confondus : les deux sont dus par le client.
 */
final class Encours
{
    /** Tranches d'ancienneté : jours de retard maximum. */
    private const TRANCHES = ['non_echu' => 0, 'j30' => 30, 'j60' => 60, 'j90' => 90, 'plus' => PHP_INT_MAX];

    public function __construct(private readonly RevenuRecurrent $recurrent) {}

    /**
     * Restes à payer à une date, règlements et avoirs postérieurs ignorés.
     *
     * @return list<array{client_id: int, echeance: CarbonImmutable, reste: int}>
     */
    public function restes(CarbonImmutable $au): array
    {
        $d = $au->toDateString();
        $lignes = DB::table('factures')
            ->where('statut', '!=', StatutFacture::Annulee->value)
            ->whereRaw('coalesce(memoire_date, date) <= ?', [$d])
            ->where(fn ($q) => $q->whereIn('statut', StatutFacture::ouvertes())
                ->orWhereExists(fn ($r) => $r->from('reglements')->whereColumn('reglements.facture_id', 'factures.id')->where('reglements.date', '>', $d))
                ->orWhereExists(fn ($a) => $a->from('avoirs')->whereColumn('avoirs.facture_id', 'factures.id')->where('avoirs.partiel', true)->where('avoirs.date', '>', $d)))
            ->select(['client_id', 'echeance', 'net'])
            ->selectRaw('(select coalesce(sum(r.montant), 0) from reglements r where r.facture_id = factures.id and r.date <= ?) as regle', [$d])
            ->selectRaw('(select coalesce(sum(a.net), 0) from avoirs a where a.facture_id = factures.id and a.partiel = ? and a.date <= ?) as credite', [true, $d])
            ->get();

        $restes = [];
        foreach ($lignes as $l) {
            $reste = (int) $l->net - (int) $l->regle - (int) $l->credite;
            if ($reste > 0) {
                $restes[] = ['client_id' => (int) $l->client_id, 'echeance' => CarbonImmutable::parse($l->echeance)->startOfDay(), 'reste' => $reste];
            }
        }

        return $restes;
    }

    /**
     * @return array{total: Money, retard: Money, nombre: int, nombre_retard: int, tranches: list<array{cle: string, libelle: string, nombre: int, montant: Money, part: float}>, clients: list<array{id: int, nom: string, reste: Money, retard: Money, jours: int}>}
     */
    public function impayes(CarbonImmutable $au): array
    {
        $tranches = array_fill_keys(array_keys(self::TRANCHES), ['nombre' => 0, 'montant' => 0]);
        $clients = [];
        $restes = $this->restes($au);
        foreach ($restes as $r) {
            $jours = $r['echeance']->lessThan($au) ? (int) $r['echeance']->diffInDays($au) : 0;
            foreach (self::TRANCHES as $cle => $max) {
                if ($jours <= $max) {
                    $tranches[$cle]['nombre']++;
                    $tranches[$cle]['montant'] += $r['reste'];
                    break;
                }
            }
            $c = $clients[$r['client_id']] ?? ['reste' => 0, 'retard' => 0, 'jours' => 0];
            $clients[$r['client_id']] = [
                'reste' => $c['reste'] + $r['reste'],
                'retard' => $c['retard'] + ($jours > 0 ? $r['reste'] : 0),
                'jours' => max($c['jours'], $jours),
            ];
        }
        $total = array_sum(array_column($restes, 'reste'));
        uasort($clients, fn (array $a, array $b) => [$b['retard'], $b['reste']] <=> [$a['retard'], $a['reste']]);
        $clients = array_slice($clients, 0, 5, true);
        $noms = DB::table('clients')->whereIn('id', array_keys($clients))->pluck('raison_sociale', 'id');

        $lignes = [];
        foreach ($tranches as $cle => $t) {
            $lignes[] = ['cle' => $cle, 'libelle' => __('direction.tranches.'.$cle), 'nombre' => $t['nombre'],
                'montant' => Money::ofMillimes($t['montant']), 'part' => ChiffreAffaires::pourcent($t['montant'], $total)];
        }
        $debiteurs = [];
        foreach ($clients as $id => $c) {
            $debiteurs[] = ['id' => $id, 'nom' => (string) ($noms[$id] ?? ''), 'reste' => Money::ofMillimes($c['reste']),
                'retard' => Money::ofMillimes($c['retard']), 'jours' => $c['jours']];
        }

        return [
            'total' => Money::ofMillimes($total),
            'retard' => Money::ofMillimes($total - $tranches['non_echu']['montant']),
            'nombre' => count($restes),
            'nombre_retard' => count($restes) - $tranches['non_echu']['nombre'],
            'tranches' => $lignes,
            'clients' => $debiteurs,
        ];
    }

    /**
     * Délai moyen entre l'émission de la pièce (mémoire, sinon facture) et ses règlements de
     * la période, pondéré par les montants. Retenues à la source et cautions exclues.
     */
    public function delaiPaiement(CarbonImmutable $du, CarbonImmutable $au): ?int
    {
        $lignes = DB::table('reglements')->join('factures', 'factures.id', '=', 'reglements.facture_id')
            ->whereBetween('reglements.date', [$du->toDateString(), $au->toDateString()])
            ->whereNotIn('reglements.mode', [ModeReglement::RetenueSource->value, ModeReglement::Caution->value])
            ->selectRaw('reglements.date as regle_le, coalesce(factures.memoire_date, factures.date) as emise_le, sum(reglements.montant) as s')
            ->groupBy('regle_le', 'emise_le')->get();
        $poids = 0;
        $somme = 0;
        foreach ($lignes as $l) {
            $jours = max(0, (int) CarbonImmutable::parse($l->emise_le)->diffInDays(CarbonImmutable::parse($l->regle_le), false));
            $poids += (int) $l->s;
            $somme += $jours * (int) $l->s;
        }

        return $poids > 0 ? Money::roundHalfUp($somme, $poids) : null;
    }

    public function encaisse(CarbonImmutable $du, CarbonImmutable $au): Money
    {
        return Money::ofMillimes((int) DB::table('reglements')->whereBetween('date', [$du->toDateString(), $au->toDateString()])->sum('montant'));
    }

    /**
     * Encaissements attendus d'ici la fin du mois puis sur les 3 mois suivants, à la date
     * d'échéance : factures émises non échues, abonnements restant à facturer (contrats
     * actuels, sans supposer de renouvellement) et chèques et traites à encaisser. Les
     * retards sont comptés à part : leur date de paiement est inconnue.
     *
     * @return array{mois: list<array{cle: string, libelle: string, factures: Money, abonnements: Money, effets: Money, total: Money}>, retard: Money, total: Money}
     */
    public function previsions(CarbonImmutable $aujourdhui, int $nombre = 3): array
    {
        $debut = $aujourdhui->startOfMonth();
        $mois = [];
        for ($i = 0; $i <= $nombre; $i++) {
            $mois[$debut->addMonthsNoOverflow($i)->format('Y-m')] = ['factures' => 0, 'abonnements' => 0, 'effets' => 0];
        }
        $ajouter = function (CarbonImmutable $date, string $flux, int $montant) use (&$mois): void {
            $cle = $date->format('Y-m');
            if (isset($mois[$cle])) {
                $mois[$cle][$flux] += $montant;
            }
        };

        $retard = 0;
        foreach ($this->restes($aujourdhui) as $r) {
            if ($r['echeance']->lessThan($aujourdhui)) {
                $retard += $r['reste'];
            } else {
                $ajouter($r['echeance'], 'factures', $r['reste']);
            }
        }

        $delai = (int) config('citywork.echeance_jours');
        foreach ($this->abonnementsAFacturer(array_keys($mois)) as $cle => $net) {
            $emission = CarbonImmutable::parse($cle.'-01')->startOfDay()->max($aujourdhui);
            $ajouter($emission->addDays($delai), 'abonnements', $net);
        }

        // Une traite s'encaisse à son échéance ; un chèque, ou une traite échue, dès maintenant.
        $effets = DB::table('reglements')->whereNull('rapproche_le')
            ->whereIn('mode', [ModeReglement::Cheque->value, ModeReglement::Traite->value])
            ->get(['mode', 'echeance', 'montant']);
        foreach ($effets as $e) {
            $date = $e->mode === ModeReglement::Traite->value && $e->echeance !== null
                ? CarbonImmutable::parse($e->echeance)->startOfDay()->max($aujourdhui)
                : $aujourdhui;
            $ajouter($date, 'effets', (int) $e->montant);
        }

        $lignes = [];
        $total = 0;
        foreach ($mois as $cle => $m) {
            $somme = array_sum($m);
            $total += $somme;
            $lignes[] = [
                'cle' => $cle,
                'libelle' => ucfirst(CarbonImmutable::parse($cle.'-01')->translatedFormat('F Y')),
                'factures' => Money::ofMillimes($m['factures']),
                'abonnements' => Money::ofMillimes($m['abonnements']),
                'effets' => Money::ofMillimes($m['effets']),
                'total' => Money::ofMillimes($somme),
            ];
        }

        return ['mois' => $lignes, 'retard' => Money::ofMillimes($retard), 'total' => Money::ofMillimes($total)];
    }

    /**
     * Net à payer (TVA et timbre compris) des abonnements pas encore facturés, par mois.
     *
     * @param  list<string>  $mois
     * @return array<string, int>
     */
    private function abonnementsAFacturer(array $mois): array
    {
        $couverts = [];
        foreach (FactureMois::query()->whereIn('mois_actif', $mois)->get(['client_id', 'mois_actif']) as $f) {
            $couverts[$f->client_id.'|'.$f->mois_actif] = true;
        }
        $parClient = $this->recurrent->contrats()->groupBy('client_id');

        $totaux = [];
        foreach ($mois as $m) {
            $premier = CarbonImmutable::parse($m.'-01')->startOfDay();
            $dernier = $premier->endOfMonth()->startOfDay();
            $totaux[$m] = 0;
            foreach ($parClient as $client => $contrats) {
                if (isset($couverts[$client.'|'.$m])) {
                    continue;
                }
                $montants = [];
                $curseur = null;
                foreach ($contrats as $c) {
                    /** @var Contrat $c */
                    if ($c->date_debut->greaterThan($dernier) || $c->date_fin->lessThan($premier)) {
                        continue;
                    }
                    // Mêmes règles que la facturation : prorata des jours, jamais deux fois le même jour.
                    [$du, $au] = FacturerAbonnements::periodeDuMois($c, $m);
                    if ($curseur !== null && $du->lessThanOrEqualTo($curseur)) {
                        $du = $curseur->addDay();
                    }
                    if ($du->greaterThan($au)) {
                        continue;
                    }
                    $curseur = $au;
                    [$jours, $total] = FacturerAbonnements::joursLoues($m, $du, $au);
                    $montants[] = FacturerAbonnements::prixDuMois($c, $m, $du, $au);
                    foreach ($c->services as $s) {
                        $montants[] = ($jours >= $total ? $s->prix_unitaire : $s->prix_unitaire->multiplyFraction($jours, $total))->times($s->quantite);
                    }
                }
                if ($montants !== []) {
                    $totaux[$m] += Totaux::calculer($montants)->net()->millimes;
                }
            }
        }

        return $totaux;
    }
}
