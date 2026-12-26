<?php

namespace App\Actions\Contrats;

use App\Actions\Facturation\AnnulerMemoire;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\StatutAvis;
use App\Enums\StatutContrat;
use App\Enums\StatutFacture;
use App\Enums\TypeDocument;
use App\Enums\TypeFacture;
use App\Models\AvisEcheance;
use App\Models\Avoir;
use App\Models\Consommation;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Occupation;
use App\Services\AvisEcheances;
use App\Services\ElFatoora\ElFatoora;
use App\Services\Numerotation;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Résiliation d'un contrat à une date de sortie (préavis réglable) : le contrat prend fin à
 * la sortie, le bureau est libéré, le dernier mois est facturé au prorata. Les pièces
 * d'abonnement qui dépassent la sortie sont annulées puis refacturées si elles ne sont pas
 * réglées ; sinon un avoir partiel crédite la part au-delà de la sortie (le trop-perçu est
 * rendu au solde du dépôt de garantie).
 *
 * @phpstan-type Effet array{facture: Facture, credit_ht: Money, mois: list<string>, action: string}
 */
class ResilierContrat
{
    public function __construct(
        private readonly EmettreAvoir $avoir,
        private readonly AnnulerMemoire $annulerMemoire,
        private readonly FacturerAbonnements $abonnements,
        private readonly AvisEcheances $avis,
        private readonly Numerotation $numerotation,
    ) {}

    /**
     * Pièces touchées par une sortie à cette date : « annuler » (non réglée, refacturée
     * jusqu'à la sortie) ou « crediter » (réglée : avoir partiel).
     *
     * @return list<Effet>
     */
    public function effets(Contrat $contrat, CarbonImmutable $sortie): array
    {
        $simule = (clone $contrat)->setAttribute('date_fin', $sortie);
        $pieces = Facture::query()->where('contrat_id', $contrat->id)->where('type', TypeFacture::Abonnement->value)
            ->where('statut', '!=', StatutFacture::Annulee->value)->with('moisCouverts')->orderBy('id')->get();

        $effets = [];
        foreach ($pieces as $f) {
            $mois = $f->moisCouverts->pluck('mois')->all();
            if ($mois === []) {
                continue;
            }
            $attendu = Money::zero();
            foreach ($mois as $m) {
                foreach (FacturerAbonnements::lignesDuMois($simule, $m) as $l) {
                    $attendu = $attendu->plus($l['prix_unitaire']->times($l['quantite']));
                }
            }
            $consos = Money::ofMillimes((int) Consommation::query()->where('facture_id', $f->id)->get()->sum(fn (Consommation $c) => $c->montant()->millimes));
            $abonnement = $f->total_ht->minus($consos);
            $credit = $abonnement->minus($attendu);
            if (! $credit->isPositive()) {
                continue;
            }
            $effets[] = [
                'facture' => $f,
                'credit_ht' => $credit,
                'mois' => $mois,
                'action' => $f->montant_regle->isZero() ? 'annuler' : 'crediter',
            ];
        }

        return $effets;
    }

    /**
     * @return array{contrat: Contrat, annulees: list<string>, avoirs: list<Avoir>, refacturees: list<Facture>}
     */
    public function handle(Contrat $contrat, CarbonImmutable $sortie, string $motif, bool $parClient = false, ?CarbonImmutable $demandeLe = null): array
    {
        return DB::transaction(function () use ($contrat, $sortie, $motif, $parClient, $demandeLe) {
            $contrat = Contrat::query()->with('formule')->whereKey($contrat->id)->lockForUpdate()->firstOrFail();
            if (! $contrat->estResiliable()) {
                throw new DomainException(__('resiliations.errors.not_resiliable'));
            }
            if ($sortie->lt($contrat->date_debut) || $sortie->gt($contrat->date_fin)) {
                throw new DomainException(__('resiliations.errors.out_of_contract', ['du' => Fmt::date($contrat->date_debut), 'au' => Fmt::date($contrat->date_fin)]));
            }

            $libelleMotif = __('resiliations.credit_motif', ['date' => Fmt::date($sortie)]);
            $moisSortie = $sortie->format('Y-m');
            $annulees = [];
            $avoirs = [];
            $aRefacturer = [];

            foreach ($this->effets($contrat, $sortie) as $effet) {
                $f = Facture::query()->whereKey($effet['facture']->id)->lockForUpdate()->firstOrFail();
                if ($effet['action'] === 'annuler') {
                    $f->estMemoire() ? $this->annulerMemoire->handle($f, $libelleMotif) : $this->avoir->handle($f, $libelleMotif);
                    $annulees[] = $f->numero;
                    $aRefacturer = [...$aRefacturer, ...array_filter($effet['mois'], fn (string $m) => $m <= $moisSortie)];

                    continue;
                }
                $avoirs[] = $this->avoirPartiel($f, $effet['credit_ht'], $effet['mois'], $sortie, $libelleMotif);
            }

            $contrat->update([
                'date_fin_initiale' => $contrat->date_fin_initiale ?? $contrat->date_fin,
                'date_fin' => $sortie->toDateString(),
                'statut' => StatutContrat::Resilie,
                'resiliation_statut' => Contrat::RESILIATION_EFFECTUEE,
                'resiliation_demandee_le' => ($contrat->resiliation_demandee_le ?? $demandeLe ?? CarbonImmutable::today())->toDateString(),
                'resiliation_par_client' => $parClient || $contrat->resiliation_par_client,
                'resiliation_motif' => mb_substr($motif, 0, 255) ?: $contrat->resiliation_motif,
                'resilie_le' => CarbonImmutable::today()->toDateString(),
                'resilie_par' => auth()->id(),
            ]);

            // Bureau libéré à la sortie.
            foreach (Occupation::query()->where('contrat_id', $contrat->id)->get() as $o) {
                if ($o->du->gt($sortie)) {
                    $o->delete();
                } elseif ($o->au->gt($sortie)) {
                    $o->update(['au' => $sortie->toDateString()]);
                }
            }

            // Mois annulés jusqu'à la sortie : refacturés au prorata.
            $refacturees = [];
            $mois = array_values(array_intersect(array_unique($aRefacturer), $this->abonnements->moisFacturables($contrat)));
            sort($mois);
            if ($mois !== []) {
                $refacturees[] = $this->abonnements->facturerPeriode($contrat, CarbonImmutable::parse($mois[0].'-01'), CarbonImmutable::parse(end($mois).'-01'));
            }

            // Avis d'échéance devenus faux : mois après la sortie, et mois de sortie incomplet.
            $finMois = $sortie->endOfMonth()->startOfDay();
            AvisEcheance::query()->where('contrat_id', $contrat->id)->where('statut', StatutAvis::Emis->value)
                ->where(fn ($q) => $q->where('mois', '>', $moisSortie)->when($sortie->lt($finMois), fn ($w) => $w->orWhere('mois', $moisSortie)))
                ->get()->each(fn (AvisEcheance $a) => $this->avis->annuler($a, $libelleMotif));

            activity('contrats')->performedOn($contrat)->withProperties(['sortie' => $sortie->toDateString(), 'motif' => $motif])
                ->log(__('resiliations.log.done', ['date' => Fmt::date($sortie)]));

            return ['contrat' => $contrat, 'annulees' => $annulees, 'avoirs' => $avoirs, 'refacturees' => $refacturees];
        });
    }

