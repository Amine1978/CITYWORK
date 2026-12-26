<?php

namespace App\Services\Depenses;

use App\Enums\ModeReglement;
use App\Enums\StatutDepense;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\DepenseFichier;
use App\Models\DepensePaiement;
use App\Models\DepenseRecurrente;
use App\Models\ReleveLigne;
use App\Support\Fmt;
use App\Support\Money;
use App\Support\RetenueSource;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Enregistrement, paiement et suppression des dépenses. Une dépense payée reste modifiable,
 * mais jamais en dessous de ce qui a été réglé ; une retenue à la source fige ses montants.
 */
final class Depenses
{
    public const DISQUE = 'local';

    public const TYPES_FICHIERS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public const TAILLE_MAX_KO = 10240;

    /**
     * Crée ou modifie une dépense. Une dépense préparée (brouillon) est confirmée.
     *
     * @param  array{fournisseur_id: int|null, categorie_id: int, libelle: string, numero_piece: string|null, date: CarbonImmutable, echeance: CarbonImmutable|null, tva_deductible: bool, note?: string|null, rs_taux?: int|null, rs_base?: string|null, rs_code?: string|null}  $donnees
     */
    public function enregistrer(array $donnees, MontantsDepense $m, ?Depense $depense = null): Depense
    {
        if (! $m->net()->isPositive()) {
            throw new DomainException(__('depenses.errors.zero'));
        }

        if (($donnees['rs_taux'] ?? null) !== null && $donnees['fournisseur_id'] === null) {
            throw new DomainException(__('depenses.errors.withholding_supplier'));
        }

        return DB::transaction(function () use ($donnees, $m, $depense) {
            if ($depense !== null) {
                $depense = Depense::query()->whereKey($depense->id)->lockForUpdate()->firstOrFail();
            }
            if ($donnees['fournisseur_id'] !== null && $donnees['numero_piece'] !== null) {
                $double = Depense::query()->where('fournisseur_id', $donnees['fournisseur_id'])->where('numero_piece', $donnees['numero_piece'])
                    ->when($depense, fn ($q) => $q->whereKeyNot($depense?->id))->first();
                if ($double !== null) {
                    throw new DomainException(__('depenses.errors.duplicate', ['numero' => $donnees['numero_piece'], 'date' => Fmt::date($double->date)]));
                }
            }
            $echeance = $donnees['echeance'] ?? $donnees['date'];
            if ($echeance->lessThan($donnees['date'])) {
                throw new DomainException(__('depenses.errors.due_before'));
            }
            $attributs = ['echeance' => $echeance, 'total_ht' => $m->ht, 'tva' => $m->tva, 'lignes_tva' => $m->ventilation(), 'timbre' => $m->timbre, 'net' => $m->net(),
                'cout' => $m->cout($donnees['tva_deductible'])] + $donnees;

            if ($depense === null) {
                return Depense::query()->create($attributs + ['statut' => StatutDepense::APayer, 'cree_par' => auth()->id()]);
            }

            if ($depense->montant_regle->greaterThan($m->net())) {
                throw new DomainException(__('depenses.errors.below_paid', ['montant' => $depense->montant_regle->format()]));
            }
            $change = ! $depense->total_ht->equals($m->ht) || ! $depense->tva->equals($m->tva) || $depense->fournisseur_id !== $donnees['fournisseur_id'];
            if ($change && $depense->paiements()->retenues()->exists()) {
                throw new DomainException(__('depenses.errors.withheld'));
            }
            $depense->update($attributs);
            $depense->recalculer();

            return $depense;
        });
    }

