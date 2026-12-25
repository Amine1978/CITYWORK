<?php

namespace App\Services\Comptabilite;

use App\Enums\ModeReglement;
use App\Models\Avoir;
use App\Models\DepotMouvement;
use App\Models\Facture;
use App\Models\PaiementEnLigne;
use App\Models\Reglement;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Écritures comptables d'une période, en partie double, prêtes à importer :
 *
 * - facture (journal des ventes) : client au débit (net), prestations, TVA collectée et
 *   droit de timbre au crédit ;
 * - avoir : écriture inverse ;
 * - règlement : client au crédit ; caisse (espèces), banque (virement, carte, autre), ou
 *   compte d'attente pour un chèque (chèques à encaisser) ou une traite (effets à recevoir) ;
 * - encaissement d'un chèque ou d'une traite (date de rapprochement) : banque au débit,
 *   compte d'attente au crédit.
 *
 * Montants en millimes ; chaque pièce est équilibrée.
 *
 * @phpstan-type Ecriture array{journal: string, date: CarbonImmutable, piece: string, compte: string, libelle: string, debit: int, credit: int, tiers: string|null, echeance: CarbonImmutable|null}
 */
final class Ecritures
{
    public function __construct(private readonly PlanComptable $plan) {}

    /**
     * @return Collection<int, Ecriture>
     */
    public function periode(CarbonImmutable $du, CarbonImmutable $au): Collection
    {
        $r = $this->plan->reglages();
        $periode = [$du->toDateString(), $au->toDateString()];
        $ecritures = collect();

        // Journal des ventes : factures seulement (un mémoire de règlement ne s'écrit pas).
        Facture::query()->factures()->whereBetween('date', $periode)->with('client:id,compte_comptable,raison_sociale')
            ->orderBy('date')->orderBy('numero')
            ->each(function (Facture $f) use ($ecritures, $r) {
                [$compte, $tiers] = $this->client($f);
                $libelle = __('comptabilite.labels.facture', ['numero' => $f->numero, 'client' => $tiers]);
                $base = ['journal' => $r['journaux']['ventes'], 'date' => $f->date, 'piece' => $f->numero, 'libelle' => $libelle, 'tiers' => $tiers];

                $ecritures->push($base + ['compte' => $compte, 'debit' => $f->net->millimes, 'credit' => 0, 'echeance' => $f->echeance]);
                $this->ligne($ecritures, $base, $r['comptes']['ventes'], 0, $f->total_ht->millimes);
                $this->ligne($ecritures, $base, $r['comptes']['tva'], 0, $f->tva->millimes);
                $this->ligne($ecritures, $base, $r['comptes']['timbre'], 0, $f->timbre->millimes);
            });

        Avoir::query()->whereBetween('date', $periode)->with('facture.client:id,compte_comptable,raison_sociale')
            ->orderBy('date')->orderBy('numero')
            ->each(function (Avoir $a) use ($ecritures, $r) {
                [$compte, $tiers] = $this->client($a->facture);
                $libelle = __('comptabilite.labels.avoir', ['numero' => $a->numero, 'facture' => $a->facture->numero, 'client' => $tiers]);
                $base = ['journal' => $r['journaux']['ventes'], 'date' => $a->date, 'piece' => $a->numero, 'libelle' => $libelle, 'tiers' => $tiers];

                $this->ligne($ecritures, $base, $r['comptes']['ventes'], $a->total_ht->millimes, 0);
                $this->ligne($ecritures, $base, $r['comptes']['tva'], $a->tva->millimes, 0);
                $this->ligne($ecritures, $base, $r['comptes']['timbre'], $a->timbre->millimes, 0);
                $ecritures->push($base + ['compte' => $compte, 'debit' => 0, 'credit' => $a->net->millimes, 'echeance' => null]);
            });

        Reglement::query()->whereBetween('date', $periode)->with('facture.client:id,compte_comptable,raison_sociale')
            ->orderBy('date')->orderBy('id')
            ->each(function (Reglement $reg) use ($ecritures, $r) {
                [$compte, $tiers] = $this->client($reg->facture);
                [$journal, $contrepartie] = $this->tresorerie($reg->mode, $r);
                $base = ['journal' => $journal, 'date' => $reg->date, 'piece' => $this->piece($reg), 'libelle' => $this->libelleReglement($reg, $tiers), 'tiers' => $tiers];

                $this->ligne($ecritures, $base + ['echeance' => $reg->echeance], $contrepartie, $reg->montant->millimes, 0);
                $ecritures->push($base + ['compte' => $compte, 'debit' => 0, 'credit' => $reg->montant->millimes, 'echeance' => null]);
            });

        // Dépôts de garantie : encaissement et remboursement (compte 165), trop-perçu rendu (compte client).
        DepotMouvement::query()->whereIn('type', [DepotMouvement::ENCAISSEMENT, DepotMouvement::REMBOURSEMENT, DepotMouvement::TROP_PERCU])
            ->whereBetween('date', $periode)->with('depot.client:id,compte_comptable,raison_sociale')
            ->orderBy('date')->orderBy('id')
            ->each(function (DepotMouvement $m) use ($ecritures, $r) {
                $client = $m->depot->client;
                $tiers = $client->raison_sociale;
                [$journal, $tresorerie] = $this->tresorerie($m->mode ?? ModeReglement::Virement, $r);
                if ($m->mode === ModeReglement::Cheque || $m->mode === ModeReglement::Traite) {
                    [$journal, $tresorerie] = [$r['journaux']['banque'], $r['comptes']['banque']];
                }
                $contrepartie = $m->type === DepotMouvement::TROP_PERCU ? $client->compte_comptable : $r['comptes']['cautions'];
                $base = [
                    'journal' => $journal, 'date' => $m->date, 'piece' => 'DG-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT),
                    'libelle' => __('comptabilite.labels.depot_'.$m->type, ['client' => $tiers]), 'tiers' => $tiers, 'echeance' => null,
                ];
                if ($m->type === DepotMouvement::ENCAISSEMENT) {
                    $ecritures->push($base + ['compte' => $tresorerie, 'debit' => $m->montant->millimes, 'credit' => 0]);
                    $ecritures->push($base + ['compte' => $contrepartie, 'debit' => 0, 'credit' => $m->montant->millimes]);
                } else {
                    $ecritures->push($base + ['compte' => $contrepartie, 'debit' => $m->montant->millimes, 'credit' => 0]);
                    $ecritures->push($base + ['compte' => $tresorerie, 'debit' => 0, 'credit' => $m->montant->millimes]);
                }
            });

        // Paiements en ligne : frais du prestataire (charge du centre) imputés sur le compte d'attente.
        PaiementEnLigne::query()->whereIn('statut', [PaiementEnLigne::PAYE, PaiementEnLigne::A_VERIFIER])->where('frais', '>', 0)
            ->whereBetween('paye_le', [$du->startOfDay(), $au->endOfDay()])->with(['facture:id,numero', 'client:id,raison_sociale'])->orderBy('paye_le')
            ->each(function (PaiementEnLigne $p) use ($ecritures, $r) {
                $base = [
                    'journal' => $r['journaux']['banque'], 'date' => $p->paye_le->startOfDay(), 'piece' => $p->facture->numero ?? $p->uuid,
                    'libelle' => __('comptabilite.labels.frais_en_ligne', ['prestataire' => __('paiements.providers.'.$p->prestataire), 'client' => $p->client->raison_sociale]),
                    'tiers' => null, 'echeance' => null,
                ];
                $ecritures->push($base + ['compte' => $r['comptes']['frais_bancaires'], 'debit' => $p->frais->millimes, 'credit' => 0]);
                $ecritures->push($base + ['compte' => $r['comptes']['en_ligne'], 'debit' => 0, 'credit' => $p->frais->millimes]);
            });

        if ($r['comptes_attente']) {
            Reglement::query()->whereIn('mode', [ModeReglement::Cheque->value, ModeReglement::Traite->value])
                ->whereBetween('rapproche_le', $periode)->with('facture.client:id,compte_comptable,raison_sociale')
                ->orderBy('rapproche_le')->orderBy('id')
                ->each(function (Reglement $reg) use ($ecritures, $r) {
                    [, $tiers] = $this->client($reg->facture);
                    $attente = $reg->mode === ModeReglement::Traite ? $r['comptes']['effets'] : $r['comptes']['cheques'];
                    $base = [
                        'journal' => $r['journaux']['banque'], 'date' => $reg->rapproche_le, 'piece' => $this->piece($reg),
                        'libelle' => __('comptabilite.labels.encaissement', ['mode' => mb_strtolower($reg->mode->label()), 'numero' => $reg->numero ?: '—', 'client' => $tiers]),
                        'tiers' => $tiers, 'echeance' => null,
                    ];
                    $ecritures->push($base + ['compte' => $r['comptes']['banque'], 'debit' => $reg->montant->millimes, 'credit' => 0]);
                    $ecritures->push($base + ['compte' => $attente, 'debit' => 0, 'credit' => $reg->montant->millimes]);
                });
        }

        /** @var Collection<int, Ecriture> $triees */
        $triees = $ecritures->sort(fn (array $a, array $b) => [$a['date']->toDateString(), $a['journal'], $a['piece']]
            <=> [$b['date']->toDateString(), $b['journal'], $b['piece']])->values();

        return $triees;
    }

