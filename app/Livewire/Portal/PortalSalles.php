<?php

namespace App\Livewire\Portal;

use App\Enums\Creneau;
use App\Exceptions\SalleIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\ReservationSalle;
use App\Models\Salle;
use App\Services\SallesReunion;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Portail : le client réserve une salle libre (demi-journée ou journée), voit le tarif
 * après forfait inclus, consulte et annule ses réservations jusqu'à 24 h avant.
 */
#[Title('Salles de réunion')]
class PortalSalles extends Component
{
    use Toasts;

    public string $date = '';

    public ?int $salleChoisie = null;

    public ?string $creneauChoisi = null;

    public string $objet = '';

    public string $participants = '';

    public function mount(): void
    {
        $this->authorize('create', ReservationSalle::class);
        $this->date = CarbonImmutable::today()->addDay()->toDateString();
    }

    public function updatedDate(): void
    {
        $this->reset(['salleChoisie', 'creneauChoisi']);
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
        try {
            $r = $service->reserver($salle, $this->client(), $this->jour(), Creneau::from((string) $this->creneauChoisi), [
                'objet' => filled($this->objet) ? trim($this->objet) : null,
                'participants' => filled($this->participants) ? (int) $this->participants : null,
                'origine' => 'portail',
            ]);
        } catch (SalleIndisponible) {
            // Ne nomme pas l'autre client : message générique sur le portail.
            $this->addError('creneauChoisi', __('salles.portal.none_available'));

            return;
        } catch (DomainException $e) {
            $this->addError('creneauChoisi', $e->getMessage());

            return;
        }

        $this->reset(['salleChoisie', 'creneauChoisi', 'objet', 'participants']);
        $this->toast('success', __('salles.portal.booked'), __('salles.booked_text', [
            'salle' => $salle->nom, 'date' => Fmt::date($r->date), 'creneau' => mb_strtolower($r->creneau->label()),
            'montant' => $r->montant_ht->isZero() ? __('salles.included') : $r->montant_ht->format().' HT',
        ]));
    }

    public function annuler(int $id, SallesReunion $service): void
    {
        $r = ReservationSalle::query()->findOrFail($id); // scope du portail : les siennes seulement
        if (! auth()->user()?->can('annuler', $r)) {
            $this->toast('error', __('salles.errors.title'), __('salles.errors.too_late', ['heures' => config('citywork.salles.delai_annulation_heures')]));

            return;
        }
        $service->annuler($r);
        $this->toast('success', __('salles.cancelled'));
    }

    public function render(SallesReunion $service): View
    {
        $client = $this->client();
        $jour = $this->jour();
        $salles = Salle::query()->actives()->get();
        $offres = $salles->map(fn (Salle $s) => [
            'salle' => $s,
            'creneaux' => collect($service->creneauxLibres($s, $jour))->map(fn (Creneau $c) => ['creneau' => $c] + $service->tarif($s, $client, $jour, $c))->all(),
        ]);

        return view('livewire.portal.portal-salles', [
            'jour' => $jour,
            'offres' => $offres,
            'forfait' => $service->forfait($client, $jour),
            'choix' => $this->salleChoisie && $this->creneauChoisi ? $offres->firstWhere('salle.id', $this->salleChoisie) : null,
            'mesReservations' => ReservationSalle::query()->with(['salle:id,nom', 'facture:id,numero'])->confirmees()
                ->whereDate('date', '>=', CarbonImmutable::today()->toDateString())->orderBy('date')->get(),
            'min' => CarbonImmutable::today()->toDateString(),
            'max' => CarbonImmutable::today()->addDays((int) config('citywork.salles.horizon_jours'))->toDateString(),
        ])->layout('components.layouts.portal');
    }
}
