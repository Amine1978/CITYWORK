<?php

namespace App\Livewire\Courrier;

use App\Actions\Courrier\EnregistrerCourrier;
use App\Enums\StatutCourrier;
use App\Enums\TypeCourrier;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Courrier;
use App\Support\Fmt;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read Collection<int, Client> $clients
 */
#[Title('Courrier')]
class CourrierIndex extends Component
{
    use Toasts, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** recu, remis, tous */
    #[Url(except: 'recu')]
    public string $statut = 'recu';

    #[Url(except: '')]
    public string $type = '';

    // Saisie d'une réception.
    public string $client_id = '';

    public string $typeRecu = 'lettre';

    public string $recu_le = '';

    public string $expediteur = '';

    public bool $notifier = true;

    /** @var list<int> */
    public array $selection = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Courrier::class);
        $this->recu_le = today()->toDateString();
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'statut', 'type'], true)) {
            $this->resetPage();
            $this->selection = [];
        }
    }

    /**
     * @return LengthAwarePaginator<int, Courrier>
     */
    #[Computed]
    public function courriers(): LengthAwarePaginator
    {
        return Courrier::query()
            ->with('client:id,raison_sociale,email')
            ->when(in_array($this->statut, ['recu', 'remis'], true), fn (Builder $q) => $q->where('statut', $this->statut))
            ->when(TypeCourrier::tryFrom($this->type), fn (Builder $q, TypeCourrier $t) => $q->where('type', $t->value))
            ->when($this->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('client', fn ($c) => $c->search($this->search))
                ->orWhere('expediteur', 'like', '%'.$this->search.'%')))
            ->orderByDesc('recu_le')->orderByDesc('id')
            ->paginate(20);
    }

    /**
     * @return array{a_remettre: int, aujourdhui: int, remis_mois: int}
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'a_remettre' => Courrier::query()->where('statut', StatutCourrier::Recu->value)->count(),
            'aujourdhui' => Courrier::query()->whereDate('recu_le', today())->count(),
            'remis_mois' => Courrier::query()->where('statut', StatutCourrier::Remis->value)
                ->whereBetween('remis_le', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()])->count(),
        ];
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale', 'email']);
    }

    public function clientChoisi(): ?Client
    {
        return $this->client_id !== '' ? $this->clients->firstWhere('id', (int) $this->client_id) : null;
    }

    public function enregistrer(EnregistrerCourrier $action): void
    {
        $this->authorize('create', Courrier::class);
        $this->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'typeRecu' => ['required', Rule::enum(TypeCourrier::class)],
            'recu_le' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expediteur' => ['nullable', 'string', 'max:120'],
        ], [], __('courrier.fields'));

        $client = Client::query()->findOrFail((int) $this->client_id);
        $courrier = $action->handle($client, TypeCourrier::from($this->typeRecu), $this->recu_le, $this->expediteur, $this->notifier);

        $this->reset('client_id', 'expediteur');
        $this->typeRecu = 'lettre';
        $this->recu_le = today()->toDateString();
        unset($this->courriers, $this->stats);
        $this->dispatch('courrier-enregistre');

        $this->toast('success', __('courrier.registered', ['type' => $courrier->type->label()]),
            $courrier->notifie_le ? __('courrier.notified', ['client' => $client->raison_sociale]) : $client->raison_sociale);
    }

    public function remettre(int $id): void
    {
        $courrier = Courrier::query()->findOrFail($id);
        $this->authorize('update', $courrier);

        if ($courrier->estARemettre()) {
            $courrier->update(['statut' => StatutCourrier::Remis, 'remis_le' => today()]);
        }
        $this->selection = array_values(array_diff($this->selection, [$id]));
        unset($this->courriers, $this->stats);
        $this->toast('success', __('courrier.handed_over'), Fmt::date(today()));
    }

    public function remettreSelection(): void
    {
        $this->authorize('create', Courrier::class);
        $ids = array_map('intval', $this->selection);
        $n = Courrier::query()->whereKey($ids)->where('statut', StatutCourrier::Recu->value)
            ->update(['statut' => StatutCourrier::Remis->value, 'remis_le' => today()->toDateString()]);
        $this->selection = [];
        unset($this->courriers, $this->stats);
        $this->toast('success', trans_choice('courrier.handed_over_many', $n, ['count' => $n]));
    }

    public function annulerRemise(int $id): void
    {
        $courrier = Courrier::query()->findOrFail($id);
        $this->authorize('update', $courrier);
        $courrier->update(['statut' => StatutCourrier::Recu, 'remis_le' => null]);
        unset($this->courriers, $this->stats);
        $this->toast('info', __('courrier.undo_done'));
    }

    public function render(): View
    {
        return view('livewire.courrier.courrier-index', [
            'canManage' => auth()->user()->can('create', Courrier::class),
            'types' => TypeCourrier::cases(),
        ]);
    }
}