    /**
     * Demande de résiliation depuis le portail, à valider par le centre.
     */
    public function demander(Contrat $contrat, CarbonImmutable $souhaitee, string $motif): Contrat
    {
        if (! $contrat->estResiliable() || $contrat->resiliationDemandee()) {
            throw new DomainException(__('resiliations.errors.not_resiliable'));
        }
        $auPlusTot = $contrat->sortieAuPlusTot();
        if ($souhaitee->lt($auPlusTot) || $souhaitee->gt($contrat->date_fin)) {
            throw new DomainException(__('resiliations.errors.too_early', ['date' => Fmt::date($auPlusTot), 'fin' => Fmt::date($contrat->date_fin)]));
        }
        $contrat->update([
            'resiliation_statut' => Contrat::RESILIATION_DEMANDEE,
            'resiliation_demandee_le' => CarbonImmutable::today()->toDateString(),
            'resiliation_souhaitee' => $souhaitee->toDateString(),
            'resiliation_par_client' => true,
            'resiliation_motif' => mb_substr(trim($motif), 0, 255) ?: null,
            'resiliation_refus' => null,
        ]);
        activity('contrats')->performedOn($contrat)->log(__('resiliations.log.requested', ['date' => Fmt::date($souhaitee)]));

        return $contrat;
    }

    public function refuser(Contrat $contrat, string $motif): Contrat
    {
        if (! $contrat->resiliationDemandee()) {
            throw new DomainException(__('resiliations.errors.no_request'));
        }
        $contrat->update(['resiliation_statut' => Contrat::RESILIATION_REFUSEE, 'resiliation_refus' => mb_substr(trim($motif), 0, 255)]);
        activity('contrats')->performedOn($contrat)->log(__('resiliations.log.refused'));

        return $contrat;
    }

    /**
     * @param  list<string>  $mois
     */
    private function avoirPartiel(Facture $f, Money $ht, array $mois, CarbonImmutable $sortie, string $motif): Avoir
    {
        $tva = $ht->percent($f->taux_tva);
        $net = $ht->plus($tva);
        $apres = $f->montant_regle->plus($f->montant_credite)->plus($net)->minus($f->net);
        $credites = array_values(array_filter($mois, fn (string $m) => $m >= $sortie->format('Y-m')));
        $date = CarbonImmutable::today();

        $avoir = Avoir::query()->create([
            'numero' => $this->numerotation->suivant(TypeDocument::Avoir, $date),
            'facture_id' => $f->id,
            'date' => $date,
            'motif' => $motif,
            'partiel' => true,
            'designation' => __('resiliations.credit_line', ['numero' => $f->numero, 'date' => Fmt::date($sortie), 'mois' => implode(', ', $credites)]),
            'taux_tva' => $f->taux_tva,
            'total_ht' => $ht,
            'tva' => $tva,
            'timbre' => Money::zero(),
            'net' => $net,
            'a_rembourser' => $apres->isPositive() ? $apres : Money::zero(),
            'cree_par' => auth()->id(),
        ]);

        $f->montant_credite = $f->montant_credite->plus($net);
        $f->recalculer();
        // Mois postérieurs à la sortie : plus couverts (un nouveau contrat pourra les facturer).
        $f->moisCouverts()->where('mois', '>', $sortie->format('Y-m'))->update(['mois_actif' => null]);
        app(ElFatoora::class)->planifier($avoir);

        return $avoir;
    }
}