    /**
     * Paie tout ou partie d'une dépense, avec au besoin une retenue à la source : la retenue
     * et le paiement soldent ensemble la dette envers le fournisseur.
     *
     * @param  array{date: CarbonImmutable, mode: ModeReglement, montant: Money, reference?: string|null, numero?: string|null, banque?: string|null, echeance?: CarbonImmutable|null, rs_taux?: int|null, rs_base?: string|null, rs_code?: string|null, source?: string, rapproche_le?: CarbonImmutable|null}  $p
     */
    public function payer(Depense $depense, array $p): DepensePaiement
    {
        return DB::transaction(function () use ($depense, $p) {
            $depense = Depense::query()->whereKey($depense->id)->lockForUpdate()->firstOrFail();
            if (! $depense->estOuverte()) {
                throw new DomainException(__($depense->estBrouillon() ? 'depenses.errors.draft' : 'depenses.errors.paid'));
            }
            $mode = $p['mode'];
            if (! in_array($mode, self::modes(), true)) {
                throw new DomainException(__('depenses.errors.mode'));
            }
            if ($p['date']->isFuture()) {
                throw new DomainException(__('factures.errors.date_future'));
            }
            if (! $p['montant']->isPositive()) {
                throw new DomainException(__('depenses.errors.zero'));
            }
            if ($mode->exigeNumero() && blank($p['numero'] ?? null)) {
                throw new DomainException(__('depenses.errors.number'));
            }
            if ($mode->exigeEcheance() && ($p['echeance'] ?? null) === null) {
                throw new DomainException(__('depenses.errors.bill_due'));
            }

            $retenue = Money::zero();
            $taux = $p['rs_taux'] ?? null;
            if ($taux !== null) {
                if ($depense->fournisseur_id === null) {
                    throw new DomainException(__('depenses.errors.withholding_supplier'));
                }
                if ($depense->paiements()->retenues()->exists()) {
                    throw new DomainException(__('depenses.errors.withholding_once'));
                }
                $retenue = self::retenue($depense, $taux, $p['rs_base'] ?? RetenueSource::TTC);
            }
            if ($retenue->plus($p['montant'])->greaterThan($depense->reste())) {
                throw new DomainException(__('factures.errors.over_rest', ['reste' => $depense->reste()->minus($retenue)->format()]));
            }

            if ($retenue->isPositive()) {
                $depense->paiements()->create(['date' => $p['date'], 'mode' => ModeReglement::RetenueSource, 'montant' => $retenue,
                    'rs_taux' => $taux, 'rs_base' => $p['rs_base'] ?? RetenueSource::TTC, 'rs_code' => $p['rs_code'] ?? null, 'saisi_par' => auth()->id()]);
            }
            $paiement = $depense->paiements()->create([
                'date' => $p['date'], 'mode' => $mode, 'montant' => $p['montant'], 'reference' => $p['reference'] ?? null,
                'numero' => $mode->exigeNumero() ? ($p['numero'] ?? null) : null, 'banque' => $p['banque'] ?? null,
                'echeance' => $mode->exigeEcheance() ? ($p['echeance'] ?? null) : null,
                'source' => $p['source'] ?? 'manuel', 'rapproche_le' => $p['rapproche_le'] ?? null, 'saisi_par' => auth()->id(),
            ]);
            $depense->recalculer();

            return $paiement;
        });
    }

    /** Retenue à la source sur la dépense : TTC hors timbre, ou TVA. */
    public static function retenue(Depense $depense, int $taux, string $base): Money
    {
        return ($base === RetenueSource::TVA ? $depense->tva : $depense->total_ht->plus($depense->tva))->percent($taux);
    }

    /**
     * @return list<ModeReglement>
     */
    public static function modes(): array
    {
        return [ModeReglement::Virement, ModeReglement::Especes, ModeReglement::Cheque, ModeReglement::Carte, ModeReglement::Traite, ModeReglement::Autre];
    }

    /** Supprime un paiement saisi par erreur ; débité en banque ou reversé à l'État, il reste. */
    public function supprimerPaiement(DepensePaiement $paiement): Depense
    {
        return DB::transaction(function () use ($paiement) {
            $depense = Depense::query()->whereKey($paiement->depense_id)->lockForUpdate()->firstOrFail();
            if ($paiement->rapproche_le !== null) {
                throw new DomainException(__('depenses.errors.reconciled'));
            }
            if ($paiement->reverse_le !== null) {
                throw new DomainException(__('depenses.errors.remitted'));
            }
            ReleveLigne::query()->where('depense_paiement_id', $paiement->id)->update(['depense_paiement_id' => null]);
            $paiement->delete();
            $depense->recalculer();

            return $depense;
        });
    }

    /** Chèque ou traite émis : débité en banque à cette date. */
    public function marquerDebite(DepensePaiement $paiement, CarbonImmutable $le): void
    {
        if (! $paiement->mode->exigeNumero() || $paiement->rapproche_le !== null) {
            throw new DomainException(__('depenses.errors.not_pending'));
        }
        if ($le->lessThan($paiement->date) || $le->isFuture()) {
            throw new DomainException(__('depenses.errors.debit_date'));
        }
        $paiement->update(['rapproche_le' => $le]);
    }

    /** Supprime une dépense sans paiement, et ses justificatifs. */
    public function supprimer(Depense $depense): void
    {
        $fichiers = DB::transaction(function () use ($depense) {
            $depense = Depense::query()->whereKey($depense->id)->lockForUpdate()->firstOrFail();
            if ($depense->paiements()->exists()) {
                throw new DomainException(__('depenses.errors.has_payments'));
            }
            $fichiers = $depense->fichiers()->pluck('fichier')->all();
            $depense->delete();

            return $fichiers;
        });
        Storage::disk(self::DISQUE)->delete($fichiers);
    }

    public function joindre(Depense $depense, UploadedFile $fichier): DepenseFichier
    {
        $extension = mb_strtolower($fichier->getClientOriginalExtension() ?: (string) $fichier->guessExtension());
        if (! in_array($extension, self::TYPES_FICHIERS, true)) {
            throw new DomainException(__('dossiers.errors.format'));
        }
        $chemin = $fichier->storeAs('depenses/'.$depense->id, Str::uuid()->toString().'.'.$extension, self::DISQUE);
        if ($chemin === false) {
            throw new DomainException(__('dossiers.errors.storage'));
        }
        try {
            return $depense->fichiers()->create([
                'fichier' => $chemin, 'nom_original' => mb_substr($fichier->getClientOriginalName(), 0, 255),
                'mime' => (string) ($fichier->getMimeType() ?: 'application/octet-stream'), 'taille' => (int) $fichier->getSize(), 'depose_par' => auth()->id(),
            ]);
        } catch (Throwable $e) {
            Storage::disk(self::DISQUE)->delete($chemin);
            throw $e;
        }
    }

