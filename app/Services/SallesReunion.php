<?php

namespace App\Services;

use App\Actions\Facturation\EmettreFacture;
use App\Enums\Creneau;
use App\Enums\TypeFacture;
use App\Exceptions\PeriodeIndisponible;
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
use Illuminate\Support\Str;

/**
 * Salles de réunion : disponibilités par demi-journée, réservation sans chevauchement
 * (salle verrouillée pendant la vérification), tarif avec les demi-journées incluses dans
 * la formule du client, annulation et facturation de la réservation.
 *
 * Une réservation « du … au … » crée une ligne par jour (même créneau chaque jour, week-end
 * exclu sauf demande), reliées par un groupe : tout ou rien en cas de conflit, une seule
 * facture pour la période, annulation de la période ou d'un jour.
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
        return $this->montant($salle, $creneau, $this->forfait($client, $date)['restantes']);
    }

    /**
     * @return array{prix: Money, incluses: int, montant: Money}
     */
    private function montant(Salle $salle, Creneau $creneau, int $restantes): array
    {
        $prix = $salle->tarif($creneau);
        $incluses = min($creneau->demiJournees(), $restantes);
        $montant = match (true) {
            $incluses === 0 => $prix,
            $incluses >= $creneau->demiJournees() => Money::zero(),
            // Journée dont une demi-journée est offerte : on retire le tarif d'une demi-journée.
            default => Money::ofMillimes(max(0, $prix->millimes - $salle->tarif_demi_journee->millimes)),
        };

        return ['prix' => $prix, 'incluses' => $incluses, 'montant' => $montant];
    }

    /**
     * Jours réservés d'une période (bornes incluses), samedis et dimanches exclus sauf demande.
     *
     * @return list<CarbonImmutable>
     */
    public function joursPeriode(CarbonImmutable $du, CarbonImmutable $au, bool $weekEnd = false): array
    {
        $jours = [];
        for ($j = $du->startOfDay(); $j->lessThanOrEqualTo($au); $j = $j->addDay()) {
            if ($weekEnd || ! $j->isWeekend()) {
                $jours[] = $j;
            }
        }

        return $jours;
    }

    /**
     * Jours déjà pris sur une période : une réservation en conflit par jour.
     *
     * @param  list<CarbonImmutable>  $jours
     * @return list<ReservationSalle>
     */
    public function conflitsPeriode(int $salleId, array $jours, Creneau $creneau): array
    {
        if ($jours === []) {
            return [];
        }
        $parJour = ReservationSalle::query()->withoutGlobalScopes()->confirmees()
            ->with(['salle:id,nom', 'client' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'raison_sociale'])])
            ->where('salle_id', $salleId)
            ->whereIn('date', array_map(fn (CarbonImmutable $j) => $j->toDateString(), $jours))
            ->orderBy('date')->get()
            ->filter(fn (ReservationSalle $r) => $r->creneau->chevauche($creneau))
            ->unique(fn (ReservationSalle $r) => $r->date->toDateString());

        return $parJour->values()->all();
    }

    /**
     * Tarif de chaque jour d'une période : les demi-journées incluses sont consommées dans
     * l'ordre des jours, mois par mois.
     *
     * @param  list<CarbonImmutable>  $jours
     * @return array{jours: list<array{date: CarbonImmutable, prix: Money, incluses: int, montant: Money}>, prix: Money, incluses: int, montant: Money}
     */
    public function tarifPeriode(Salle $salle, Client $client, array $jours, Creneau $creneau): array
    {
        $restantes = [];
        $detail = [];
        $prix = $montant = 0;
        $incluses = 0;
        foreach ($jours as $jour) {
            $mois = $jour->format('Y-m');
            $restantes[$mois] ??= $this->forfait($client, $jour)['restantes'];
            $t = $this->montant($salle, $creneau, $restantes[$mois]);
            $restantes[$mois] -= $t['incluses'];
            $detail[] = ['date' => $jour] + $t;
            $prix += $t['prix']->millimes;
            $montant += $t['montant']->millimes;
            $incluses += $t['incluses'];
        }

        return ['jours' => $detail, 'prix' => Money::ofMillimes($prix), 'incluses' => $incluses, 'montant' => Money::ofMillimes($montant)];
    }

    /**
     * @param  array{objet?: string|null, participants?: int|null, origine?: string}  $details
     *
     * @throws SalleIndisponible
     */
    public function reserver(Salle $salle, Client $client, CarbonImmutable $date, Creneau $creneau, array $details = []): ReservationSalle
    {
        $this->verifier($salle, $date, $date, $creneau, $details);

        return DB::transaction(function () use ($salle, $client, $date, $creneau, $details) {
            Salle::query()->whereKey($salle->id)->lockForUpdate()->firstOrFail();
            if ($conflit = $this->conflit($salle->id, $date, $creneau)) {
                throw new SalleIndisponible($conflit);
            }
            // Le forfait est relu sous verrou du client : deux réservations simultanées ne
            // consomment pas deux fois la même demi-journée incluse.
            Client::query()->withoutGlobalScopes()->whereKey($client->id)->lockForUpdate()->first();

            return $this->creer($salle, $client, $date, $creneau, $this->tarif($salle, $client, $date, $creneau), $details, null);
        });
    }

    /**
     * Réservation du … au … (bornes incluses) : le même créneau chaque jour. Tout ou rien :
     * si un jour est pris, rien n'est réservé et l'exception liste les jours en conflit.
     *
     * @param  array{objet?: string|null, participants?: int|null, origine?: string}  $details
     * @return Collection<int, ReservationSalle>
     *
     * @throws PeriodeIndisponible
     */
    public function reserverPeriode(Salle $salle, Client $client, CarbonImmutable $du, CarbonImmutable $au, Creneau $creneau, bool $weekEnd = false, array $details = []): Collection
    {
        if ($au->lessThan($du)) {
            throw new DomainException(__('salles.errors.period_order'));
        }
        $max = (int) config('citywork.salles.periode_max_jours');
        if ($du->diffInDays($au) + 1 > $max) {
            throw new DomainException(__('salles.errors.period_too_long', ['jours' => $max]));
        }
        $jours = $this->joursPeriode($du, $au, $weekEnd);
        if ($jours === []) {
            throw new DomainException(__('salles.errors.period_empty'));
        }
        $this->verifier($salle, $jours[0], end($jours), $creneau, $details);

        return DB::transaction(function () use ($salle, $client, $jours, $creneau, $details) {
            Salle::query()->whereKey($salle->id)->lockForUpdate()->firstOrFail();
            if ($conflits = $this->conflitsPeriode($salle->id, $jours, $creneau)) {
                throw new PeriodeIndisponible($conflits);
            }
            Client::query()->withoutGlobalScopes()->whereKey($client->id)->lockForUpdate()->first();
            $groupe = count($jours) > 1 ? (string) Str::uuid() : null;

            return collect($this->tarifPeriode($salle, $client, $jours, $creneau)['jours'])
                ->map(fn (array $t) => $this->creer($salle, $client, $t['date'], $creneau, $t, $details, $groupe));
        });
    }

    /**
     * @param  array{objet?: string|null, participants?: int|null, origine?: string}  $details
     */
    private function verifier(Salle $salle, CarbonImmutable $premier, CarbonImmutable $dernier, Creneau $creneau, array $details): void
    {
        if (! $salle->active) {
            throw new DomainException(__('salles.errors.inactive', ['salle' => $salle->nom]));
        }
        if (CarbonImmutable::parse($premier->toDateString().' '.$creneau->debut())->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new DomainException(__('salles.errors.past'));
        }
        if ($dernier->greaterThan(CarbonImmutable::today()->addDays((int) config('citywork.salles.horizon_jours')))) {
            throw new DomainException(__('salles.errors.horizon', ['jours' => config('citywork.salles.horizon_jours')]));
        }
        if (filled($details['participants'] ?? null) && $details['participants'] > $salle->capacite) {
            throw new DomainException(__('salles.errors.capacity', ['salle' => $salle->nom, 'capacite' => $salle->capacite]));
        }
    }

    /**
     * @param  array{prix: Money, incluses: int, montant: Money}  $tarif
     * @param  array{objet?: string|null, participants?: int|null, origine?: string}  $details
     */
    private function creer(Salle $salle, Client $client, CarbonImmutable $date, Creneau $creneau, array $tarif, array $details, ?string $groupe): ReservationSalle
    {
        return ReservationSalle::query()->create([
            'salle_id' => $salle->id,
            'client_id' => $client->id,
            'groupe' => $groupe,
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
    }

    public function annuler(ReservationSalle $reservation): void
    {
        if ($reservation->facture_id !== null) {
            throw new DomainException(__('salles.errors.invoiced'));
        }
        $reservation->update(['annulee_le' => CarbonImmutable::now()]);
    }

    /**
     * Annule les jours encore annulables d'une période (non facturés ; pour le portail, ceux
     * qui commencent au moins N heures plus tard). Retourne le nombre de jours annulés.
     */
    public function annulerPeriode(ReservationSalle $reservation, bool $parLeClient = false): int
    {
        if (! $reservation->estPeriode()) {
            $this->annuler($reservation);

            return 1;
        }

        return DB::transaction(function () use ($reservation, $parLeClient) {
            $jours = ReservationSalle::query()->withoutGlobalScopes()->where('groupe', $reservation->groupe)
                ->confirmees()->whereNull('facture_id')->lockForUpdate()->get()
                ->filter(fn (ReservationSalle $r) => ! $parLeClient || $r->annulableParLeClient());
            if ($jours->isEmpty()) {
                throw new DomainException($parLeClient
                    ? __('salles.errors.too_late', ['heures' => config('citywork.salles.delai_annulation_heures')])
                    : __('salles.errors.invoiced'));
            }
            $jours->each(fn (ReservationSalle $r) => $r->update(['annulee_le' => CarbonImmutable::now()]));

            return $jours->count();
        });
    }

    /**
     * Facture de la réservation (une seule fois), hors abonnement mensuel. Pour une période,
     * une seule facture reprend tous ses jours payants, une ligne par jour.
     */
    public function facturer(ReservationSalle $reservation): Facture
    {
        return DB::transaction(function () use ($reservation) {
            $r = ReservationSalle::query()->withoutGlobalScopes()->with(['salle', 'client'])->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if (! $r->estAFacturer()) {
                throw new DomainException($r->facture_id !== null ? __('salles.errors.invoiced') : __('salles.errors.not_billable'));
            }
            $jours = $r->estPeriode()
                ? ReservationSalle::query()->withoutGlobalScopes()->with('salle')->where('groupe', $r->groupe)
                    ->aFacturer()->orderBy('date')->lockForUpdate()->get()
                : collect([$r]);

            $lignes = $jours->map(fn (ReservationSalle $j) => [
                'designation' => __('salles.invoice_line', [
                    'salle' => $j->salle->nom,
                    'date' => Fmt::date($j->date),
                    'creneau' => mb_strtolower($j->creneau->label()),
                    'horaires' => $j->creneau->horaires(),
                ]).($j->demi_journees_incluses > 0 ? ' '.trans_choice('salles.invoice_included', $j->demi_journees_incluses, ['count' => $j->demi_journees_incluses]) : ''),
                'quantite' => 1,
                'prix_unitaire' => $j->montant_ht,
            ])->values()->all();

            $facture = $this->emettre->handle($r->client, TypeFacture::Salle, $lignes, [
                'periode_du' => $jours->first()->date->toDateString(),
                'periode_au' => $jours->last()->date->toDateString(),
            ]);

            // Une à une : chaque jour garde sa trace dans le journal d'audit.
            $jours->each(fn (ReservationSalle $j) => $j->update(['facture_id' => $facture->id]));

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
            // Une période commencée est facturée en entier, une seule fois.
            ->unique(fn (ReservationSalle $r) => $r->groupe ?? 'id-'.$r->id)
            ->map(fn (ReservationSalle $r) => $this->facturer($r))->values();
    }
}
