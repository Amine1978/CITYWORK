<?php

namespace App\Livewire\Portal;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Portail client — contenu complet en phase 6.
 */
#[Title('Mon espace')]
class PortalHome extends Component
{
    public function render(): View
    {
        return view('livewire.portal.portal-home')->layout('components.layouts.portal');
    }
}