    public function supprimerFichier(DepenseFichier $fichier): void
    {
        $chemin = $fichier->fichier;
        $fichier->delete();
        Storage::disk(self::DISQUE)->delete($chemin);
    }

    // --- Dépenses récurrentes ------------------------------------------------------------

    /**
     * Prépare les dépenses récurrentes dues jusqu'au mois en cours. Le prochain mois avance à
     * chaque préparation : une dépense écartée n'est pas proposée de nouveau.
     */
    public function preparer(?CarbonImmutable $aujourdhui = null, ?DepenseRecurrente $seule = null): int
    {
        $limite = ($aujourdhui ?? CarbonImmutable::today())->format('Y-m');
        $ids = DepenseRecurrente::query()->actives()->where('prochain_mois', '<=', $limite)
            ->when($seule, fn ($q) => $q->whereKey($seule?->id))->pluck('id');
        $nombre = 0;
        foreach ($ids as $id) {
            $nombre += DB::transaction(function () use ($id, $limite) {
                $r = DepenseRecurrente::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                $mois = $r->moisJusqua($limite);
                $f = $r->fournisseur; // Sa retenue habituelle est reprise.
                foreach ($mois as $m) {
                    $date = $r->dateDuMois($m);
                    $montants = new MontantsDepense($r->total_ht, $r->tva, $r->timbre);
                    Depense::query()->create([
                        'fournisseur_id' => $r->fournisseur_id, 'categorie_id' => $r->categorie_id, 'recurrente_id' => $r->id, 'periode' => $m,
                        'libelle' => Str::limit($r->libelle, 140, '').' – '.Fmt::mois($m), 'date' => $date, 'echeance' => $date->addDays($r->echeance_jours),
                        'total_ht' => $r->total_ht, 'tva' => $r->tva, 'lignes_tva' => $montants->ventilation(), 'timbre' => $r->timbre, 'net' => $montants->net(),
                        'tva_deductible' => $r->tva_deductible, 'cout' => $montants->cout($r->tva_deductible), 'statut' => StatutDepense::Brouillon,
                        'rs_taux' => $f?->rs_taux, 'rs_base' => $f?->rs_base, 'rs_code' => $f?->rs_code,
                    ]);
                    $r->prochain_mois = $r->apres($m);
                }
                $r->save();

                return count($mois);
            });
        }

        return $nombre;
    }

    /** Confirme une dépense préparée, sans la modifier. */
    public function confirmer(Depense $depense): void
    {
        DB::transaction(function () use ($depense) {
            $depense = Depense::query()->whereKey($depense->id)->lockForUpdate()->firstOrFail();
            if (! $depense->estBrouillon()) {
                throw new DomainException(__('depenses.errors.confirmed'));
            }
            $depense->update(['statut' => StatutDepense::APayer, 'cree_par' => auth()->id()]);
        });
    }

    // --- Budgets ---------------------------------------------------------------------------

    /**
     * Budget et dépensé par catégorie sur une période (coût, dépenses confirmées).
     *
     * @return list<array{categorie: DepenseCategorie, depense: Money, budget: Money|null, ecart: Money|null, taux: int|null, depasse: bool}>
     */
    public function budgets(CarbonImmutable $du, CarbonImmutable $au, int $nombreMois = 1): array
    {
        $sommes = Depense::query()->confirmees()->whereBetween('date', [$du->toDateString(), $au->toDateString()])
            ->toBase()->selectRaw('categorie_id, sum(cout) as s')->groupBy('categorie_id')->pluck('s', 'categorie_id');
        $lignes = [];
        foreach (DepenseCategorie::query()->orderBy('position')->orderBy('nom')->get() as $c) {
            $depense = (int) ($sommes[$c->id] ?? 0);
            if (! $c->actif && $depense === 0) {
                continue;
            }
            $budget = $c->budget_mensuel?->times($nombreMois);
            $lignes[] = [
                'categorie' => $c, 'depense' => Money::ofMillimes($depense), 'budget' => $budget,
                'ecart' => $budget?->minus(Money::ofMillimes($depense)),
                'taux' => $budget !== null && $budget->isPositive() ? intdiv($depense * 100, $budget->millimes) : null,
                'depasse' => $budget !== null && $depense > $budget->millimes,
            ];
        }

        return $lignes;
    }

    /** Dépassement du budget du mois par la catégorie de cette dépense, ou null. */
    public function depassement(Depense $depense): ?Money
    {
        $budget = $depense->categorie->budget_mensuel;
        if ($budget === null) {
            return null;
        }
        $total = (int) Depense::query()->confirmees()->where('categorie_id', $depense->categorie_id)
            ->whereBetween('date', [$depense->date->startOfMonth()->toDateString(), $depense->date->endOfMonth()->toDateString()])->sum('cout');

        return $total > $budget->millimes ? Money::ofMillimes($total - $budget->millimes) : null;
    }
}
