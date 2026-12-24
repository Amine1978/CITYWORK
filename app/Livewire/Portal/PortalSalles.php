<?php

namespace App\Livewire\Portal;

use App\Enums\Creneau;
use App\Exceptions\PeriodeIndisponible;
use App\Exceptions\SalleIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\ReservationSalle;
use App\Models\Salle;
use App\Services\Annulation\DevisAnnulation;
use App\Services\Annulations;
use App\Services\SallesReunion;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Portail : le client réserve une salle libre (demi-journée ou journée), pour un jour ou
 * du … au …, voit le tarif après forfait inclus, consulte et annule ses réservations
 * jusqu'à 24 h avant.
 */
#[Title('Salles de réunion')]
class PortalSalles extends Component
{
    use Toasts;

    public string $date = '';

    /** Réservation du … au … (sinon un seul jour). */
    public bool $periode = false;

    public string $dateFin = '';

    public string $creneauPeriode = 'journee';

    public bool $weekEnd = false;

    public ?int $salleChoisie = null;

    public ?string $creneauChoisi = null;

    public string $objet = '';

    public string $participants = '';

    public function mount(): void
    {
        $this->authorize('create', ReservationSalle::class);
        $this->date = CarbonImmutable::today()->addDay()->toDateString();
        $this->dateFin = $this->date;
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['date', 'dateFin', 'periode', 'creneauPeriode', 'weekEnd'], true)) {
            $this->reset(['salleChoisie', 'creneauChoisi']);
            $this->resetValidation();
        }
        if ($propriete === 'date' && $this->dateFin < $this->date) {
            $this->dateFin = $this->date;
        }
    }

    /**
     * Fin de la période, bornée comme le début et au plus N jours après lui.
     */
    private function fin(): CarbonImmutable
    {
        $du = $this->jour();
        $max = CarbonImmutable::today()->addDays((int) config('citywork.salles.horizon_jours'));
        $au = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->dateFin) && strtotime($this->dateFin) !== false ? CarbonImmutable::parse($this->dateFin) : $du;
        $au = $au->lessThan($du) ? $du : ($au->greaterThan($max) ? $max : $au);
        $limite = $du->addDays((int) config('citywork.salles.periode_max_jours') - 1);

        return $au->greaterThan($limite) ? $limite : $au;
    }

    private function client(): Client
    {
        return Client::query()->findOrFail((int) auth()->user()?->client_id);
    }

    private function jour(): CarbonImmutable
    {
        $max = CarbonImmutable::today()->addDays((int) config('citywork.salles.horizon_jours'));
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) && strtotime($this->date) !== false ? CarbonImmutable::parse($this->date) : CarbonImmutable::today();

        return $d->lessThan(CarbonImmutable::today()) ? CarbonImmutable::today() : ($d->greaterThan($max) ? $max : $d);
    }

    public function choisirPeriode(int $salleId): void
    {
        $this->choisir($salleId, $this->creneauPeriode);
    }

    public function choisir(int $salleId, string $creneau): void
    {
        $this->salleChoisie = $salleId;
        $this->creneauChoisi = Creneau::tryFrom($creneau)?->value;
        $this->resetValidation();
    }

    public function reserver(SallesReunion $service): void
    {
        $this->authorize('create', ReservationSalle::class);
        $this->validate([
            'creneauChoisi' => ['required', Rule::enum(Creneau::class)],
            'salleChoisie' => ['required', Rule::exists('salles', 'id')->where('active', true)],
            'objet' => ['nullable', 'string', 'max:160'],
            'participants' => ['nullable', 'integer', 'min:1', 'max:500'],
        ], [], ['objet' => __('salles.fields.objet'), 'participants' => __('salles.fields.participants'), 'creneauChoisi' => __('salles.fields.creneau'), 'salleChoisie' => __('salles.fields.salle')]);

        $salle = Salle::query()->findOrFail((int) $this->salleChoisie);
        $details = [
            'objet' => filled($this->objet) ? trim($this->objet) : null,
            'participants' => filled($this->participants) ? (int) $this->participants : null,
            'origine' => 'portail',
        ];
        try {
            $resa = $this->periode
                ? $service->reserverPeriode($salle, $this->client(), $this->jour(), $this->fin(), Creneau::from((string) $this->creneauChoisi), $this->weekEnd, $details)
                : collect([$service->reserver($salle, $this->client(), $this->jour(), Creneau::from((string) $this->creneauChoisi), $details)]);
        } catch (PeriodeIndisponible $e) {
            // Ne nomme pas les autres clients : seulement les dates prises.
            $this->addError('creneauChoisi', $e->datesSeules());

            return;
        } catch (SalleIndisponible) {
            $this->addError('creneauChoisi', __('salles.portal.none_available'));

            return;
        } catch (DomainException $e) {
            $this->addError('creneauChoisi', $e->getMessage());

            return;
        }

        $this->reset(['salleChoisie', 'creneauChoisi', 'objet', 'participants']);
        $premier = $resa->first();
        $total = Money::ofMillimes((int) $resa->sum(fn (ReservationSalle $r) => $r->montant_ht->millimes));
        $montant = $total->isZero() ? __('salles.included') : $total->format().' HT';
        $this->toast('success', __('salles.portal.booked'), $resa->count() > 1
            ? __('salles.booked_period_text', [
                'salle' => $salle->nom, 'du' => Fmt::date($premier->date), 'au' => Fmt::date($resa->last()->date),
                'creneau' => mb_strtolower($premier->creneau->label()), 'jours' => trans_choice('salles.days', $resa->count(), ['count' => $resa->count()]), 'montant' => $montant,
            ])
            : __('salles.booked_text', ['salle' => $salle->nom, 'date' => Fmt::date($premier->date), 'creneau' => mb_strtolower($premier->creneau->label()), 'montant' => $montant]));
    }

    /** Annulation demandée : fenêtre avec les frais qui s'appliqueraient. */
    public ?int $annulerId = null;

    public bool $showAnnuler = false;

    public function demanderAnnulation(int $id): void
    {
        ReservationSalle::query()->findOrFail($id); // scope du portail : les siennes seulement
        $this->annulerId = $id;
        $this->showAnnuler = true;
    }

    /**
     * Jours encore annulables par le client (pas commencés) de la réservation ou de sa période.
     *
     * @return Collection<int, ReservationSalle>
     */
    private function joursAnnulables(ReservationSalle $r): Collection
    {
        $jours = $r->estPeriode() ? $r->jours : collect([$r]);

        return $jours->filter(fn (ReservationSalle $j) => auth()->user()?->can('annuler', $j))->values()->toBase();
    }

    public function devisAnnulation(): ?DevisAnnulation
    {
        $r = $this->annulerId ? ReservationSalle::query()->with(['jours', 'salle'])->find($this->annulerId) : null;
        if (! $r) {
            return null;
        }
        $jours = $this->joursAnnulables($r);

        return $jours->isEmpty() ? null : app(Annulations::class)->devisSalle($jours, parLeClient: true);
    }

    public function annuler(int $id, Annulations $annulations): void
    {
        $r = ReservationSalle::query()->with('jours')->findOrFail($id); // scope du portail : les siennes seulement
        $jours = $this->joursAnnulables($r);
        if ($jours->isEmpty()) {
            $this->toast('error', __('salles.errors.title'), __('annulations.errors.started'));

            return;
        }
        try {
            $annulation = $annulations->annulerSalle($jours, parLeClient: true);
        } catch (DomainException $e) {
            $this->toast('error', __('salles.errors.title'), $e->getMessage());

            return;
        }
        $this->showAnnuler = false;
        $this->annulerId = null;
        $this->toast('success', __('salles.cancelled'), $annulation->frais->isZero()
            ? __('annulations.portal_free')
            : __('annulations.portal_fees', ['montant' => $annulation->frais->format()]));
    }

    public function render(SallesReunion $service): View
    {
        $client = $this->client();
        $jour = $this->jour();
        $salles = Salle::query()->actives()->get();
        if ($this->periode) {
            $creneau = Creneau::tryFrom($this->creneauPeriode) ?? Creneau::Journee;
            $jours = $service->joursPeriode($jour, $this->fin(), $this->weekEnd);
            // Une offre par salle : libre sur toute la période ou non, et son tarif total.
            $offres = $salles->map(fn (Salle $s) => [
                'salle' => $s,
                'libre' => $jours !== [] && $service->conflitsPeriode($s->id, $jours, $creneau) === [],
                'creneaux' => $jours === [] ? [] : [['creneau' => $creneau] + $service->tarifPeriode($s, $client, $jours, $creneau)],
            ]);
        } else {
            $jours = [$jour];
            $offres = $salles->map(fn (Salle $s) => [
                'salle' => $s,
                'libre' => true,
                'creneaux' => collect($service->creneauxLibres($s, $jour))->map(fn (Creneau $c) => ['creneau' => $c] + $service->tarif($s, $client, $jour, $c))->all(),
            ]);
        }

        return view('livewire.portal.portal-salles', [
            'jour' => $jour,
            'fin' => $this->fin(),
            'nbJours' => count($jours),
            'offres' => $offres,
            'forfait' => $service->forfait($client, $jour),
            'choix' => $this->salleChoisie && $this->creneauChoisi ? $offres->firstWhere('salle.id', $this->salleChoisie) : null,
            // Une entrée par réservation : un jour, ou une période (jours à venir regroupés).
            'mesReservations' => ReservationSalle::query()->with(['salle:id,nom', 'facture:id,numero'])->confirmees()
                ->whereDate('date', '>=', CarbonImmutable::today()->toDateString())->orderBy('date')->get()
                ->groupBy(fn (ReservationSalle $r) => $r->groupe ?? 'id-'.$r->id)->values(),
            'min' => CarbonImmutable::today()->toDateString(),
            'max' => CarbonImmutable::today()->addDays((int) config('citywork.salles.horizon_jours'))->toDateString(),
        ])->layout('components.layouts.portal');
    }
}
