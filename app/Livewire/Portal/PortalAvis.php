<?php

namespace App\Livewire\Portal;

use App\Models\AvisEcheance;
use App\Services\AvisEcheances;
use App\Services\PaiementsEnLigne;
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
        $enLigne = app(PaiementsEnLigne::class);

        return view('livewire.portal.portal-avis', [
            'pieces' => $service->pieces($this->avis->items()),
            // Avis dont la pièce du mois n'existe pas encore : payable en ligne (la pièce est créée au paiement).
            'payables' => $enLigne->actif()
                ? collect($this->avis->items())->filter(fn (AvisEcheance $a) => $enLigne->montantDu($a) !== null)->mapWithKeys(fn (AvisEcheance $a) => [$a->id => $enLigne->montantDu($a)])->all()
                : [],
        ])
            ->layout('components.layouts.portal');
    }
}
