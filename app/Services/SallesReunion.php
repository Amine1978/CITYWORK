<?php

namespace App\Services;

use App\Actions\Facturation\EmettreFacture;
use App\Enums\Creneau;
use App\Enums\TypeFacture;
use App\Exceptions\SalleIndisponible;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\ReservationSalle;
use App\Models\Salle;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Salles de réunion : disponibilités par demi-journée, réservation sans chevauchement
 * (salle verrouillée pendant la vérification), tarif avec les demi-journées incluses dans
 * la formule du client, annulation et facturation de la réservation.
 */
class SallesReunion
{
    public function __construct(private readonly EmettreFacture $emettre) {}

    /**
     * Réservation confirmée qui occupe déjà une partie du créneau.
     */
    public function conflit(int $salleId, CarbonImmutable $date, Creneau $creneau, ?int $ignorer = null): ?ReservationSalle
    {
        return ReservationSalle::query()->withoutGlobalScopes()->confirmees()
            // Sans le scope du portail : le message de conflit (accueil) nomme l'autre client.
            ->with(['salle:id,nom', 'client' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'raison_sociale'])])
            ->where('salle_id', $salleId)->whereDate('date', $date->toDateString())
            ->when($ignorer, fn ($q) => $q->whereKeyNot($ignorer))
            ->get()
            ->first(fn (ReservationSalle $r) => $r->creneau->chevauche($creneau));
    }

    /**
     * Occupation des salles actives sur une période : [salle_id][Y-m-d][matin|apres_midi] => réservation.
     *
     * @return array<int, array<string, array<string, ReservationSalle>>>
     */
    public function planning(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $grille = [];
        ReservationSalle::query()->withoutGlobalScopes()->confirmees()
            ->with(['client' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'raison_sociale', 'passager'])])
            ->whereBetween('date', [$du->toDateString(), $au->toDateString()])
            ->get()
            ->each(function (ReservationSalle $r) use (&$grille) {
                foreach ($r->creneau->demis() as $demi) {
                    $grille[$r->salle_id][$r->date->toDateString()][$demi->value] = $r;
                }
            });

        return $grille;
    }

    /**
     * Créneaux libres d'une salle à une date (un créneau déjà commencé n'est plus proposé).
     *
     * @return list<Creneau>
     */
    public function creneauxLibres(Salle $salle, CarbonImmutable $date, ?CarbonImmutable $maintenant = null): array
    {
        $maintenant ??= CarbonImmutable::now();
        $pris = $this->planning($date, $date)[$salle->id][$date->toDateString()] ?? [];

        return array_values(array_filter(Creneau::cases(), fn (Creneau $c) => collect($c->demis())->every(fn (Creneau $d) => ! isset($pris[$d->value]))
            && CarbonImmutable::parse($date->toDateString().' '.$c->debut())->greaterThan($maintenant)));
    }

    /**
     * Contrat du client en cours à la date, s'il en a un.
     */
    public function contratALaDate(Client $client, CarbonImmutable $date): ?Contrat
    {
        return Contrat::query()->withoutGlobalScopes()->with('formule')->where('client_id', $client->id)
            ->whereDate('date_debut', '<=', $date->toDateString())->whereDate('date_fin', '>=', $date->toDateString())
            ->orderByDesc('date_debut')->first();
    }

    /**
     * Demi-journées incluses restantes pour le mois de la date.
     *
     * @return array{incluses: int, utilisees: int, restantes: int}
     */
    public function forfait(Client $client, CarbonImmutable $date, ?int $ignorer = null): array
    {
        $incluses = $this->contratALaDate($client, $date)?->formule->demi_journees_incluses ?? 0;
        $utilisees = $incluses === 0 ? 0 : (int) ReservationSalle::query()->withoutGlobalScopes()->confirmees()
            ->where('client_id', $client->id)
            ->whereBetween('date', [$date->startOfMonth()->toDateString(), $date->endOfMonth()->toDateString()])
            ->when($ignorer, fn ($q) => $q->whereKeyNot($ignorer))
            ->sum('demi_journees_incluses');

        return ['incluses' => $incluses, 'utilisees' => $utilisees, 'restantes' => max(0, $incluses - $utilisees)];
    }

    /**
     * Tarif d'un créneau pour un client, après déduction des demi-journées incluses.
     *
     * @return array{prix: Money, incluses: int, montant: Money}
     */
    public function tarif(Salle $salle, Client $client, CarbonImmutable $date, Creneau $creneau): array
    {
        $prix = $salle->tarif($creneau);
        $incluses = min($creneau->demiJournees(), $this->forfait($client, $date)['restantes']);
        $montant = match (true) {
            $incluses === 0 => $prix,
            $incluses >= $creneau->demiJournees() => Money::zero(),
            // Journée dont une demi-journée est offerte : on retire le tarif d'une demi-journée.
            default => Money::ofMillimes(max(0, $prix->millimes - $salle->tarif_demi_journee->millimes)),
        };

        return ['prix' => $prix, 'incluses' => $incluses, 'montant' => $montant];
    }

    /**
     * @param  array{objet?: string|null, participants?: int|null, origine?: string}  $details
     *
     * @throws SalleIndisponible
     */
    public function reserver(Salle $salle, Client $client, CarbonImmutable $date, Creneau $creneau, array $details = []): ReservationSalle
    {
        if (! $salle->active) {
            throw new DomainException(__('salles.errors.inactive', ['salle' => $salle->nom]));
        }
        if (CarbonImmutable::parse($date->toDateString().' '.$creneau->debut())->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new DomainException(__('salles.errors.past'));
        }
        if ($date->greaterThan(CarbonImmutable::today()->addDays((int) config('citywork.salles.horizon_jours')))) {
            throw new DomainException(__('salles.errors.horizon', ['jours' => config('citywork.salles.horizon_jours')]));
        }
        if (filled($details['participants'] ?? null) && $details['participants'] > $salle->capacite) {
            throw new DomainException(__('salles.errors.capacity', ['salle' => $salle->nom, 'capacite' => $salle->capacite]));
        }

        return DB::transaction(function () use ($salle, $client, $date, $creneau, $details) {
            Salle::query()->whereKey($salle->id)->lockForUpdate()->firstOrFail();
            if ($conflit = $this->conflit($salle->id, $date, $creneau)) {
                throw new SalleIndisponible($conflit);
            }
            // Le forfait est relu sous verrou du client : deux réservations simultanées ne
            // consomment pas deux fois la même demi-journée incluse.
            Client::query()->withoutGlobalScopes()->whereKey($client->id)->lockForUpdate()->first();
            $tarif = $this->tarif($salle, $client, $date, $creneau);

            return ReservationSalle::query()->create([
                'salle_id' => $salle->id,
                'client_id' => $client->id,
                'date' => $date->toDateString(),
                'creneau' => $creneau,
                'objet' => $details['objet'] ?? null,
                'participants' => $details['participants'] ?? null,
                'prix_ht' => $tarif['prix'],
                'demi_journees_incluses' => $tarif['incluses'],
                'montant_ht' => $tarif['montant'],
                'origine' => $details['origine'] ?? 'accueil',
                'cree_par' => auth()->id(),
            ]);
        });
    }

    public function annuler(ReservationSalle $reservation): void
    {
        if ($reservation->facture_id !== null) {
            throw new DomainException(__('salles.errors.invoiced'));
        }
        $reservation->update(['annulee_le' => CarbonImmutable::now()]);
    }

    /**
     * Facture de la réservation (une seule fois), hors abonnement mensuel.
     */
    public function facturer(ReservationSalle $reservation): Facture
    {
        return DB::transaction(function () use ($reservation) {
            $r = ReservationSalle::query()->withoutGlobalScopes()->with(['salle', 'client'])->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if (! $r->estAFacturer()) {
                throw new DomainException($r->facture_id !== null ? __('salles.errors.invoiced') : __('salles.errors.not_billable'));
            }

            $designation = __('salles.invoice_line', [
                'salle' => $r->salle->nom,
                'date' => Fmt::date($r->date),
                'creneau' => mb_strtolower($r->creneau->label()),
                'horaires' => $r->creneau->horaires(),
            ]).($r->demi_journees_incluses > 0 ? ' '.__('salles.invoice_included', ['count' => $r->demi_journees_incluses]) : '');

            $facture = $this->emettre->handle($r->client, TypeFacture::Salle, [[
                'designation' => $designation,
                'quantite' => 1,
                'prix_unitaire' => $r->montant_ht,
            ]], ['periode_du' => $r->date->toDateString(), 'periode_au' => $r->date->toDateString()]);

            $r->update(['facture_id' => $facture->id]);

            return $facture;
        });
    }

    /**
     * Factures de toutes les réservations à facturer jusqu'à une date (incluse).
     *
     * @return Collection<int, Facture>
     */
    public function facturerTout(CarbonImmutable $jusquau): Collection
    {
        return ReservationSalle::query()->withoutGlobalScopes()->aFacturer()
            ->whereDate('date', '<=', $jusquau->toDateString())->orderBy('date')->get()
            ->map(fn (ReservationSalle $r) => $this->facturer($r));
    }
}
