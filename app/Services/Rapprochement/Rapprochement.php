<?php

namespace App\Services\Rapprochement;

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\StatutLigneReleve;
use App\Models\AvisEcheance;
use App\Models\Client;
use App\Models\Facture;
use App\Models\FactureMois;
use App\Models\Reglement;
use App\Models\ReleveImporte;
use App\Models\ReleveLigne;
use App\Support\Money;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rapprochement bancaire : enregistre un relevé lu, reconnaît les chèques et traites déjà
 * saisis, propose une facture pour les autres crédits, puis crée les règlements validés.
 *
 * Score d'une facture ouverte dont le reste couvre le montant : numéro de facture dans le
 * libellé +5, mot de 4 lettres ou plus du nom du client +2, montant égal au reste +3,
 * COMPTE égal au compte comptable du client +4 (la recherche se limite alors à ce client).
 * Proposée à partir de 3 points ; à égalité, la facture la plus ancienne.
 */
final class Rapprochement
{
    public const SEUIL = 3;

    public const POINTS = ['numero' => 5, 'compte' => 4, 'montant' => 3, 'nom' => 2];

    public function __construct(private readonly EnregistrerReglement $enregistrer, private readonly RapprochementDebits $debits) {}

    /**
     * Mode déduit du libellé : CHQ / CHEQUE → chèque, EFFET / TRAITE → traite, sinon virement.
     */
    public static function mode(string $libelle): ModeReglement
    {
        $texte = ' '.preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($libelle))).' ';

        return match (true) {
            (bool) preg_match('/ (CHQ|CHEQUES?|CHEQ)\b/', $texte) => ModeReglement::Cheque,
            (bool) preg_match('/ (EFFETS?|TRAITES?)\b/', $texte) => ModeReglement::Traite,
            default => ModeReglement::Virement,
        };
    }

    /** Numéro de chèque ou de traite comparable : sans espaces ni zéros de tête. */
    public static function numero(?string $numero): string
    {
        return ltrim((string) preg_replace('/\s+/', '', strtoupper((string) $numero)), '0');
    }

    public function importer(LectureReleve $lecture, string $fichier, string $format): ReleveImporte
    {
        return DB::transaction(function () use ($lecture, $fichier, $format) {
            $dates = collect([...$lecture->lignes, ...$lecture->debits])->map(fn (LigneBrute $l) => $l->date);
            $releve = ReleveImporte::query()->create([
                'fichier' => Str::limit($fichier, 180, ''),
                'format' => $format,
                'lignes_lues' => $lecture->lignesLues,
                'ignorees_debit' => $lecture->ignoreesDebit,
                'ignorees_compte' => $lecture->ignoreesCompte,
                'du' => $dates->min(),
                'au' => $dates->max(),
                'importe_par' => auth()->id(),
            ]);

            /** @var array<int, int> $reserve millimes déjà proposés par facture dans ce relevé */
            $reserve = [];
            $vues = [];
            foreach ($lecture->lignes as $brute) {
                $mode = self::mode($brute->libelle);
                $empreinte = ReleveLigne::empreinte($brute->date, $brute->montant, $brute->reference, $brute->libelle);
                $ligne = new ReleveLigne([
                    'position' => $brute->position,
                    'date_operation' => $brute->date,
                    'libelle' => $brute->libelle,
                    'reference' => $brute->reference !== null ? Str::limit($brute->reference, 60, '') : null,
                    'compte' => $brute->compte !== null ? Str::limit($brute->compte, 30, '') : null,
                    'montant' => $brute->montant,
                    'mode' => $mode,
                    'empreinte' => $empreinte,
                ]);

                if (isset($vues[$empreinte]) || ReleveLigne::query()->where('sens', ReleveLigne::CREDIT)->where('empreinte', $empreinte)->exists()) {
                    $ligne->statut = StatutLigneReleve::Doublon;
                } elseif ($effet = $this->effetSaisi($ligne)) {
                    $effet->update(['rapproche_le' => $brute->date]);
                    activity('rapprochement')->performedOn($effet)->log(__('rapprochement.log.reconciled'));
                    $ligne->statut = StatutLigneReleve::Rapprochee;
                    $ligne->reglement_id = $effet->id;
                    $ligne->facture_id = $effet->facture_id;
                    $ligne->traite_le = now();
                } else {
                    $ligne->statut = StatutLigneReleve::ATraiter;
                    $suggestion = $this->suggerer($ligne, $reserve);
                    if ($suggestion !== null) {
                        $ligne->facture_id = $suggestion->facture->id;
                        $ligne->score = $suggestion->score;
                        $ligne->raisons = $suggestion->raisons;
                        $reserve[$suggestion->facture->id] = ($reserve[$suggestion->facture->id] ?? 0) + $brute->montant->millimes;
                    }
                }
                $vues[$empreinte] = true;
                $releve->lignes()->save($ligne);
            }
            $this->debits->importer($releve, $lecture->debits);

            return $releve;
        });
    }

    /**
     * Chèque ou traite déjà saisi et pas encore encaissé : même mode, même numéro (zéros de
     * tête ignorés) et même montant.
     */
    public function effetSaisi(ReleveLigne $ligne): ?Reglement
    {
        if (! $ligne->mode->exigeNumero() || self::numero($ligne->reference) === '') {
            return null;
        }

        return Reglement::query()
            ->where('mode', $ligne->mode->value)
            ->where('montant', $ligne->montant->millimes)
            ->whereNull('rapproche_le')
            ->whereNotNull('numero')
            ->orderBy('date')
            ->get()
            ->first(fn (Reglement $r) => self::numero($r->numero) === self::numero($ligne->reference));
    }

    /**
     * Meilleure facture ouverte pour la ligne, ou null sous le seuil.
     *
     * @param  array<int, int>  $reserve  montants déjà proposés par facture (même relevé)
     */
    public function suggerer(ReleveLigne $ligne, array $reserve = []): ?Suggestion
    {
        return $this->candidats($ligne, $reserve)->first(fn (Suggestion $s) => $s->score >= self::SEUIL);
    }

    /**
     * Factures ouvertes dont le reste couvre le montant, classées par score décroissant puis
     * par échéance.
     *
     * @param  array<int, int>  $reserve
     * @return \Illuminate\Support\Collection<int, Suggestion>
     */
    public function candidats(ReleveLigne $ligne, array $reserve = []): \Illuminate\Support\Collection
    {
        $montant = $ligne->montant->millimes;
        $client = $ligne->compte !== null
            ? Client::query()->where('compte_comptable', trim($ligne->compte))->first()
            : null;

        /** @var Collection<int, Facture> $factures */
        $factures = Facture::query()
            ->ouvertes()
            ->whereRaw('net - montant_regle - montant_credite >= ?', [$montant])
            ->when($client, fn ($q) => $q->where('client_id', $client?->id))
            ->with('client:id,raison_sociale,compte_comptable')
            ->orderBy('echeance')->orderBy('id')
            ->get();

        $libelle = strtoupper(Str::ascii($ligne->libelle));
        $compact = (string) preg_replace('/[^A-Z0-9]/', '', $libelle);
        $mots = array_filter(preg_split('/[^A-Z0-9]+/', $libelle) ?: [], fn ($m) => strlen($m) >= 4);
        $viaAvis = $this->piecesDesAvisCites($compact);

        return $factures
            ->map(function (Facture $f) use ($montant, $reserve, $client, $libelle, $compact, $mots, $viaAvis) {
                $reste = $f->reste()->millimes - ($reserve[$f->id] ?? 0);
                if ($reste < $montant) {
                    return null;
                }
                $raisons = [];
                // Numéro de la pièce, ou du mémoire dont elle est issue (virement libellé MR-…).
                foreach (array_filter([$f->numero, $f->memoire_numero]) as $numero) {
                    if (str_contains($libelle, $numero) || str_contains($compact, (string) preg_replace('/[^A-Z0-9]/', '', $numero))) {
                        $raisons[] = 'numero';
                        break;
                    }
                }
                // Avis d'échéance cité (virement libellé AE-…) : pièce émise pour ce client et ce mois.
                if (! in_array('numero', $raisons, true) && in_array($f->id, $viaAvis, true)) {
                    $raisons[] = 'numero';
                }
                if ($client !== null) {
                    $raisons[] = 'compte';
                }
                if ($reste === $montant) {
                    $raisons[] = 'montant';
                }
                $nom = array_filter(preg_split('/[^A-Z0-9]+/', strtoupper(Str::ascii($f->client->raison_sociale))) ?: [], fn ($m) => strlen($m) >= 4);
                if (array_intersect($nom, $mots) !== []) {
                    $raisons[] = 'nom';
                }

                return new Suggestion($f, array_sum(array_map(fn ($r) => self::POINTS[$r], $raisons)), $raisons);
            })
            ->filter()
            ->sortBy([fn (Suggestion $a, Suggestion $b) => $b->score <=> $a->score])
            ->values();
    }

    /**
     * Pièces (facture ou mémoire) des mois dont un avis d'échéance est cité dans le libellé.
     *
     * @return list<int>
     */
    private function piecesDesAvisCites(string $compact): array
    {
        if (! preg_match_all('/AE(\d{4})(\d{4})/', $compact, $m, PREG_SET_ORDER)) {
            return [];
        }
        $numeros = array_map(fn (array $x) => 'AE-'.$x[1].'-'.$x[2], $m);
        $avis = AvisEcheance::query()->whereIn('numero', $numeros)->get(['client_id', 'mois']);
        if ($avis->isEmpty()) {
            return [];
        }

        return FactureMois::query()
            ->where(function ($q) use ($avis) {
                foreach ($avis as $a) {
                    $q->orWhere(fn ($w) => $w->where('client_id', $a->client_id)->where('mois_actif', $a->mois));
                }
            })
            ->pluck('facture_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Crée le règlement de la ligne sur la facture choisie (ou proposée), avec le mode
     * détecté et la date du relevé ; le règlement est encaissé (rapproché) d'office.
     */
    public function valider(ReleveLigne $ligne, ?int $factureId = null): Reglement
    {
        return DB::transaction(function () use ($ligne, $factureId) {
            $ligne = ReleveLigne::query()->whereKey($ligne->id)->where('sens', ReleveLigne::CREDIT)->lockForUpdate()->firstOrFail();
            if ($ligne->statut !== StatutLigneReleve::ATraiter) {
                throw new DomainException(__('rapprochement.errors.already_done'));
            }
            $facture = Facture::query()->find($factureId ?? $ligne->facture_id);
            if ($facture === null) {
                throw new DomainException(__('rapprochement.errors.no_invoice'));
            }

            $numero = $ligne->mode->exigeNumero() ? ($ligne->reference ?? '—') : null;
            $reglement = $this->enregistrer->handle($facture, [
                'date' => $ligne->date_operation,
                'mode' => $ligne->mode,
                'montant' => $ligne->montant,
                'reference' => Str::limit($ligne->mode->exigeNumero() ? $ligne->libelle : ($ligne->reference ?? $ligne->libelle), 60, ''),
                'numero' => $numero,
                'source' => 'releve',
                'rapproche_le' => $ligne->date_operation,
            ]);

            $ligne->update([
                'statut' => StatutLigneReleve::Validee,
                'facture_id' => $facture->id,
                'score' => $factureId !== null && $factureId !== $ligne->facture_id ? null : $ligne->score,
                'raisons' => $factureId !== null && $factureId !== $ligne->facture_id ? null : $ligne->raisons,
                'reglement_id' => $reglement->id,
                'traite_le' => now(),
                'traite_par' => auth()->id(),
            ]);

            return $reglement;
        });
    }

    /**
     * Valide toutes les lignes à traiter qui ont une proposition ; les échecs (reste
     * insuffisant depuis l'import, facture annulée…) restent à traiter.
     *
     * @return array{validees: int, echecs: int}
     */
    public function validerSuggestions(ReleveImporte $releve): array
    {
        $validees = $echecs = 0;
        $lignes = $releve->lignes()->where('statut', StatutLigneReleve::ATraiter->value)->whereNotNull('facture_id')->get();
        foreach ($lignes as $ligne) {
            try {
                $this->valider($ligne);
                $validees++;
            } catch (DomainException) {
                $echecs++;
            }
        }

        return ['validees' => $validees, 'echecs' => $echecs];
    }

    /**
     * Choisit à la main la facture d'une ligne à traiter (null pour retirer la proposition).
     */
    public function choisir(ReleveLigne $ligne, ?int $factureId): void
    {
        if ($ligne->statut !== StatutLigneReleve::ATraiter) {
            throw new DomainException(__('rapprochement.errors.already_done'));
        }
        if ($factureId !== null) {
            $facture = Facture::query()->ouvertes()->find($factureId);
            if ($facture === null) {
                throw new DomainException(__('rapprochement.errors.no_invoice'));
            }
            if ($ligne->montant->greaterThan($facture->reste())) {
                throw new DomainException(__('factures.errors.over_rest', ['reste' => $facture->reste()->format()]));
            }
        }
        $ligne->update(['facture_id' => $factureId, 'score' => null, 'raisons' => null]);
    }

    public function ignorer(ReleveLigne $ligne): void
    {
        if (! in_array($ligne->statut, [StatutLigneReleve::ATraiter, StatutLigneReleve::Doublon], true)) {
            throw new DomainException(__('rapprochement.errors.already_done'));
        }
        $ligne->update(['statut' => StatutLigneReleve::Ignoree, 'traite_le' => now(), 'traite_par' => auth()->id()]);
    }

    /** Remet une ligne ignorée (ou un doublon) à traiter. */
    public function retablir(ReleveLigne $ligne): void
    {
        if (! in_array($ligne->statut, [StatutLigneReleve::Ignoree, StatutLigneReleve::Doublon], true)) {
            throw new DomainException(__('rapprochement.errors.already_done'));
        }
        $ligne->update(['statut' => StatutLigneReleve::ATraiter, 'traite_le' => null, 'traite_par' => null]);
    }

    /** Montant en millimes encore à traiter dans le relevé. */
    public function resteATraiter(ReleveImporte $releve): Money
    {
        return Money::ofMillimes((int) $releve->lignes()->reorder()->where('statut', StatutLigneReleve::ATraiter->value)->sum('montant'));
    }
}