    /**
     * Pièces déséquilibrées (doit rester vide).
     *
     * @param  Collection<int, Ecriture>  $ecritures
     * @return list<string>
     */
    public function desequilibres(Collection $ecritures): array
    {
        return $ecritures->groupBy(fn ($e) => $e['journal'].'|'.$e['piece'].'|'.$e['date']->toDateString())
            ->filter(fn (Collection $lignes) => $lignes->sum('debit') !== $lignes->sum('credit'))
            ->keys()->map(fn ($k) => (string) explode('|', (string) $k)[1])->values()->all();
    }

    /**
     * Totaux par compte (balance de la période).
     *
     * @param  Collection<int, Ecriture>  $ecritures
     * @return Collection<string, array{compte: string, debit: int, credit: int, solde: int}>
     */
    public function balance(Collection $ecritures): Collection
    {
        return $ecritures->groupBy('compte')->map(fn (Collection $l, $compte) => [
            'compte' => (string) $compte,
            'debit' => (int) $l->sum('debit'),
            'credit' => (int) $l->sum('credit'),
            'solde' => (int) $l->sum('debit') - (int) $l->sum('credit'),
        ])->sortKeys(SORT_STRING);
    }

    /**
     * Compte client figé sur la facture (instantané), à défaut celui de la fiche.
     *
     * @return array{0: string, 1: string}
     */
    private function client(Facture $f): array
    {
        $snapshot = $f->client_snapshot;

        return [
            (string) ($snapshot['compte_comptable'] ?? $f->client->compte_comptable),
            (string) ($snapshot['raison_sociale'] ?? $f->client->raison_sociale),
        ];
    }

