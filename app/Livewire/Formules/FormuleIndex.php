<?php

namespace App\Livewire\Formules;

use App\Enums\Periode;
use App\Enums\StatutContrat;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithSorting;
use App\Livewire\Forms\FormuleForm;
use App\Models\Formule;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Formules')]
class FormuleIndex extends Component
{
    use Toasts, WithPagination, WithSorting;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Unité d'affichage des prix. */
    #[Url(as: 'par', except: 'mois')]
    public string $unite = 'mois';

    public FormuleForm $form;

    public bool $showDrawer = false;

    public ?int $deletingId = null;

    public bool $showDeleteModal = false;

    /** @var list<string> */
    protected array $sortable = ['mensuel', 'nom', 'majoration'];

    public function mount(): void
    {
        $this->authorize('viewAny', Formule::class);
        $this->sortField = 'mensuel';
    }

    public function updating(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function updatedUnite(): void
    {
        if (! Periode::tryFrom($this->unite)) {
            $this->unite = 'mois';
        }
    }

    public function uniteEnum(): Periode
    {
        return Periode::tryFrom($this->unite) ?? Periode::Mois;
    }

    /**
     * @return LengthAwarePaginator<int, Formule>
     */
    #[Computed]
    public function formules(): LengthAwarePaginator
    {
        $query = Formule::query()
            ->withCount([
                'contrats as contrats_actifs_count' => fn ($q) => $q->whereIn('statut', [StatutContrat::Actif->value, StatutContrat::Resilie->value, StatutContrat::Modifie->value])->whereDate('date_fin', '>=', today()),
                'contrats',
            ])
            ->when($this->search !== '', fn ($q) => $q->where('nom', 'like', '%'.$this->search.'%'));

        if ($this->sortColumn() === 'mensuel') {
            // Tri sur l'équivalent mensuel, quelle que soit la période de saisie.
            $cases = collect(Periode::cases())->map(fn (Periode $p) => "WHEN '{$p->value}' THEN {$p->parAn()}")->implode(' ');
            $query->orderByRaw("prix * (CASE periode {$cases} ELSE 12 END) {$this->sortDir()}");
        } else {
            $query->orderBy($this->sortColumn(), $this->sortDir());
        }

        return $query->orderBy('nom')->paginate(20);
    }

    public function create(): void
    {
        $this->authorize('create', Formule::class);
        $this->form->blank();
        $this->showDrawer = true;
    }

    public function edit(int $id): void
    {
        $formule = Formule::query()->findOrFail($id);
        $this->authorize('update', $formule);
        $this->form->edit($formule);
        $this->showDrawer = true;
    }

    public function save(): void
    {
        $this->form->validate();
        $payload = $this->form->payload();

        if ($this->form->formuleId === null) {
            $this->authorize('create', Formule::class);
            Formule::query()->create($payload);
            $this->toast('success', __('formules.created'));
        } else {
            $formule = Formule::query()->findOrFail($this->form->formuleId);
            $this->authorize('update', $formule);
            $formule->update($payload);
            $this->toast('success', __('formules.updated'), __('formules.updated_hint'));
        }

        $this->showDrawer = false;
        unset($this->formules);
    }

    public function confirmDelete(int $id): void
    {
        $formule = Formule::query()->withCount('contrats')->findOrFail($id);
        $this->authorize('delete', $formule);

        if ($formule->contrats_count > 0) {
            $this->toast('error', __('formules.errors.in_use_title'), trans_choice('formules.errors.in_use', $formule->contrats_count, ['count' => $formule->contrats_count]));

            return;
        }

        $this->deletingId = $id;
        $this->showDeleteModal = true;
    }

    public function delete(): void
    {
        $formule = Formule::query()->withCount('contrats')->findOrFail($this->deletingId);
        $this->authorize('delete', $formule);
        $this->showDeleteModal = false;

        // Revérifié au moment de supprimer : un contrat a pu être créé entre-temps.
        if ($formule->contrats_count > 0) {
            $this->toast('error', __('formules.errors.in_use_title'), trans_choice('formules.errors.in_use', $formule->contrats_count, ['count' => $formule->contrats_count]));

            return;
        }

        $formule->delete();
        $this->toast('success', __('formules.deleted', ['nom' => $formule->nom]));
        unset($this->formules);
    }

    #[Computed]
    public function deleting(): ?Formule
    {
        return $this->deletingId ? Formule::query()->find($this->deletingId) : null;
    }

    public function render(): View
    {
        return view('livewire.formules.formule-index', [
            'periodes' => Periode::cases(),
            'canManage' => auth()->user()->can('create', Formule::class),
        ]);
    }
}
