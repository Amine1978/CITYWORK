<?php

namespace App\Services;

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\StatutContrat;
use App\Models\Avoir;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Contrat;
use App\Models\DepotGarantie;
use App\Models\DepotMouvement;
use App\Models\Facture;
use App\Models\Service;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dépôts de garantie : montant demandé selon la formule (mois × prix mensuel), encaissement,
 * transfert au renouvellement et solde à la sortie (impayés, frais de remise en état,
 * remboursement du reste et des trop-perçus).
 */
class DepotsGarantie
{
    public const SERVICE_REMISE = 'Remise en état';

    public function __construct(
        private readonly EnregistrerReglement $regler,
        private readonly Consommations $consommations,
    ) {}

    public function montantPropose(Contrat $contrat): Money
    {
        $contrat->loadMissing('formule');
        $mois = max(0, (int) $contrat->formule->caution_mois);

        return $mois > 0 ? $contrat->prixMensuelEffectif()->times($mois) : Money::zero();
    }

    /**
     * À la création d'un contrat : reprend le dépôt du contrat renouvelé, sinon en demande un
     * si la formule prévoit une caution.
     */
    public function pourContrat(Contrat $contrat): ?DepotGarantie
    {
        if ($contrat->precedent_id) {
            $depot = DepotGarantie::query()->ouverts()->where('contrat_id', $contrat->precedent_id)->first();
            if ($depot) {
                $depot->update(['contrat_id' => $contrat->id]);

                return $depot;
            }
        }
        $montant = $this->montantPropose($contrat);
        if ($montant->isZero() || DepotGarantie::query()->ouverts()->where('client_id', $contrat->client_id)->exists()) {
            return null;
        }

        return DepotGarantie::query()->create(['client_id' => $contrat->client_id, 'contrat_id' => $contrat->id, 'montant' => $montant]);
    }

    /**
     * Dépôt du client (ouvert, ou le dernier), créé à la demande avec un montant nul.
     */
    public function duClient(Client $client, bool $creer = false): ?DepotGarantie
    {
        $depot = DepotGarantie::query()->where('client_id', $client->id)->with(['mouvements.facture:id,numero', 'contrat.formule'])
            ->orderByRaw('statut = ?', [DepotGarantie::SOLDE])->latest('id')->first();
        if ($depot === null && $creer) {
            $contrat = $client->contrats()->where('statut', '!=', StatutContrat::Annule->value)->latest('date_debut')->first();
            $depot = DepotGarantie::query()->create(['client_id' => $client->id, 'contrat_id' => $contrat?->id, 'montant' => Money::zero()]);
            $depot->setRelation('mouvements', collect());
        }

        return $depot;
    }

    public function modifierMontant(DepotGarantie $depot, Money $montant): void
    {
        if ($depot->estSolde()) {
            throw new DomainException(__('depots.errors.solde'));
        }
        if ($depot->encaisse()->greaterThan($montant)) {
            throw new DomainException(__('depots.errors.below_cashed', ['montant' => $depot->encaisse()->format()]));
        }
        $depot->update(['montant' => $montant]);
        $this->majStatut($depot);
    }

    /**
     * @param  array{date: CarbonImmutable, mode: ModeReglement, montant: Money, numero?: string|null, banque?: string|null, reference?: string|null}  $data
     */
    public function encaisser(DepotGarantie $depot, array $data): DepotMouvement
    {
        return DB::transaction(function () use ($depot, $data) {
            $depot = DepotGarantie::query()->whereKey($depot->id)->lockForUpdate()->firstOrFail();
            if ($depot->estSolde()) {
                throw new DomainException(__('depots.errors.solde'));
            }
            if (! $data['montant']->isPositive() || $data['montant']->greaterThan($depot->resteAEncaisser())) {
                throw new DomainException(__('depots.errors.over', ['reste' => $depot->resteAEncaisser()->format()]));
            }
            $m = $depot->mouvements()->create([
                'type' => DepotMouvement::ENCAISSEMENT, 'date' => $data['date'], 'montant' => $data['montant'],
                'mode' => $data['mode'], 'numero' => $data['numero'] ?? null, 'banque' => $data['banque'] ?? null,
                'reference' => $data['reference'] ?? null, 'saisi_par' => auth()->id(),
            ]);
            $this->majStatut($depot);
            activity('depots')->performedOn($depot)->log(__('depots.log.cashed', ['montant' => $data['montant']->format()]));

            return $m;
        });
    }

