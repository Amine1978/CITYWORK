<?php

namespace App\Services;

use App\Actions\Facturation\AnnulerMemoire;
use App\Actions\Facturation\EmettreAvoir;
use App\Enums\StatutContrat;
use App\Enums\StatutFacture;
use App\Models\Annulation;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Occupation;
use App\Models\ReservationSalle;
use App\Models\Service;
use App\Services\Annulation\DevisAnnulation;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Annulation des réservations de salle et de bureau, avec ou sans frais.
 *
 * - Gratuite si le préavis est respecté (heures avant le début pour une salle, jours pour un
 *   bureau), sinon frais = taux % du montant HT de référence (salle : montant des jours
 *   annulés ; bureau : un mois du prix du contrat). L'accueil peut modifier ou offrir les
 *   frais ; le client, sur le portail, se voit appliquer la règle.
 * - Les frais deviennent une consommation de service « Frais d'annulation », facturée avec la
 *   prochaine pièce d'abonnement ou seule (page Services).
 * - Réservation déjà facturée : sa pièce est annulée (avoir ou annulation du mémoire) si elle
 *   n'a aucun règlement ; sinon l'annulation est refusée (remboursement à traiter à part).
 */
class Annulations
{
    public const SERVICE_FRAIS = 'Frais d’annulation';

    public function __construct(
        private readonly EmettreAvoir $avoir,
        private readonly AnnulerMemoire $annulerMemoire,
    ) {}

    // --- Salles ----------------------------------------------------------------

    /**
     * @param  Collection<int, ReservationSalle>  $jours  jours à annuler (non annulés)
     */
    public function devisSalle(Collection $jours, bool $parLeClient = false, ?CarbonImmutable $maintenant = null): DevisAnnulation
    {
        $maintenant ??= CarbonImmutable::now();
        $regles = Centre::current()->reglesAnnulation();
        $jours = $jours->filter(fn (ReservationSalle $j) => ! $j->estAnnulee())->sortBy(fn (ReservationSalle $j) => $j->debut())->values();
        /** @var ReservationSalle|null $premier */
        $premier = $jours->first();
        if ($premier === null) {
            return $this->devisBloque(__('annulations.errors.nothing'));
        }
        $premier->loadMissing('salle');

        $reference = Money::ofMillimes((int) $jours->sum(fn (ReservationSalle $j) => $j->montant_ht->millimes));
        $limite = $premier->debut()->subHours($regles['salle_heures']);
        $gratuit = $maintenant->lessThanOrEqualTo($limite);
        $libelle = $jours->count() > 1
            ? __('annulations.label_salle_period', ['salle' => $premier->salle->nom, 'du' => Fmt::date($premier->date), 'au' => Fmt::date($jours->last()->date), 'creneau' => mb_strtolower($premier->creneau->label())])
            : __('annulations.label_salle', ['salle' => $premier->salle->nom, 'date' => Fmt::date($premier->date), 'creneau' => mb_strtolower($premier->creneau->label())]);

        $blocage = null;
        if ($parLeClient && $jours->contains(fn (ReservationSalle $j) => $j->debut()->lessThanOrEqualTo($maintenant))) {
            $blocage = __('annulations.errors.started');
        }
        $pieces = $this->piecesSalle($jours);
        $blocage ??= $this->blocagePieces($pieces);

        return new DevisAnnulation($libelle, $reference, $regles['salle_taux'], $limite, $gratuit,
            $gratuit ? Money::zero() : $reference->percent($regles['salle_taux'] * 100), $pieces, $blocage);
    }