    /**
     * @param  array{comptes: array<string, string>, journaux: array<string, string>, comptes_attente: bool, collectif_clients: string}  $r
     * @return array{0: string, 1: string} journal et compte de trésorerie
     */
    private function tresorerie(ModeReglement $mode, array $r): array
    {
        return match (true) {
            $mode === ModeReglement::Especes => [$r['journaux']['caisse'], $r['comptes']['caisse']],
            $mode === ModeReglement::RetenueSource => [$r['journaux']['od'], $r['comptes']['retenues']],
            $mode === ModeReglement::Caution => [$r['journaux']['od'], $r['comptes']['cautions']],
            $mode === ModeReglement::EnLigne => [$r['journaux']['banque'], $r['comptes']['en_ligne']],
            $mode === ModeReglement::Cheque && $r['comptes_attente'] => [$r['journaux']['banque'], $r['comptes']['cheques']],
            $mode === ModeReglement::Traite && $r['comptes_attente'] => [$r['journaux']['banque'], $r['comptes']['effets']],
            default => [$r['journaux']['banque'], $r['comptes']['banque']],
        };
    }

    private function piece(Reglement $reg): string
    {
        return 'RG-'.str_pad((string) $reg->id, 6, '0', STR_PAD_LEFT);
    }

    private function libelleReglement(Reglement $reg, string $tiers): string
    {
        $detail = collect([
            $reg->numero ? __('comptabilite.labels.numero', ['numero' => $reg->numero]) : null,
            $reg->banque,
            $reg->reference,
            $reg->echeance ? __('comptabilite.labels.echeance', ['date' => Fmt::date($reg->echeance)]) : null,
        ])->filter()->join(' ');

        return __('comptabilite.labels.reglement', [
            'mode' => $reg->mode->label(), 'detail' => $detail !== '' ? ' '.$detail : '', 'facture' => $reg->facture->numero, 'client' => $tiers,
        ]);
    }

    /**
     * Ajoute une ligne si son montant n'est pas nul (pas de ligne de timbre à zéro).
     *
     * @param  Collection<int, Ecriture>  $ecritures
     * @param  array<string, mixed>  $base
     */
    private function ligne(Collection $ecritures, array $base, string $compte, int $debit, int $credit): void
    {
        if ($debit === 0 && $credit === 0) {
            return;
        }
        $ecritures->push($base + ['compte' => $compte, 'debit' => $debit, 'credit' => $credit, 'echeance' => null]);
    }
}
