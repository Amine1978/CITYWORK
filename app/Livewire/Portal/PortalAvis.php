<?php

namespace App\Livewire\Portal;

use App\Models\AvisEcheance;
use App\Services\AvisEcheances;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Portail client : ses avis d'échéance (hors annulés) et leur PDF.
 *
 * @property-read LengthAwarePaginator<int, AvisEcheance> $avis
 */
#[Title('Mes avis d’échéance')]
class PortalAvis extends Component
{
    use WithPagination;

    /**
     * @return LengthAwarePaginator<int, AvisEcheance>
     */
    #[Computed]
    public function avis(): LengthAwarePaginator
    {
        return AvisEcheance::query()->enCours()->orderByDesc('mois')->orderByDesc('id')->paginate(15);
    }

    public function render(AvisEcheances $service): View
    {
        return view('livewire.portal.portal-avis', ['pieces' => $service->pieces($this->avis->items())])
            ->layout('components.layouts.portal');
    }
}