    /**
     * Annule les jours de salle. $frais : null applique la règle ; sinon montant retenu (zéro : offert).
     *
     * @param  Collection<int, ReservationSalle>  $jours
     */
    public function annulerSalle(Collection $jours, ?Money $frais = null, bool $parLeClient = false): Annulation
    {
        return DB::transaction(function () use ($jours, $frais, $parLeClient) {
            $verrouilles = ReservationSalle::query()->withoutGlobalScopes()->whereIn('id', $jours->pluck('id')->all())
                ->lockForUpdate()->get();
            $devis = $this->devisSalle($verrouilles, $parLeClient);
            if (! $devis->possible()) {
                throw new DomainException((string) $devis->blocage);
            }
            $aAnnuler = $verrouilles->filter(fn (ReservationSalle $j) => ! $j->estAnnulee());

            $pieces = $this->annulerPieces($devis->pieces);
            // Jours d'une pièce annulée qui restent réservés : de nouveau à facturer.
            if ($devis->pieces->isNotEmpty()) {
                ReservationSalle::query()->withoutGlobalScopes()->whereIn('facture_id', $devis->pieces->pluck('id')->all())
                    ->whereNotIn('id', $aAnnuler->pluck('id')->all())->whereNull('annulee_le')->update(['facture_id' => null]);
            }
            $aAnnuler->each(fn (ReservationSalle $j) => $j->update(['annulee_le' => CarbonImmutable::now()]));

            $tries = $aAnnuler->sortBy(fn (ReservationSalle $j) => $j->debut())->values();
            /** @var ReservationSalle $premier */
            $premier = $tries->first();
            /** @var ReservationSalle $dernier */
            $dernier = $tries->last();

            return $this->enregistrer('salle', Client::query()->findOrFail($premier->client_id), $devis, $frais, $parLeClient, $pieces,
                $premier->date, $dernier->date, null);
        });
    }

    /**
     * @param  Collection<int, ReservationSalle>  $jours
     * @return Collection<int, Facture>
     */
    private function piecesSalle(Collection $jours): Collection
    {
        $ids = $jours->pluck('facture_id')->filter()->unique()->values()->all();

        return $ids === [] ? collect() : Facture::query()->whereIn('id', $ids)->where('statut', '!=', StatutFacture::Annulee->value)->get();
    }

    // --- Bureaux ---------------------------------------------------------------

    public function devisBureau(Occupation $occupation, bool $parLeClient = false, ?CarbonImmutable $aujourdhui = null): DevisAnnulation
    {
        $aujourdhui ??= CarbonImmutable::today();
        $regles = Centre::current()->reglesAnnulation();
        $occupation->loadMissing(['bureau', 'contrat']);
        $contrat = $occupation->contrat;

        $reference = $contrat ? $contrat->prixMensuelEffectif() : Money::zero();
        $limite = $occupation->du->startOfDay()->subDays($regles['bureau_jours']);
        $gratuit = $aujourdhui->lessThanOrEqualTo($limite);
        $libelle = __('annulations.label_bureau', ['bureau' => $occupation->bureau->intitule, 'du' => Fmt::date($occupation->du), 'au' => Fmt::date($occupation->au)]);

        $blocage = null;
        if (! $occupation->du->greaterThan($aujourdhui)) {
            $blocage = __('annulations.errors.bureau_started');
        } elseif ($contrat && ! $contrat->date_debut->greaterThan($aujourdhui)) {
            $blocage = __('annulations.errors.contract_started');
        } elseif ($contrat && $contrat->statut !== StatutContrat::Actif) {
            $blocage = __('annulations.errors.contract_closed');
        }
        $pieces = $contrat
            ? Facture::query()->where('contrat_id', $contrat->id)->where('statut', '!=', StatutFacture::Annulee->value)->get()
            : collect();
        $blocage ??= $this->blocagePieces($pieces);

        return new DevisAnnulation($libelle, $reference, $regles['bureau_taux'], $limite, $gratuit,
            $gratuit ? Money::zero() : $reference->percent($regles['bureau_taux'] * 100), $pieces, $blocage);
    }

    /**
     * Annule une réservation de bureau qui n'a pas commencé. Réservation d'un contrat : le
     * contrat (pas encore commencé) est annulé avec elle et ne sera jamais facturé.
     */
    public function annulerBureau(Occupation $occupation, ?Money $frais = null, bool $parLeClient = false): Annulation
    {
        return DB::transaction(function () use ($occupation, $frais, $parLeClient) {
            $occupation = Occupation::query()->withoutGlobalScopes()->whereKey($occupation->id)->lockForUpdate()->firstOrFail();
            $devis = $this->devisBureau($occupation, $parLeClient);
            if (! $devis->possible()) {
                throw new DomainException((string) $devis->blocage);
            }

            $pieces = $this->annulerPieces($devis->pieces);
            $contrat = $occupation->contrat;
            if ($contrat) {
                Contrat::query()->whereKey($contrat->id)->update(['statut' => StatutContrat::Annule->value]);
                activity('contrats')->performedOn($contrat)->causedBy(auth()->user())->log(__('annulations.log.contract'));
            }
            $client = Client::query()->findOrFail($occupation->client_id);
            $annulation = $this->enregistrer('bureau', $client, $devis, $frais, $parLeClient, $pieces, $occupation->du, $occupation->au, $contrat?->id);
            $occupation->delete();

            return $annulation;
        });
    }

