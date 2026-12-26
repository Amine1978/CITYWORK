<?php

namespace App\Services\Rapprochement;

use App\Enums\ModeReglement;
use App\Enums\StatutLigneReleve;
use App\Models\Depense;
use App\Models\DepensePaiement;
use App\Models\ReleveImporte;
use App\Models\ReleveLigne;
use App\Services\Depenses\Depenses;
use App\Services\Depenses\MontantsDepense;
use App\Support\Money;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Débits d'un relevé bancaire : reconnaît les chèques et traites émis, retrouve un paiement
 * déjà saisi, sinon propose la dépense à payer la plus probable.
 *
 * Score d'une dépense ouverte dont le reste couvre le montant : n° de la facture du
 * fournisseur dans le libellé +5, montant égal au reste +3, mot de 4 lettres ou plus du nom
 * du fournisseur +2 ; proposée à partir de 3 points, la plus ancienne d'abord.
 */
final class RapprochementDebits
{
    public const POINTS = ['numero' => 5, 'montant' => 3, 'nom' => 2];

    /** Écart maximal, en jours, entre un paiement saisi et son débit en banque. */
    public const JOURS = 10;

    public function __construct(private readonly Depenses $depenses) {}

    /**
     * @param  list<LigneBrute>  $debits
     */
    public function importer(ReleveImporte $releve, array $debits): void
    {
        $vues = [];
        $reserve = [];
        $pris = [];
        foreach ($debits as $brute) {
            $empreinte = ReleveLigne::empreinte($brute->date, $brute->montant, $brute->reference, $brute->libelle);
            $ligne = new ReleveLigne([
                'position' => $brute->position, 'sens' => ReleveLigne::DEBIT, 'date_operation' => $brute->date, 'libelle' => $brute->libelle,
                'reference' => $brute->reference !== null ? Str::limit($brute->reference, 60, '') : null,
                'compte' => $brute->compte !== null ? Str::limit($brute->compte, 30, '') : null,
                'montant' => $brute->montant, 'mode' => self::mode($brute->libelle), 'empreinte' => $empreinte, 'statut' => StatutLigneReleve::ATraiter,
            ]);

            if (isset($vues[$empreinte]) || ReleveLigne::query()->where('sens', ReleveLigne::DEBIT)->where('empreinte', $empreinte)->exists()) {
                $ligne->statut = StatutLigneReleve::Doublon;
            } elseif ($effet = $this->effetEmis($ligne)) {
                $effet->update(['rapproche_le' => $brute->date]);
                $ligne->fill(['statut' => StatutLigneReleve::Rapprochee, 'depense_id' => $effet->depense_id, 'depense_paiement_id' => $effet->id, 'traite_le' => now()]);
            } elseif ($paiement = $this->paiementSaisi($ligne, $pris)) {
                $ligne->fill(['depense_id' => $paiement->depense_id, 'depense_paiement_id' => $paiement->id]);
                $pris[] = $paiement->id;
            } else {
                $s = $this->candidats($ligne, $reserve)[0] ?? null;
                if ($s !== null && $s['score'] >= Rapprochement::SEUIL) {
                    $ligne->fill(['depense_id' => $s['depense']->id, 'score' => $s['score'], 'raisons' => $s['raisons']]);
                    $reserve[$s['depense']->id] = ($reserve[$s['depense']->id] ?? 0) + $brute->montant->millimes;
                }
            }
            $vues[$empreinte] = true;
            $releve->debits()->save($ligne);
        }
    }

