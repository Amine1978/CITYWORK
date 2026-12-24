<?php

namespace App\Livewire\Portal;

use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Courrier;
use App\Services\Numerisation;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Portail client : courrier reçu, scans à consulter, demande de numérisation, préférences d'avis.
 */
#[Title('Mon courrier')]
class PortalCourrier extends Component
{
    use Toasts, WithPagination;

    public function demanderScan(int $id, Numerisation $numerisation): void
    {
        // Portée du portail : seul un courrier du client est trouvé.
        $courrier = Courrier::query()->findOrFail($id);
        $this->authorize('demanderScan', $courrier);
        try {
            $numerisation->demander($courrier, true);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        activity('courrier')->performedOn($courrier)->causedBy(auth()->user())->log('Numérisation demandée par le client');
        $this->toast('success', __('courrier.scan.requested'), __('courrier.scan.requested_text'));
    }

    public function render(Numerisation $numerisation): View
    {
        $client = Client::query()->findOrFail((int) auth()->user()?->client_id);

        /** @var LengthAwarePaginator<int, Courrier> $courriers */
        $courriers = Courrier::query()->with('fichiers:id,courrier_id,nom_original,position')
            ->orderByDesc('recu_le')->orderByDesc('id')->paginate(15);

        return view('livewire.portal.portal-courrier', [
            'client' => $client,
            'courriers' => $courriers,
            'incluse' => $numerisation->incluse($client),
            'prix' => $numerisation->prix($client),
        ])->layout('components.layouts.portal');
    }
}