    // --- Commun ------------------------------------------------------------------

    /**
     * @param  Collection<int, Facture>  $pieces
     */
    private function blocagePieces(Collection $pieces): ?string
    {
        $reglee = $pieces->first(fn (Facture $f) => ! $f->montant_regle->isZero());

        return $reglee ? __('annulations.errors.paid', ['numero' => $reglee->numero]) : null;
    }

    /**
     * @param  Collection<int, Facture>  $pieces
     * @return list<string> numéros des pièces annulées
     */
    private function annulerPieces(Collection $pieces): array
    {
        $numeros = [];
        foreach ($pieces as $piece) {
            $motif = __('annulations.piece_motif');
            $piece->estMemoire() ? $this->annulerMemoire->handle($piece, $motif) : $this->avoir->handle($piece, $motif);
            $numeros[] = $piece->numero;
        }

        return $numeros;
    }

    /**
     * @param  list<string>  $pieces
     */
    private function enregistrer(string $type, Client $client, DevisAnnulation $devis, ?Money $frais, bool $parLeClient, array $pieces, CarbonImmutable $debut, CarbonImmutable $fin, ?int $contratId): Annulation
    {
        // Le client n'ajuste pas les frais : la règle s'applique.
        $retenus = $parLeClient || $frais === null ? $devis->frais : $frais;
        if ($retenus->isNegative()) {
            throw new DomainException(__('annulations.errors.negative'));
        }
        $regle = match (true) {
            ! $retenus->isZero() => Annulation::FRAIS,
            $devis->gratuit || $devis->frais->isZero() => Annulation::GRATUIT,
            default => Annulation::OFFERT,
        };

        $consommation = null;
        if (! $retenus->isZero()) {
            $service = Service::query()->firstOrCreate(['nom' => self::SERVICE_FRAIS], ['unite' => 'forfait', 'prix_unitaire' => Money::zero(), 'actif' => false]);
            $consommation = Consommation::query()->create([
                'client_id' => $client->id,
                'service_id' => $service->id,
                'date' => CarbonImmutable::today()->toDateString(),
                'quantite' => 1,
                'designation' => mb_substr(__('annulations.fee_line', ['libelle' => $devis->libelle]), 0, 80),
                'unite' => 'forfait',
                'prix_unitaire' => $retenus,
                'saisi_par' => auth()->id(),
            ]);
        }

        $annulation = Annulation::query()->create([
            'client_id' => $client->id,
            'type' => $type,
            'libelle' => $devis->libelle,
            'debut' => $debut->toDateString(),
            'fin' => $fin->toDateString(),
            'reference' => $devis->reference,
            'frais' => $retenus,
            'regle' => $regle,
            'par_le_client' => $parLeClient,
            'consommation_id' => $consommation?->id,
            'pieces_annulees' => $pieces === [] ? null : $pieces,
            'contrat_id' => $contratId,
            'cree_par' => auth()->id(),
        ]);

        activity($type === 'salle' ? 'salles' : 'bureaux')->performedOn($annulation)->causedBy(auth()->user())
            ->withProperties(['client' => $client->raison_sociale, 'frais' => $retenus->toDecimal(), 'regle' => $regle, 'pieces' => $pieces, 'par_le_client' => $parLeClient])
            ->log(__('annulations.log.cancelled', ['libelle' => $devis->libelle]));

        return $annulation;
    }

    private function devisBloque(string $raison): DevisAnnulation
    {
        return new DevisAnnulation('', Money::zero(), 0, CarbonImmutable::now(), true, Money::zero(), collect(), $raison);
    }
}
