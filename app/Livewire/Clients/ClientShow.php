<?php

namespace App\Livewire\Clients;

use App\Actions\Clients\SupprimerClient;
use App\Actions\Contrats\ModifierContrat;
use App\Enums\StatutCourrier;
use App\Exceptions\BureauIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithRenouvellement;
use App\Livewire\Forms\ClientForm;
use App\Livewire\Forms\ContratForm;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Courrier;
use App\Models\Formule;
use App\Models\Occupation;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * @property-read Collection<int, Contrat> $contrats
 * @property-read Contrat|null $renewing
 */
class ClientShow extends Component
{
    use Toasts, WithRenouvellement;

    public Client $client;

    public ClientForm $form;

    public ContratForm $contrat;

    public bool $showEditDrawer = false;

    public bool $showContratDrawer = false;

    public bool $showDeleteModal = false;

    /** Le prix négocié vient d'être effacé par un changement de formule. */
    public bool $prixEfface = false;

    public function mount(Client $client): void
    {
        $this->authorize('view', $client);
        $this->client = $client;
    }

    /**
     * @return Collection<int, Contrat>
     */
    #[Computed]
    public function contrats(): Collection
    {
        return $this->client->contrats()->with(['formule', 'bureau:id,intitule'])
            ->orderByDesc('date_debut')->orderByDesc('id')->get();
    }

    #[Computed]
    public function courant(): ?Contrat
    {
        return $this->contrats->first();
    }

    /**
     * @return Collection<int, Courrier>
     */
    #[Computed]
    public function courriers(): Collection
    {
        return $this->client->courriers()->orderByRaw("statut = 'recu' desc")->orderByDesc('recu_le')->orderByDesc('id')->limit(8)->get();
    }

    #[Computed]
    public function courriersARemettre(): int
    {
        return $this->client->courriers()->where('statut', StatutCourrier::Recu->value)->count();
    }

    /**
     * @return Collection<int, Occupation>
     */
    #[Computed]
    public function occupations(): Collection
    {
        return $this->client->occupations()->with('bureau:id,intitule')->orderByDesc('du')->limit(10)->get();
    }

    /**
     * @return Collection<int, Formule>
     */
    #[Computed]
    public function formules(): Collection
    {
        return Formule::query()->orderBy('nom')->get();
    }

    /**
     * @return Collection<int, Bureau>
     */
    #[Computed]
    public function bureauxLibres(): Collection
    {
        return $this->contrat->bureauxLibres();
    }

    // --- Fiche client -------------------------------------------------------

    public function editClient(): void
    {
        $this->authorize('update', $this->client);
        $this->form->edit($this->client);
        $this->showEditDrawer = true;
    }

    public function saveClient(): void
    {
        $this->authorize('update', $this->client);
        $this->form->validate();
        $this->client->update($this->form->payload());
        $this->showEditDrawer = false;
        $this->toast('success', __('clients.updated'));
    }

    // --- Contrat en cours ---------------------------------------------------

    public function editContrat(int $id): void
    {
        $contrat = $this->client->contrats()->with('occupation')->findOrFail($id);
        $this->authorize('update', $contrat);
        $this->contrat->edit($contrat);
        $this->prixEfface = false;
        unset($this->bureauxLibres);
        $this->showContratDrawer = true;
    }

    public function updatedContratFormuleId(): void
    {
        // Changer de formule supprime le prix négocié.
        $original = $this->contrat->contratId ? Contrat::query()->find($this->contrat->contratId) : null;
        if ($original && (int) $this->contrat->formule_id !== $original->formule_id) {
            $this->prixEfface = $this->contrat->prix_mensuel !== '' || $original->prix_mensuel !== null;
            $this->contrat->prix_mensuel = '';
        } else {
            $this->prixEfface = false;
        }
    }

    public function updatedContratDateDebut(): void
    {
        unset($this->bureauxLibres);
    }

    public function updatedContratDateFin(): void
    {
        unset($this->bureauxLibres);
    }

    public function saveContrat(ModifierContrat $action): void
    {
        $contrat = $this->client->contrats()->findOrFail($this->contrat->contratId);
        $this->authorize('update', $contrat);
        $this->contrat->validerTout();

        try {
            $action->handle($contrat, $this->contrat->payload());
        } catch (BureauIndisponible $e) {
            unset($this->bureauxLibres);
            $this->addError('contrat.bureau_id', $e->getMessage());

            return;
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }

        $this->showContratDrawer = false;
        $this->refreshContrats();
        $this->toast('success', __('contrats.updated'));
    }

    protected function afterRenew(): void
    {
        $this->refreshContrats();
    }

    private function refreshContrats(): void
    {
        unset($this->contrats, $this->courant, $this->occupations);
    }

    // --- Courrier -----------------------------------------------------------

    public function remettre(int $id): void
    {
        $courrier = $this->client->courriers()->findOrFail($id);
        $this->authorize('update', $courrier);
        $courrier->update(['statut' => StatutCourrier::Remis, 'remis_le' => today()]);
        unset($this->courriers, $this->courriersARemettre);
        $this->toast('success', __('courrier.handed_over'));
    }

    public function remettreTout(): void
    {
        $this->authorize('create', Courrier::class);
        $n = $this->client->courriers()->where('statut', StatutCourrier::Recu->value)
            ->update(['statut' => StatutCourrier::Remis->value, 'remis_le' => today()->toDateString()]);
        unset($this->courriers, $this->courriersARemettre);
        $this->toast('success', trans_choice('courrier.handed_over_many', $n, ['count' => $n]));
    }

    // --- Suppression --------------------------------------------------------

    public function confirmDelete(): void
    {
        $this->authorize('delete', $this->client);
        $this->showDeleteModal = true;
    }

    public function delete(SupprimerClient $action): void
    {
        $this->authorize('delete', $this->client);

        try {
            $action->handle($this->client);
        } catch (DomainException $e) {
            $this->showDeleteModal = false;
            $this->toast('error', __('clients.errors.cannot_delete'), $e->getMessage());

            return;
        }

        session()->flash('toast', ['type' => 'success', 'title' => __('clients.deleted', ['nom' => $this->client->raison_sociale])]);
        $this->redirectRoute('clients.index');
    }

    /**
     * @return array{courriers: int, occupations: int, contrats: int}
     */
    #[Computed]
    public function deleteImpact(): array
    {
        return [
            'courriers' => $this->client->courriers()->count(),
            'occupations' => $this->client->occupations()->count(),
            'contrats' => $this->client->contrats()->count(),
        ];
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.clients.client-show', [
            'canEdit' => $user->can('update', $this->client),
            'canDelete' => $user->can('delete', $this->client),
            'canManageCourrier' => $user->can('create', Courrier::class),
        ])->title($this->client->raison_sociale);
    }
}
