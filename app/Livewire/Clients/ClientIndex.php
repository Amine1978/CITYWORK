<?php

namespace App\Livewire\Clients;

use App\Actions\Clients\CreerClient;
use App\Exceptions\BureauIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithSorting;
use App\Livewire\Forms\ClientForm;
use App\Livewire\Forms\ContratForm;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Formule;
use App\Services\ComptesClients;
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
 * @property-read Collection<int, Formule> $formules
 */
#[Title('Clients')]
class ClientIndex extends Component
{
    use Toasts, WithPagination, WithSorting;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $formule = '';

    /** en_cours, a_renouveler, expire */
    #[Url(except: '')]
    public string $etat = '';

    public ClientForm $form;

    public ContratForm $contrat;

    public bool $showDrawer = false;

    /** @var list<string> */
    protected array $sortable = ['raison_sociale', 'compte_comptable', 'created_at'];

    public function mount(): void
    {
        $this->authorize('viewAny', Client::class);
        $this->sortField = 'raison_sociale';
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'formule', 'etat'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Client>
     */
    #[Computed]
    public function clients(): LengthAwarePaginator
    {
        $today = today()->toDateString();
        $alerte = today()->addDays((int) config('citywork.alerte_renouvellement_jours'))->toDateString();

        return Client::query()
            ->with(['contratCourant.formule', 'contratCourant.bureau:id,intitule'])
            ->withCount(['courriers as courriers_a_remettre_count' => fn ($q) => $q->where('statut', 'recu')])
            ->search($this->search)
            ->when($this->formule !== '', fn (Builder $q) => $q->whereHas('contratCourant', fn ($c) => $c->where('formule_id', (int) $this->formule)))
            ->when($this->etat === 'en_cours', fn (Builder $q) => $q->whereHas('contratCourant', fn ($c) => $c->whereDate('date_fin', '>=', $today)))
            ->when($this->etat === 'a_renouveler', fn (Builder $q) => $q->whereHas('contratCourant', fn ($c) => $c->whereDate('date_fin', '>=', $today)->whereDate('date_fin', '<=', $alerte)))
            ->when($this->etat === 'expire', fn (Builder $q) => $q->whereHas('contratCourant', fn ($c) => $c->whereDate('date_fin', '<', $today)))
            ->orderBy($this->sortColumn(), $this->sortDir())
            ->paginate(15);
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

    public function create(ComptesClients $comptes): void
    {
        $this->authorize('create', Client::class);
        $this->form->blank($comptes->suivant());
        $this->contrat->blank();
        $this->contrat->formule_id = (string) ($this->formules->first()->id ?? '');
        $this->showDrawer = true;
    }

    public function updatedContratDateDebut(): void
    {
        unset($this->bureauxLibres);
    }

    public function updatedContratDateFin(): void
    {
        unset($this->bureauxLibres);
    }

    public function save(CreerClient $creer): void
    {
        $this->authorize('create', Client::class);
        $this->form->validate();
        $this->contrat->validerTout();

        try {
            $client = $creer->handle($this->form->payload(), $this->contrat->payload());
        } catch (BureauIndisponible $e) {
            unset($this->bureauxLibres);
            $this->addError('contrat.bureau_id', $e->getMessage());

            return;
        }

        $this->showDrawer = false;
        session()->flash('toast', ['type' => 'success', 'title' => __('clients.created'), 'message' => __('clients.created_text', ['compte' => $client->compte_comptable])]);
        $this->redirectRoute('clients.show', $client, navigate: false);
    }

    public function render(): View
    {
        return view('livewire.clients.client-index', [
            'canManage' => auth()->user()->can('create', Client::class),
        ]);
    }
}
