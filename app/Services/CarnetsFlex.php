<?php

namespace App\Services;

use App\Actions\Facturation\EmettreFacture;
use App\Enums\TypeFacture;
use App\Mail\CarnetExpirationMail;
use App\Models\Carnet;
use App\Models\CarnetPassage;
use App\Models\CarnetType;
use App\Models\Client;
use App\Models\Facture;
use App\Models\ReservationSalle;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Carnets flex : vente (facture à l'achat, activation au paiement), passages décomptés
 * (journée pointée à l'accueil ou réservée sur le portail, demi-journées de salle de
 * réunion), prolongation, annulation avec la pièce et rappel avant l'expiration.
 *
 * Le carnet qui expire le premier est consommé en premier. Les soldes sont relus sous le
 * verrou du client : deux passages simultanés ne consomment pas deux fois la même journée.
 */
class CarnetsFlex
{
    public function __construct(private readonly EmettreFacture $emettre) {}

    // --- Vente et cycle de vie ---------------------------------------------------------

    /**
     * Vend un carnet : facture (ou mémoire) émise tout de suite ; actif au paiement, ou dès la
     * vente si $activer. Un carnet offert n'a pas de pièce et s'active aussitôt.
     */
    public function vendre(Client $client, CarnetType $type, bool $activer = false, bool $offert = false, ?CarbonImmutable $le = null): Carnet
    {
        $le ??= CarbonImmutable::today();
        if (! $type->actif) {
            throw new DomainException(__('flex.errors.type_inactive'));
        }
        $client = Client::query()->findOrFail($client->id); // fiche complète, figée sur la pièce

        return DB::transaction(function () use ($client, $type, $activer, $offert, $le) {
            $carnet = Carnet::query()->create([
                'client_id' => $client->id,
                'carnet_type_id' => $type->id,
                'nom' => $type->nom,
                'journees' => $type->journees,
                'demi_journees_salle' => $type->demi_journees_salle,
                'prix_ht' => $type->prix,
                'validite_mois' => $type->validite_mois,
                'offert' => $offert,
                'vendu_par' => auth()->id(),
            ]);

            if (! $offert) {
                $facture = $this->emettre->handle($client, TypeFacture::Carnet, [[
                    'designation' => $this->designation($carnet),
                    'quantite' => 1,
                    'unite' => null,
                    'prix_unitaire' => $carnet->prix_ht,
                ]]);
                $carnet->update(['facture_id' => $facture->id]);
            }

            if ($offert || $activer) {
                $this->activer($carnet, $le);
            }

            return $carnet;
        });
    }

    public function designation(Carnet $carnet): string
    {
        $texte = __('flex.invoice_line', [
            'nom' => $carnet->nom,
            'journees' => trans_choice('flex.days', $carnet->journees, ['count' => $carnet->journees]),
            'mois' => $carnet->validite_mois,
        ]);

        return $carnet->demi_journees_salle > 0
            ? $texte.' '.trans_choice('flex.invoice_line_salle', $carnet->demi_journees_salle, ['count' => $carnet->demi_journees_salle])
            : $texte;
    }

    /**
     * Active le carnet à une date : valable validite_mois mois, jusqu'à la veille du même jour.
     */
    public function activer(Carnet $carnet, ?CarbonImmutable $le = null): void
    {
        if ($carnet->active_le !== null || $carnet->annule_le !== null) {
            return;
        }
        $le ??= CarbonImmutable::today();
        $carnet->update([
            'active_le' => $le->toDateString(),
            'expire_le' => $le->addMonthsNoOverflow($carnet->validite_mois)->subDay()->toDateString(),
        ]);
    }

    /**
     * Pièce payée (règlement, paiement en ligne, rapprochement) : ses carnets s'activent.
     */
    public static function activerPourFacture(Facture $facture): void
    {
        $service = app(self::class);
        Carnet::query()->withoutGlobalScopes()->where('facture_id', $facture->id)
            ->whereNull('active_le')->whereNull('annule_le')->get()
            ->each(fn (Carnet $c) => $service->activer($c));
    }

    /**
     * Pièce annulée (avoir ou annulation du mémoire) : ses carnets sont annulés et les
     * journées réservées à venir libérées.
     */
    public static function annulerPourFacture(Facture $facture): void
    {
        $maintenant = CarbonImmutable::now();
        Carnet::query()->withoutGlobalScopes()->where('facture_id', $facture->id)->whereNull('annule_le')->get()
            ->each(function (Carnet $c) use ($maintenant) {
                $c->update(['annule_le' => $maintenant]);
                CarnetPassage::query()->withoutGlobalScopes()->where('carnet_id', $c->id)->where('type', CarnetPassage::JOURNEE)
                    ->whereNull('annule_le')->whereNull('arrive_a')->whereDate('date', '>=', $maintenant->toDateString())
                    ->update(['annule_le' => $maintenant]);
            });
    }

    /**
     * Prolonge un carnet actif jusqu'à une nouvelle date (geste commercial).
     */
    public function prolonger(Carnet $carnet, CarbonImmutable $jusquAu): void
    {
        if ($carnet->annule_le !== null || $carnet->active_le === null || $carnet->expire_le === null) {
            throw new DomainException(__('flex.errors.not_active'));
        }
        if ($jusquAu->lessThanOrEqualTo($carnet->expire_le)) {
            throw new DomainException(__('flex.errors.extend_after', ['date' => $carnet->expire_le->format('d/m/Y')]));
        }
        $carnet->update(['expire_le' => $jusquAu->toDateString(), 'rappel_envoye_le' => null]);
    }

    // --- Soldes --------------------------------------------------------------------------

    /**
     * Carnets valables du client à une date, avec leurs soldes, le premier à expirer d'abord.
     *
     * @return Collection<int, Carnet>
     */
    public function valables(Client $client, CarbonImmutable $date): Collection
    {
        return Carnet::query()->withoutGlobalScopes()->avecSoldes()->valablesLe($date)
            ->where('client_id', $client->id)->orderBy('expire_le')->orderBy('id')->get();
    }

    /**
     * @return array{journees: int, salle: int}
     */
    public function solde(Client $client, CarbonImmutable $date): array
    {
        $carnets = $this->valables($client, $date);

        return [
            'journees' => (int) $carnets->sum(fn (Carnet $c) => $c->journeesRestantes()),
            'salle' => (int) $carnets->sum(fn (Carnet $c) => $c->salleRestantes()),
        ];
    }

    /** Demi-journées de salle restantes sur les carnets valables à la date. */
    public function creditSalle(Client $client, CarbonImmutable $date): int
    {
        return $this->solde($client, $date)['salle'];
    }

    /** Journées flex encore disponibles à une date (null : sans limite). */
    public function placesLibres(CarbonImmutable $date): ?int
    {
        $places = (int) config('citywork.flex.places');
        if ($places <= 0) {
            return null;
        }
        $prises = CarnetPassage::query()->withoutGlobalScopes()->confirmes()->where('type', CarnetPassage::JOURNEE)
            ->whereDate('date', $date->toDateString())->count();

        return max(0, $places - $prises);
    }

    // --- Journées de coworking -------------------------------------------------------------

    /**
     * Réserve (portail ou accueil) ou pointe (arrivée à l'accueil) une journée flex.
     */
    public function reserverJournee(Client $client, CarbonImmutable $date, string $origine = 'accueil', bool $arrive = false): CarnetPassage
    {
        $today = CarbonImmutable::today();
        if ($date->lessThan($today)) {
            throw new DomainException(__('flex.errors.past'));
        }

        return DB::transaction(function () use ($client, $date, $origine, $arrive) {
            Client::query()->withoutGlobalScopes()->whereKey($client->id)->lockForUpdate()->first();

            $existant = CarnetPassage::query()->withoutGlobalScopes()->confirmes()->where('client_id', $client->id)
                ->where('type', CarnetPassage::JOURNEE)->whereDate('date', $date->toDateString())->first();
            if ($existant) {
                if ($arrive && $existant->arrive_a === null) {
                    $existant->update(['arrive_a' => CarbonImmutable::now()]);

                    return $existant;
                }
                throw new DomainException($existant->arrive_a !== null ? __('flex.errors.already_arrived') : __('flex.errors.already_booked', ['date' => $date->format('d/m/Y')]));
            }

            $libres = $this->placesLibres($date);
            if ($libres !== null && $libres === 0) {
                throw new DomainException(__('flex.errors.full', ['date' => $date->format('d/m/Y')]));
            }

            $carnet = $this->valables($client, $date)->first(fn (Carnet $c) => $c->journeesRestantes() > 0);
            if (! $carnet) {
                throw new DomainException(__('flex.errors.no_credit', ['date' => $date->format('d/m/Y')]));
            }

            return CarnetPassage::query()->create([
                'carnet_id' => $carnet->id,
                'client_id' => $client->id,
                'type' => CarnetPassage::JOURNEE,
                'date' => $date->toDateString(),
                'quantite' => 1,
                'origine' => $origine,
                'arrive_a' => $arrive ? CarbonImmutable::now() : null,
                'saisi_par' => auth()->id(),
            ]);
        });
    }

    /** Arrivée du client à l'accueil aujourd'hui : sa réservation pointée ou une journée décomptée. */
    public function pointer(Client $client): CarnetPassage
    {
        return $this->reserverJournee($client, CarbonImmutable::today(), 'accueil', true);
    }

    /**
     * Annule un passage : la journée revient au carnet. Le client n'annule que ses journées
     * à venir non pointées ; une demi-journée de salle s'annule avec la réservation.
     */
    public function annulerPassage(CarnetPassage $passage, bool $parLeClient = false): void
    {
        if ($passage->estAnnule()) {
            return;
        }
        if ($passage->type === CarnetPassage::SALLE) {
            throw new DomainException(__('flex.errors.salle_passage'));
        }
        if ($parLeClient && ! $passage->annulableParLeClient()) {
            throw new DomainException(__('flex.errors.not_cancellable'));
        }
        $passage->update(['annule_le' => CarbonImmutable::now()]);
    }

    // --- Salles de réunion -------------------------------------------------------------------

    /**
     * Décompte des carnets les demi-journées de salle prises par la réservation.
     */
    public function consommerSalle(ReservationSalle $reservation): void
    {
        $reste = $reservation->demi_journees_carnet;
        $client = Client::query()->withoutGlobalScopes()->findOrFail($reservation->client_id);
        foreach ($this->valables($client, $reservation->date) as $carnet) {
            if ($reste === 0) {
                break;
            }
            $pris = min($reste, $carnet->salleRestantes());
            if ($pris === 0) {
                continue;
            }
            CarnetPassage::query()->create([
                'carnet_id' => $carnet->id,
                'client_id' => $client->id,
                'type' => CarnetPassage::SALLE,
                'date' => $reservation->date->toDateString(),
                'quantite' => $pris,
                'reservation_salle_id' => $reservation->id,
                'origine' => $reservation->origine === 'portail' ? 'portail' : 'accueil',
                'saisi_par' => auth()->id(),
            ]);
            $reste -= $pris;
        }
        if ($reste > 0) {
            throw new DomainException(__('flex.errors.no_salle_credit'));
        }
    }

    /** Réservation de salle annulée : les demi-journées reviennent au carnet. */
    public static function libererReservation(ReservationSalle $reservation): void
    {
        CarnetPassage::query()->withoutGlobalScopes()->where('reservation_salle_id', $reservation->id)
            ->whereNull('annule_le')->get()
            ->each(fn (CarnetPassage $p) => $p->update(['annule_le' => CarbonImmutable::now()]));
    }

    // --- Rappels ---------------------------------------------------------------------------------

    /**
     * Rappel unique aux clients dont un carnet entamé ou non expire dans N jours et garde un solde.
     *
     * @return array{rappels: int, ignores: int}
     */
    public function rappels(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $limite = $today->addDays((int) config('citywork.flex.rappel_jours'));
        $r = ['rappels' => 0, 'ignores' => 0];

        Carnet::query()->withoutGlobalScopes()->avecSoldes()->with(['client' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereNull('annule_le')->whereNull('rappel_envoye_le')->whereNotNull('active_le')
            ->whereBetween('expire_le', [$today->toDateString(), $limite->toDateString()])
            ->get()->each(function (Carnet $carnet) use (&$r) {
                if (blank($carnet->client->email) || ($carnet->journeesRestantes() === 0 && $carnet->salleRestantes() === 0)) {
                    $r['ignores']++;

                    return;
                }
                Mail::to((string) $carnet->client->email)->send(new CarnetExpirationMail($carnet));
                $carnet->forceFill(['rappel_envoye_le' => CarbonImmutable::today()])->saveQuietly();
                $r['rappels']++;
            });

        return $r;
    }
}
