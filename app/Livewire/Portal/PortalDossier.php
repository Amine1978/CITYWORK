<?php

namespace App\Livewire\Portal;

use App\Models\Centre;
use App\Models\Client;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Portail client : son dossier de domiciliation (dépôt des pièces, état de la vérification).
 */
#[Title('Mon dossier')]
class PortalDossier extends Component
{
    public function render(): View
    {
        return view('livewire.portal.portal-dossier', [
            'client' => Client::query()->findOrFail((int) auth()->user()?->client_id),
            'centre' => Centre::current(),
        ])->layout('components.layouts.portal');
    }
}
