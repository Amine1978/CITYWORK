<?php

namespace App\Services;

use App\Enums\StatutFacture;
use App\Models\Facture;
use App\Models\Reglement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * État de facturation d'une période : une ligne par facture émise (date dans la période)
 * et une synthèse par mois. Tous les calculs restent en millimes ; la conversion en
 * nombres décimaux n'intervient qu'à l'écriture du fichier Excel.
 *
 * Les factures annulées par avoir figurent dans la liste mais sont exclues des totaux
 * et de la synthèse (leur montant est neutralisé par l'avoir).
 *
 * @phpstan-type Ligne array{numero: string, date: CarbonImmutable, client: string, compte: string, periode: string, ht: Money, tva: Money, ttc: Money, timbre: Money, net: Money, statut: string, annulee: bool, regle: Money, reste: Money, modes: string, dernier_reglement: CarbonImmutable|null}
 * @phpstan-type Mois array{mois: string, libelle: string, nombre: int, ht: Money, tva: Money, net: Money, encaisse: Money, reste: Money}
 */
final class EtatFacturation
{
    /**
     * @return Collection<int, Ligne>
     */
    public function lignes(CarbonImmutable $du, CarbonImmutable $au, ?CarbonImmutable $today = null): Collection
    {
        $today ??= CarbonImmutable::today();

        // Factures seulement : un mémoire de règlement n'est pas une pièce de chiffre d'affaires.
        return Facture::query()->factures()
            ->with(['reglements:id,facture_id,date,mode', 'avoir:id,facture_id,numero'])
            ->whereBetween('date', [$du->toDateString(), $au->toDateString()])
            ->orderBy('date')->orderBy('numero')
            ->get()
            ->map(function (Facture $f) use ($today): array {
                $annulee = $f->statut === StatutFacture::Annulee;
                $statut = $f->statut->label();
                if ($annulee && $f->avoir) {
                    $statut .= ' ('.$f->avoir->numero.')';
                } elseif ($f->estEnRetard($today)) {
                    $statut .= ' – '.__('exports.late');
                }

                /** @var Reglement|null $dernier */
                $dernier = $f->reglements->sortBy('date')->last();

                return [
                    'numero' => $f->numero,
                    'date' => $f->date,
                    'client' => (string) ($f->client_snapshot['raison_sociale'] ?? ''),
                    'compte' => (string) ($f->client_snapshot['compte_comptable'] ?? ''),
                    'periode' => $this->periode($f),
                    'ht' => $f->total_ht,
                    'tva' => $f->tva,
                    'ttc' => $f->ttc(),
                    'timbre' => $f->timbre,
                    'net' => $f->net,
                    'statut' => $statut,
                    'annulee' => $annulee,
                    'regle' => $f->montant_regle,
                    'reste' => $f->reste(),
                    'modes' => $f->reglements->map(fn (Reglement $r) => $r->mode->label())->unique()->sort()->implode(', '),
                    'dernier_reglement' => $dernier?->date,
                ];
            })
            ->values();
    }

    /**
     * Totaux des lignes non annulées.
     *
     * @param  Collection<int, Ligne>  $lignes
     * @return array{nombre: int, ht: Money, tva: Money, ttc: Money, timbre: Money, net: Money, regle: Money, reste: Money}
     */
    public function totaux(Collection $lignes): array
    {
        $actives = $lignes->reject(fn (array $l) => $l['annulee']);
        $somme = fn (string $cle): Money => $actives->reduce(fn (Money $s, array $l) => $s->plus($l[$cle]), Money::zero());

        return [
            'nombre' => $actives->count(),
            'ht' => $somme('ht'),
            'tva' => $somme('tva'),
            'ttc' => $somme('ttc'),
            'timbre' => $somme('timbre'),
            'net' => $somme('net'),
            'regle' => $somme('regle'),
            'reste' => $somme('reste'),
        ];
    }

    /**
     * Synthèse mensuelle (mois de la date de facture), factures annulées exclues.
     *
     * @param  Collection<int, Ligne>  $lignes
     * @return Collection<int, Mois>
     */
    public function synthese(Collection $lignes): Collection
    {
        return $lignes
            ->reject(fn (array $l) => $l['annulee'])
            ->groupBy(fn (array $l) => $l['date']->format('Y-m'))
            ->map(function (Collection $groupe, string $mois): array {
                $somme = fn (string $cle): Money => $groupe->reduce(fn (Money $s, array $l) => $s->plus($l[$cle]), Money::zero());

                return [
                    'mois' => $mois,
                    'libelle' => ucfirst(CarbonImmutable::createFromFormat('!Y-m', $mois)->locale('fr')->translatedFormat('F Y')),
                    'nombre' => $groupe->count(),
                    'ht' => $somme('ht'),
                    'tva' => $somme('tva'),
                    'net' => $somme('net'),
                    'encaisse' => $somme('regle'),
                    'reste' => $somme('reste'),
                ];
            })
            ->sortKeys()
            ->values();
    }

    private function periode(Facture $f): string
    {
        if ($f->mois) {
            return $f->moisLabel();
        }
        if ($f->periode_du && $f->periode_au) {
            return $f->periode_du->format('d/m/Y').' – '.$f->periode_au->format('d/m/Y');
        }

        return '';
    }
}
