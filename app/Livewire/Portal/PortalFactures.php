<?php

namespace App\Livewire\Portal;

use App\Models\Facture;
use App\Services\PaiementsEnLigne;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Portail client : toutes ses factures, avec leurs règlements et le PDF.
 *
 * @property-read LengthAwarePaginator<int, Facture> $factures
 */
#[Title('Mes factures')]
class PortalFactures extends Component
{
    use WithPagination;

    /** ouvertes ou toutes */
    #[Url(except: 'toutes')]
    public string $filtre = 'toutes';

    public ?int $ouverte = null;

    public function updatingFiltre(): void
    {
        $this->resetPage();
    }

    public function basculer(int $id): void
    {
        $this->ouverte = $this->ouverte === $id ? null : $id;
    }

    /**
     * @return LengthAwarePaginator<int, Facture>
     */
    #[Computed]
    public function factures(): LengthAwarePaginator
    {
        return Facture::query()
            ->with(['reglements' => fn ($q) => $q->orderBy('date'), 'avoir:id,facture_id,numero'])
            ->when($this->filtre === 'ouvertes', fn ($q) => $q->ouvertes())
            ->latest('date')->latest('id')
            ->paginate(15);
    }

    public function render(): View
    {
        $enLigne = app(PaiementsEnLigne::class);

        return view('livewire.portal.portal-factures', [
            'payables' => $enLigne->actif()
                ? collect($this->factures->items())->filter(fn (Facture $f) => $enLigne->montantDu($f) !== null)->pluck('id')->all()
                : [],
        ])->layout('components.layouts.portal');
    }
}
