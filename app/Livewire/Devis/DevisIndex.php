<?php

namespace App\Livewire\Devis;

use App\Actions\Facturation\CreerDevis;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithSorting;
use App\Livewire\Forms\DevisForm;
use App\Models\Client;
use App\Models\Devis;
use App\Models\Formule;
use App\Models\Prospect;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read Collection<int, Client> $clients
 * @property-read Collection<int, Formule> $formules
 */
#[Title('Devis')]
class DevisIndex extends Component
{
    use Toasts, WithPagination, WithSorting;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $etat = '';

    public DevisForm $form;

    public bool $showCreateDrawer = false;

    /** @var list<string> */
    protected array $sortable = ['numero', 'date', 'valable_jusqu_au', 'net'];

    public function mount(): void
    {
        $this->authorize('viewAny', Devis::class);
        if ($this->sortField === '') {
            $this->sortField = 'numero';
            $this->sortDirection = 'desc';
        }

        // Depuis la fiche client : /devis?nouveau=ID ouvre le formulaire pré-rempli ;
        // depuis la fiche d'un prospect : /devis?prospect=ID.
        if (request()->filled('nouveau') && auth()->user()->can('create', Devis::class)) {
            $this->create(request()->integer('nouveau') ?: null);
        } elseif (request()->filled('prospect') && auth()->user()->can('create', Devis::class)) {
            $this->create(null, request()->integer('prospect') ?: null);
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'etat'], true)) {
            $this->resetPage();
        }
    }

    public function create(?int $clientId = null, ?int $prospectId = null): void
    {
        $this->authorize('create', Devis::class);
        $prospect = $prospectId ? Prospect::query()->whereIn('etape', Prospect::OUVERTES)->find($prospectId) : null;
        $this->form->blank($clientId && Client::query()->whereKey($clientId)->exists() ? $clientId : null, $prospect);
        $this->showCreateDrawer = true;
    }

    public function updatedFormFormuleId(): void
    {
        $this->form->proposer();
    }

    /** Le prospect lié au formulaire (affiché à la place du choix du client). */
    #[Computed]
    public function prospectForm(): ?Prospect
    {
        return $this->form->prospect_id !== '' ? Prospect::query()->find((int) $this->form->prospect_id) : null;
    }

    public function updatedFormClientId(): void
    {
        $this->form->proposer();
    }

    public function updatedFormPeriodeDu(): void
    {
        $this->form->proposer();
    }

    public function updatedFormPeriodeAu(): void
    {
        $this->form->proposer();
    }

    public function save(CreerDevis $action): void
    {
        $this->authorize('create', Devis::class);
        $this->form->validate();

        $prospect = $this->form->prospect_id !== '' ? Prospect::query()->findOrFail((int) $this->form->prospect_id) : null;
        $devis = $action->handle(
            $prospect !== null ? null : Client::query()->findOrFail((int) $this->form->client_id),
            Formule::query()->findOrFail((int) $this->form->formule_id),
            CarbonImmutable::parse($this->form->periode_du),
            CarbonImmutable::parse($this->form->periode_au),
            (int) $this->form->quantite,
            Money::parse($this->form->prix_unitaire),
            in_array($this->form->unite, ['mois', 'jour'], true) ? $this->form->unite : 'mois',
            $prospect,
        );

        $this->showCreateDrawer = false;
        session()->flash('toast', ['type' => 'success', 'title' => __('devis.created', ['numero' => $devis->numero])]);
        $this->redirectRoute('devis.show', $devis);
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale', 'compte_comptable']);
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
     * @return LengthAwarePaginator<int, Devis>
     */
    #[Computed]
    public function devis(): LengthAwarePaginator
    {
        $today = today()->toDateString();

        return Devis::query()
            ->with(['client:id,raison_sociale,compte_comptable', 'prospect:id,nom,societe', 'lignes' => fn ($q) => $q->where('position', 1), 'facture:id,devis_id,numero'])
            ->search($this->search)
            ->when($this->etat === 'converti', fn (Builder $q) => $q->where('statut', 'converti'))
            ->when($this->etat === 'en_attente', fn (Builder $q) => $q->where('statut', 'en_attente')->whereDate('valable_jusqu_au', '>=', $today))
            ->when($this->etat === 'expire', fn (Builder $q) => $q->where('statut', 'en_attente')->whereDate('valable_jusqu_au', '<', $today))
            ->orderBy($this->sortColumn(), $this->sortDir())
            ->orderBy('id', $this->sortDir())
            ->paginate(20);
    }

    public function render(): View
    {
        return view('livewire.devis.devis-index', [
            'canCreate' => auth()->user()->can('create', Devis::class),
            'totaux' => $this->showCreateDrawer ? $this->form->totaux() : null,
        ]);
    }
}