    /**
     * Supprime un encaissement (erreur de saisie), tant que le dépôt n'est pas soldé.
     */
    public function supprimerEncaissement(DepotMouvement $mouvement): void
    {
        DB::transaction(function () use ($mouvement) {
            $depot = DepotGarantie::query()->whereKey($mouvement->depot_id)->lockForUpdate()->firstOrFail();
            if ($depot->estSolde() || $mouvement->type !== DepotMouvement::ENCAISSEMENT) {
                throw new DomainException(__('depots.errors.solde'));
            }
            $mouvement->delete();
            $this->majStatut($depot);
        });
    }

    /**
     * Le solde est possible quand le client n'a plus de contrat en cours (sortie passée ou du jour).
     */
    public function soldable(Client $client, ?CarbonImmutable $today = null): bool
    {
        $today ??= CarbonImmutable::today();

        return ! $client->contrats()->whereIn('statut', [StatutContrat::Actif->value, StatutContrat::Resilie->value, StatutContrat::Modifie->value])
            ->whereDate('date_fin', '>', $today->toDateString())->exists();
    }

    /**
     * Aperçu du solde : montant détenu, impayés imputables, trop-perçus à rendre.
     *
     * @return array{detenu: Money, impayes: Collection<int, Facture>, total_impayes: Money, trop_percus: Collection<int, Avoir>, total_trop_percus: Money}
     */
    public function apercuSolde(Client $client, ?DepotGarantie $depot): array
    {
        $impayes = Facture::query()->where('client_id', $client->id)->ouvertes()->orderBy('echeance')->orderBy('id')->get();
        $trop = Avoir::query()->where('partiel', true)->where('a_rembourser', '>', 0)->whereNull('rembourse_le')
            ->whereHas('facture', fn ($q) => $q->where('client_id', $client->id))->with('facture:id,numero')->get();

        return [
            'detenu' => $depot?->solde() ?? Money::zero(),
            'impayes' => $impayes,
            'total_impayes' => Money::ofMillimes((int) $impayes->sum(fn (Facture $f) => $f->reste()->millimes)),
            'trop_percus' => $trop,
            'total_trop_percus' => Money::ofMillimes((int) $trop->sum(fn (Avoir $a) => $a->a_rembourser->millimes)),
        ];
    }

