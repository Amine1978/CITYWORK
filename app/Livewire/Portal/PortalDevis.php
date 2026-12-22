<?php

namespace App\Livewire\Portal;

use App\Models\Devis;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Portail client : ses devis et leur PDF.
 */
#[Title('Mes devis')]
class PortalDevis extends Component
{
    use WithPagination;

    /**
     * @return LengthAwarePaginator<int, Devis>
     */
    #[Computed]
    public function devis(): LengthAwarePaginator
    {
        return Devis::query()->with('facture:id,devis_id,numero')->latest('date')->latest('id')->paginate(15);
    }

    public function render(): View
    {
        return view('livewire.portal.portal-devis')->layout('components.layouts.portal');
    }
}
