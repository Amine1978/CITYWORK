<?php

namespace App\Livewire\Contrats;

use App\Enums\StatutContrat;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithFacturationAvance;
use App\Livewire\Concerns\WithRenouvellement;
use App\Livewire\Concerns\WithResiliation;
use App\Livewire\Concerns\WithSignatureContrat;
use App\Livewire\Concerns\WithSorting;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Formule;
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
 * @property-read Contrat|null $renewing
 */
#[Title('Contrats')]
class ContratIndex extends Component
{
    use Toasts, WithFacturationAvance, WithPagination, WithRenouvellement, WithResiliation, WithSignatureContrat, WithSorting;

    public const VUES = ['en_cours', 'a_renouveler', 'expires', 'a_venir', 'resiliations', 'historique', 'tous'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $formule = '';

    #[Url(except: 'en_cours')]
    public string $vue = 'en_cours';

    /** @var list<string> */
    protected array $sortable = ['date_fin', 'date_debut', 'client'];

    public function mount(): void
    {
        $this->authorize('viewAny', Contrat::class);
        $this->sortField = 'date_fin';
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'formule', 'vue'], true)) {
            $this->resetPage();
        }
    }

    public function updatedVue(): void
    {
        if (! in_array($this->vue, self::VUES, true)) {
            $this->vue = 'en_cours';
        }
    }

    /**
     * @param  Builder<Contrat>  $query
     * @return Builder<Contrat>
     */
    private function filtrerVue(Builder $query, string $vue): Builder
    {
        $today = today()->toDateString();
        $alerte = today()->addDays((int) config('citywork.alerte_renouvellement_jours'))->toDateString();
        $actif = StatutContrat::Actif->value;

        return match ($vue) {
            'en_cours' => $query->whereIn('statut', [$actif, StatutContrat::Resilie->value, StatutContrat::Modifie->value])->whereDate('date_debut', '<=', $today)->whereDate('date_fin', '>=', $today),
            'a_renouveler' => $query->where('statut', $actif)->whereDate('date_fin', '>=', $today)->whereDate('date_fin', '<=', $alerte),
            'expires' => $query->where('statut', $actif)->whereDate('date_fin', '<', $today),
            'a_venir' => $query->where('statut', $actif)->whereDate('date_debut', '>', $today),
            'resiliations' => $query->where('statut', $actif)->where('resiliation_statut', Contrat::RESILIATION_DEMANDEE),
            'historique' => $query->where(fn (Builder $h) => $h->whereIn('statut', [StatutContrat::Renouvele->value, StatutContrat::Annule->value])
                ->orWhere(fn (Builder $q) => $q->whereIn('statut', [StatutContrat::Resilie->value, StatutContrat::Modifie->value])->whereDate('date_fin', '<', $today))),
            default => $query,
        };
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function compteurs(): array
    {
        $out = [];
        foreach (['en_cours', 'a_renouveler', 'expires', 'a_venir', 'resiliations'] as $vue) {
            $out[$vue] = $this->filtrerVue(Contrat::query(), $vue)->count();
        }

        return $out;
    }

    /**
     * @return LengthAwarePaginator<int, Contrat>
     */
    #[Computed]
    public function contrats(): LengthAwarePaginator
    {
        $query = Contrat::query()
            ->with(['client:id,raison_sociale,compte_comptable', 'formule', 'bureau:id,intitule', 'derniereSignature'])
            ->when($this->search !== '', fn (Builder $q) => $q->whereHas('client', fn ($c) => $c->search($this->search)))
            ->when($this->formule !== '', fn (Builder $q) => $q->where('formule_id', (int) $this->formule));
        $this->filtrerVue($query, $this->vue);

        if ($this->sortColumn() === 'client') {
            $query->orderBy(Client::query()->select('raison_sociale')->whereColumn('clients.id', 'contrats.client_id'), $this->sortDir());
        } else {
            $query->orderBy($this->sortColumn(), $this->sortDir());
        }

        return $query->orderBy('id')->paginate(20);
    }

    /**
     * @return Collection<int, Formule>
     */
    #[Computed]
    public function formules(): Collection
    {
        return Formule::query()->orderBy('nom')->get(['id', 'nom']);
    }

    protected function afterResiliation(): void
    {
        unset($this->contrats, $this->compteurs);
    }

    protected function afterRenew(): void
    {
        unset($this->contrats, $this->compteurs);
    }

    protected function afterSignature(): void
    {
        unset($this->contrats);
    }

    public function render(): View
    {
        return view('livewire.contrats.contrat-index', [
            'canBill' => auth()->user()->can('create', Facture::class),
        ]);
    }
}