    /**
     * Solde à la sortie : facture les frais de remise en état, impute la caution sur les
     * factures impayées (les plus anciennes d'abord), rembourse le reste et les trop-perçus.
     *
     * @param  array{date: CarbonImmutable, mode: ModeReglement, frais?: Money|null, frais_designation?: string|null, numero?: string|null, banque?: string|null, reference?: string|null}  $data
     * @return array{depot: DepotGarantie, impute: Money, rembourse: Money, trop_percu: Money, frais: Facture|null}
     */
    public function solder(Client $client, array $data): array
    {
        if (! $this->soldable($client)) {
            throw new DomainException(__('depots.errors.contract_running'));
        }

        return DB::transaction(function () use ($client, $data) {
            $depot = $this->duClient($client, creer: true);
            $depot = DepotGarantie::query()->whereKey($depot?->id)->lockForUpdate()->firstOrFail();
            if ($depot->estSolde()) {
                throw new DomainException(__('depots.errors.solde'));
            }
            $date = $data['date'];

            // 1. Frais de remise en état : une consommation facturée tout de suite.
            $pieceFrais = null;
            $frais = $data['frais'] ?? null;
            if ($frais !== null && $frais->isPositive()) {
                $service = Service::query()->firstOrCreate(['nom' => self::SERVICE_REMISE], ['unite' => 'forfait', 'prix_unitaire' => Money::zero(), 'actif' => false]);
                Consommation::query()->create([
                    'client_id' => $client->id, 'service_id' => $service->id, 'date' => $date->toDateString(),
                    'quantite' => 1, 'unite' => 'forfait', 'prix_unitaire' => $frais, 'saisi_par' => auth()->id(),
                    'designation' => mb_substr(trim((string) ($data['frais_designation'] ?? '')) ?: self::SERVICE_REMISE, 0, 80),
                ]);
                $pieceFrais = $this->consommations->facturer($client);
            }

            // 2. Imputation de la caution sur les impayés.
            $disponible = $depot->solde();
            $impute = Money::zero();
            foreach (Facture::query()->where('client_id', $client->id)->ouvertes()->orderBy('echeance')->orderBy('id')->get() as $facture) {
                if (! $disponible->isPositive()) {
                    break;
                }
                $montant = $facture->reste()->greaterThan($disponible) ? $disponible : $facture->reste();
                if (! $montant->isPositive()) {
                    continue;
                }
                $reglement = $this->regler->handle($facture, ['date' => $date, 'mode' => ModeReglement::Caution, 'montant' => $montant, 'reference' => __('depots.imputation_ref')]);
                $depot->mouvements()->create(['type' => DepotMouvement::IMPUTATION, 'date' => $date, 'montant' => $montant, 'mode' => ModeReglement::Caution, 'facture_id' => $facture->id, 'reglement_id' => $reglement->id, 'saisi_par' => auth()->id()]);
                $disponible = $disponible->minus($montant);
                $impute = $impute->plus($montant);
            }

            $commun = ['date' => $date, 'mode' => $data['mode'], 'numero' => $data['numero'] ?? null, 'banque' => $data['banque'] ?? null, 'reference' => $data['reference'] ?? null, 'saisi_par' => auth()->id()];

            // 3. Remboursement du reste de la caution.
            if ($disponible->isPositive()) {
                $depot->mouvements()->create(['type' => DepotMouvement::REMBOURSEMENT, 'montant' => $disponible] + $commun);
            }

            // 4. Trop-perçus (avoirs partiels sur factures déjà réglées).
            $trop = Money::zero();
            foreach (Avoir::query()->where('partiel', true)->where('a_rembourser', '>', 0)->whereNull('rembourse_le')
                ->whereHas('facture', fn ($q) => $q->where('client_id', $client->id))->lockForUpdate()->get() as $avoir) {
                $depot->mouvements()->create(['type' => DepotMouvement::TROP_PERCU, 'montant' => $avoir->a_rembourser, 'facture_id' => $avoir->facture_id] + $commun);
                $avoir->update(['rembourse_le' => $date]);
                $trop = $trop->plus($avoir->a_rembourser);
            }

            $depot->update(['statut' => DepotGarantie::SOLDE, 'solde_le' => $date]);
            activity('depots')->performedOn($depot)->log(__('depots.log.settled', ['impute' => $impute->format(), 'rembourse' => $disponible->format()]));

            return ['depot' => $depot->fresh(['mouvements']) ?? $depot, 'impute' => $impute, 'rembourse' => $disponible, 'trop_percu' => $trop, 'frais' => $pieceFrais];
        });
    }

    private function majStatut(DepotGarantie $depot): void
    {
        $depot->unsetRelation('mouvements');
        $statut = $depot->montant->isPositive() && ! $depot->resteAEncaisser()->isPositive() ? DepotGarantie::ENCAISSE : DepotGarantie::ATTENDU;
        if ($depot->statut !== $statut) {
            $depot->update(['statut' => $statut]);
        }
    }
}