    /** Chèque, traite ou carte d'après le libellé, sinon virement. */
    public static function mode(string $libelle): ModeReglement
    {
        $mode = Rapprochement::mode($libelle);
        $texte = ' '.preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($libelle))).' ';

        return $mode === ModeReglement::Virement && preg_match('/ (CARTE|CB|TPE)\b/', $texte) === 1 ? ModeReglement::Carte : $mode;
    }

    private function effetEmis(ReleveLigne $ligne): ?DepensePaiement
    {
        $numero = Rapprochement::numero($ligne->reference);
        if (! $ligne->mode->exigeNumero() || $numero === '') {
            return null;
        }

        return DepensePaiement::query()->where('mode', $ligne->mode->value)->where('montant', $ligne->montant->millimes)
            ->whereNull('rapproche_le')->orderBy('date')->get()
            ->first(fn (DepensePaiement $p) => Rapprochement::numero($p->numero) === $numero);
    }

    /**
     * Paiement déjà saisi du même montant (à quelques jours près pour un virement) : proposé, pas
     * rapproché d'office, car deux paiements peuvent avoir le même montant.
     *
     * @param  list<int>  $exclus
     */
    private function paiementSaisi(ReleveLigne $ligne, array $exclus): ?DepensePaiement
    {
        if ($ligne->mode->exigeNumero()) {
            // Relevé sans n° : l'effet émis du même montant, le plus ancien, est proposé.
            return Rapprochement::numero($ligne->reference) !== '' ? null : DepensePaiement::query()->where('mode', $ligne->mode->value)
                ->whereNull('rapproche_le')->where('montant', $ligne->montant->millimes)->whereNotIn('id', $exclus)->orderBy('date')->orderBy('id')->first();
        }
        $date = $ligne->date_operation;

        return DepensePaiement::query()->sorties()->whereNull('rapproche_le')->where('montant', $ligne->montant->millimes)
            ->whereNotIn('mode', [ModeReglement::Especes->value, ModeReglement::Cheque->value, ModeReglement::Traite->value])
            ->whereBetween('date', [$date->subDays(self::JOURS)->toDateString(), $date->addDays(self::JOURS)->toDateString()])
            ->whereNotIn('id', $exclus)->get()
            ->sortBy(fn (DepensePaiement $p) => abs($p->date->diffInDays($date)))->first();
    }

    /**
     * Dépenses à payer dont le reste couvre le montant, les plus probables en premier.
     *
     * @param  array<int, int>  $reserve  millimes déjà proposés par dépense dans ce relevé
     * @return list<array{depense: Depense, score: int, raisons: list<string>}>
     */
    public function candidats(ReleveLigne $ligne, array $reserve = []): array
    {
        $montant = $ligne->montant->millimes;
        $libelle = strtoupper(Str::ascii($ligne->libelle.' '.$ligne->reference));
        $compact = (string) preg_replace('/[^A-Z0-9]/', '', $libelle);
        $mots = self::mots($libelle);
        $lignes = [];
        foreach (Depense::query()->ouvertes()->whereRaw('net - montant_regle >= ?', [$montant])->with('fournisseur:id,nom')
            ->orderBy('echeance')->orderBy('id')->get() as $d) {
            $reste = $d->reste()->millimes - ($reserve[$d->id] ?? 0);
            if ($reste < $montant) {
                continue;
            }
            $raisons = [];
            $numero = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii((string) $d->numero_piece)));
            if (strlen($numero) >= 4 && str_contains($compact, $numero)) {
                $raisons[] = 'numero';
            }
            // Virement net de la retenue à la source prévue.
            if ($reste === $montant || ($d->rs_taux !== null && $reste - $d->retenuePrevue()->millimes === $montant)) {
                $raisons[] = 'montant';
            }
            if (array_intersect(self::mots(strtoupper(Str::ascii($d->tiers()))), $mots) !== []) {
                $raisons[] = 'nom';
            }
            $lignes[] = ['depense' => $d, 'score' => (int) array_sum(array_map(fn (string $r) => self::POINTS[$r], $raisons)), 'raisons' => $raisons];
        }
        usort($lignes, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return $lignes;
    }

    /**
     * @return list<string>
     */
    private static function mots(string $texte): array
    {
        return array_values(array_filter(preg_split('/[^A-Z0-9]+/', $texte) ?: [], fn (string $m) => strlen($m) >= 4));
    }

    /**
     * Valide la proposition : le paiement déjà saisi est marqué débité, sinon la dépense est
     * payée du montant de la ligne, à la date du relevé.
     */
    public function valider(ReleveLigne $ligne, ?int $depenseId = null): DepensePaiement
    {
        return DB::transaction(function () use ($ligne, $depenseId) {
            $ligne = $this->verrouiller($ligne);
            if ($depenseId === null && $ligne->depense_paiement_id !== null) {
                $paiement = DepensePaiement::query()->whereKey($ligne->depense_paiement_id)->lockForUpdate()->firstOrFail();
                if ($paiement->rapproche_le !== null) {
                    throw new DomainException(__('depenses.errors.reconciled'));
                }
                $paiement->update(['rapproche_le' => $ligne->date_operation]);
                $statut = StatutLigneReleve::Rapprochee;
            } else {
                $depense = Depense::query()->find($depenseId ?? $ligne->depense_id);
                if ($depense === null) {
                    throw new DomainException(__('rapprochement.debits.none_chosen'));
                }
                // La retenue prévue est opérée avec le paiement, sauf si le fournisseur a tout reçu.
                $prevue = $depense->retenuePrevue();
                $retenue = $prevue->isPositive() && $ligne->montant->plus($prevue)->lessThanOrEqual($depense->reste())
                    ? ['rs_taux' => $depense->rs_taux, 'rs_base' => $depense->rs_base, 'rs_code' => $depense->rs_code] : [];
                $paiement = $this->depenses->payer($depense, $retenue + [
                    'date' => $ligne->date_operation, 'mode' => $ligne->mode, 'montant' => $ligne->montant,
                    'reference' => Str::limit($ligne->libelle, 60, ''), 'numero' => $ligne->mode->exigeNumero() ? Str::limit($ligne->reference ?? '—', 30, '') : null,
                    'echeance' => $ligne->mode->exigeEcheance() ? $ligne->date_operation : null,
                    'source' => 'releve', 'rapproche_le' => $ligne->date_operation,
                ]);
                $statut = StatutLigneReleve::Validee;
            }
            $ligne->update(['statut' => $statut, 'depense_id' => $paiement->depense_id, 'depense_paiement_id' => $paiement->id,
                'traite_le' => now(), 'traite_par' => auth()->id()]);

            return $paiement;
        });
    }

    /**
     * Crée la dépense d'une ligne et la paie : le montant débité est le total payé, TVA comprise.
     *
     * @param  array{fournisseur_id: int|null, categorie_id: int, libelle: string, taux: int, tva_deductible: bool}  $donnees
     */
    public function creer(ReleveLigne $ligne, array $donnees): DepensePaiement
    {
        return DB::transaction(function () use ($ligne, $donnees) {
            $ligne = $this->verrouiller($ligne);
            $depense = $this->depenses->enregistrer([
                'fournisseur_id' => $donnees['fournisseur_id'], 'categorie_id' => $donnees['categorie_id'], 'libelle' => $donnees['libelle'],
                'numero_piece' => null, 'date' => $ligne->date_operation, 'echeance' => null, 'tva_deductible' => $donnees['tva_deductible'],
            ], MontantsDepense::duTotal($ligne->montant, $donnees['taux'], Money::zero()));

            return $this->valider($ligne, $depense->id);
        });
    }

    public function choisir(ReleveLigne $ligne, int $depenseId): void
    {
        $this->exigerATraiter($ligne);
        $depense = Depense::query()->ouvertes()->find($depenseId);
        if ($depense === null) {
            throw new DomainException(__('rapprochement.debits.none_chosen'));
        }
        if ($ligne->montant->greaterThan($depense->reste())) {
            throw new DomainException(__('factures.errors.over_rest', ['reste' => $depense->reste()->format()]));
        }
        $ligne->update(['depense_id' => $depense->id, 'depense_paiement_id' => null, 'score' => null, 'raisons' => null]);
    }

    public function reste(ReleveImporte $releve): Money
    {
        return Money::ofMillimes((int) $releve->debits()->reorder()->where('statut', StatutLigneReleve::ATraiter->value)->sum('montant'));
    }

    private function verrouiller(ReleveLigne $ligne): ReleveLigne
    {
        $ligne = ReleveLigne::query()->whereKey($ligne->id)->where('sens', ReleveLigne::DEBIT)->lockForUpdate()->firstOrFail();
        $this->exigerATraiter($ligne);

        return $ligne;
    }

    private function exigerATraiter(ReleveLigne $ligne): void
    {
        if ($ligne->statut !== StatutLigneReleve::ATraiter) {
            throw new DomainException(__('rapprochement.errors.already_done'));
        }
    }

    /** Libellé lisible proposé pour une nouvelle dépense. */
    public static function libelle(ReleveLigne $ligne): string
    {
        return Str::limit(Str::ucfirst(mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $ligne->libelle)))), 160, '');
    }

    /** Frais prélevés par la banque, d'après le libellé. */
    public static function estFraisBancaire(string $libelle): bool
    {
        return preg_match('/\b(COMMISSIONS?|COMM|FRAIS|AGIOS?|INTERETS DEBITEURS|TENUE DE COMPTE)\b/', strtoupper(Str::ascii($libelle))) === 1;
    }
}
