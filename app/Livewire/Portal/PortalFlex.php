<?php

namespace App\Livewire\Portal;

use App\Livewire\Concerns\Toasts;
use App\Models\Carnet;
use App\Models\CarnetPassage;
use App\Models\Client;
use App\Services\CarnetsFlex;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Portail client : ses carnets flex et leurs soldes, réservation d'une journée de coworking,
 * annulation d'une journée à venir, historique des passages.
 */
#[Title('Coworking flex')]
class PortalFlex extends Component
{
    use Toasts;

    public string $date = '';

    public function mount(): void
    {
        $this->date = CarbonImmutable::today()->toDateString();
    }

    private function client(): Client
    {
        return Client::query()->findOrFail((int) auth()->user()?->client_id);
    }

    public function reserver(CarnetsFlex $flex): void
    {
        $this->validate(['date' => ['required', 'date', 'after_or_equal:today']], attributes: ['date' => __('flex.portal.date')]);
        $date = CarbonImmutable::parse($this->date)->startOfDay();
        try {
            $flex->reserverJournee($this->client(), $date, 'portail');
        } catch (DomainException $e) {
            $this->addError('date', $e->getMessage());

            return;
        }
        $this->toast('success', __('flex.portal.booked', ['date' => $date->format('d/m/Y')]), __('flex.portal.booked_text'));
    }

    public function annuler(int $id, CarnetsFlex $flex): void
    {
        // Portée du portail : seul un passage du client est trouvé.
        $passage = CarnetPassage::query()->findOrFail($id);
        try {
            $flex->annulerPassage($passage, true);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->toast('success', __('flex.portal.cancelled'));
    }

    public function render(CarnetsFlex $flex): View
    {
        $client = $this->client();
        $today = CarbonImmutable::today();
        $carnets = Carnet::query()->avecSoldes()->whereNull('annule_le')
            ->where(fn ($q) => $q->whereNull('expire_le')->orWhereDate('expire_le', '>=', $today->subMonths(3)->toDateString()))
            ->with('facture:id,numero')->orderByDesc('id')->get();

        return view('livewire.portal.portal-flex', [
            'carnets' => $carnets,
            'solde' => $flex->solde($client, $today),
            'aVenir' => CarnetPassage::query()->confirmes()->where('type', CarnetPassage::JOURNEE)
                ->whereDate('date', '>=', $today->toDateString())->orderBy('date')->get(),
            'historique' => CarnetPassage::query()->with('reservation.salle:id,nom')
                ->whereDate('date', '<', $today->toDateString())->orderByDesc('date')->orderByDesc('id')->limit(20)->get(),
            'max' => $carnets->filter(fn (Carnet $c) => $c->statut() === Carnet::ACTIF)->max(fn (Carnet $c) => $c->expire_le?->toDateString()),
        ])->layout('components.layouts.portal');
    }
}
