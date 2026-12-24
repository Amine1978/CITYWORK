<?php

namespace App\Livewire\Parametres;

use App\Livewire\Concerns\Toasts;
use App\Models\Centre;
use App\Models\PieceType;
use App\Services\Dossiers;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Paramètres → Dossier : pièces demandées aux clients domiciliés (ajout, modification,
 * retrait). Une pièce déjà déposée ne se supprime pas : on cesse de la demander.
 *
 * @property-read Collection<int, PieceType> $types
 */
class PiecesCatalogue extends Component
{
    use Toasts;

    public bool $showForm = false;

    public ?int $editId = null;

    public string $nom = '';

    public string $description = '';

    public string $pour = 'tous';

    public bool $obligatoire = true;

    public string $validite = '';

    public int|string $ordre = 0;

    public bool $actif = true;

    public function mount(): void
    {
        $this->authorize('update', Centre::current());
    }

    /**
     * @return Collection<int, PieceType>
     */
    #[Computed]
    public function types(): Collection
    {
        return PieceType::query()->withCount('pieces')->orderBy('ordre')->orderBy('id')->get();
    }

    public function create(): void
    {
        $this->authorize('update', Centre::current());
        $this->reset(['editId', 'nom', 'description', 'validite']);
        $this->fill(['pour' => 'tous', 'obligatoire' => true, 'actif' => true, 'ordre' => ((int) PieceType::query()->max('ordre')) + 10]);
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorize('update', Centre::current());
        $t = PieceType::query()->findOrFail($id);
        $this->fill([
            'editId' => $t->id, 'nom' => $t->nom, 'description' => (string) $t->description, 'pour' => $t->pour,
            'obligatoire' => $t->obligatoire, 'validite' => (string) ($t->validite_mois ?? ''), 'ordre' => $t->ordre, 'actif' => $t->actif,
        ]);
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('update', Centre::current());
        $data = $this->validate([
            'nom' => ['required', 'string', 'max:120', Rule::unique('pieces_types', 'nom')->ignore($this->editId)],
            'description' => ['nullable', 'string', 'max:255'],
            'pour' => ['required', Rule::in(PieceType::POUR)],
            'obligatoire' => ['boolean'],
            'validite' => ['nullable', 'integer', 'min:1', 'max:120'],
            'ordre' => ['required', 'integer', 'min:0', 'max:9999'],
            'actif' => ['boolean'],
        ], attributes: [
            'nom' => __('dossiers.catalogue.nom'), 'description' => __('dossiers.catalogue.description'), 'pour' => __('dossiers.catalogue.pour'),
            'validite' => __('dossiers.catalogue.validite'), 'ordre' => __('dossiers.catalogue.ordre'),
        ]);
        $valeurs = [
            'nom' => trim($data['nom']), 'description' => filled($data['description']) ? trim($data['description']) : null, 'pour' => $data['pour'],
            'obligatoire' => $data['obligatoire'], 'validite_mois' => filled($data['validite']) ? (int) $data['validite'] : null,
            'ordre' => (int) $data['ordre'], 'actif' => $data['actif'],
        ];
        $this->editId ? PieceType::query()->findOrFail($this->editId)->update($valeurs) : PieceType::query()->create($valeurs);
        app(Dossiers::class)->oublier();
        $this->showForm = false;
        unset($this->types);
        $this->toast('success', __('dossiers.catalogue.saved'));
    }

    public function delete(int $id): void
    {
        $this->authorize('update', Centre::current());
        $t = PieceType::query()->withCount('pieces')->findOrFail($id);
        if ($t->pieces_count > 0) {
            $this->toast('error', __('dossiers.catalogue.title'), __('dossiers.catalogue.in_use'));

            return;
        }
        $t->delete();
        app(Dossiers::class)->oublier();
        unset($this->types);
        $this->toast('success', __('dossiers.catalogue.deleted'));
    }

    public function render(): View
    {
        return view('livewire.parametres.pieces-catalogue');
    }
}
