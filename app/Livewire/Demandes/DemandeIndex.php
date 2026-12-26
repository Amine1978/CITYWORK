<?php

namespace App\Livewire\Demandes;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Demande;
use App\Models\DemandeCategorie;
use App\Models\Service;
use App\Services\Demandes;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Demandes et incidents : liste à traiter (délais), saisie par l'accueil, catégories.
 */
#[Title('Demandes et incidents')]
class DemandeIndex extends Component
{
    use Toasts, WithPagination;

    #[Url(as: 'vue')]
    public string $vue = 'ouvertes';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'categorie')]
    public string $categorie = '';

    #[Url(as: 'priorite')]
    public string $priorite = '';

    #[Url(as: 'miennes')]
    public bool $miennes = false;

    // Saisie d'une demande.
    public bool $showForm = false;

    public string $client_id = '';

    public string $categorie_id = '';

    public string $titre = '';

    public string $description = '';

    public string $lieu = '';

    public string $prioriteChoisie = '';

    // Catégories.
    public bool $showCategories = false;

    /** @var array<int, array{nom: string, priorite: string, delai_heures: int|string, service_id: int|string|null, actif: bool}> */
    public array $categories = [];

    /** @var array{nom: string, priorite: string, delai_heures: int|string, service_id: int|string|null} */
    public array $nouvelleCategorie = ['nom' => '', 'priorite' => 'normale', 'delai_heures' => 24, 'service_id' => ''];

    public function mount(): void
    {
        $this->authorize('viewAny', Demande::class);
        if (! in_array($this->vue, ['ouvertes', 'retard', 'resolues', 'fermees', 'toutes'], true)) {
            $this->vue = 'ouvertes';
        }
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['vue', 'search', 'categorie', 'priorite', 'miennes'], true)) {
            $this->resetPage();
        }
    }

    public function nouvelle(): void
    {
        $this->authorize('create', Demande::class);
        $this->reset('client_id', 'categorie_id', 'titre', 'description', 'lieu', 'prioriteChoisie');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function enregistrer(Demandes $demandes): void
    {
        $this->authorize('create', Demande::class);
        $data = $this->validate([
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')],
            'categorie_id' => ['required', 'integer', Rule::exists('demande_categories', 'id')->where('actif', true)],
            'titre' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'lieu' => ['nullable', 'string', 'max:120'],
            'prioriteChoisie' => ['nullable', Rule::in(DemandeCategorie::PRIORITES)],
        ], [], [
            'client_id' => __('demandes.fields.client_id'), 'categorie_id' => __('demandes.fields.categorie_id'),
            'titre' => __('demandes.fields.titre'), 'description' => __('demandes.fields.description'),
            'lieu' => __('demandes.fields.lieu'), 'prioriteChoisie' => __('demandes.fields.priorite'),
        ]);

        $demande = $demandes->creer(
            Client::query()->findOrFail((int) $data['client_id']),
            DemandeCategorie::query()->findOrFail((int) $data['categorie_id']),
            trim($data['titre']), trim($data['description']), filled($data['lieu']) ? trim((string) $data['lieu']) : null,
            'accueil', $data['prioriteChoisie'] ?: null,
        );
        $this->showForm = false;
        $this->toast('success', __('demandes.creee_title'), __('demandes.creee_text', ['reference' => $demande->reference()]));
        unset($this->demandes);
    }

    // --- Catégories --------------------------------------------------------------

    public function ouvrirCategories(): void
    {
        $this->authorize('gererCategories', Demande::class);
        $this->chargerCategories();
        $this->resetErrorBag();
        $this->showCategories = true;
    }

    public function enregistrerCategories(): void
    {
        $this->authorize('gererCategories', Demande::class);
        $this->validate([
            'categories.*.nom' => ['required', 'string', 'max:80', 'distinct'],
            'categories.*.priorite' => ['required', Rule::in(DemandeCategorie::PRIORITES)],
            'categories.*.delai_heures' => ['required', 'integer', 'min:1', 'max:2000'],
            'categories.*.service_id' => ['nullable', 'integer', Rule::exists('services', 'id')],
            'categories.*.actif' => ['boolean'],
        ], [], ['categories.*.nom' => __('demandes.categories.nom'), 'categories.*.delai_heures' => __('demandes.categories.delai')]);

        DB::transaction(function () {
            foreach ($this->categories as $id => $c) {
                DemandeCategorie::query()->whereKey($id)->update([
                    'nom' => trim($c['nom']), 'priorite' => $c['priorite'], 'delai_heures' => (int) $c['delai_heures'],
                    'service_id' => filled($c['service_id']) ? (int) $c['service_id'] : null, 'actif' => (bool) $c['actif'],
                ]);
            }
        });
        activity('demandes')->causedBy(auth()->user())->log('Catégories de demandes modifiées');
        $this->toast('success', __('demandes.categories.enregistree'));
        $this->showCategories = false;
    }

    public function ajouterCategorie(): void
    {
        $this->authorize('gererCategories', Demande::class);
        $this->validate([
            'nouvelleCategorie.nom' => ['required', 'string', 'max:80', Rule::unique('demande_categories', 'nom')],
            'nouvelleCategorie.priorite' => ['required', Rule::in(DemandeCategorie::PRIORITES)],
            'nouvelleCategorie.delai_heures' => ['required', 'integer', 'min:1', 'max:2000'],
            'nouvelleCategorie.service_id' => ['nullable', 'integer', Rule::exists('services', 'id')],
        ], [], ['nouvelleCategorie.nom' => __('demandes.categories.nom'), 'nouvelleCategorie.delai_heures' => __('demandes.categories.delai')]);

        DemandeCategorie::query()->create([
            'nom' => trim($this->nouvelleCategorie['nom']),
            'priorite' => $this->nouvelleCategorie['priorite'],
            'delai_heures' => (int) $this->nouvelleCategorie['delai_heures'],
            'service_id' => filled($this->nouvelleCategorie['service_id']) ? (int) $this->nouvelleCategorie['service_id'] : null,
            'position' => (int) DemandeCategorie::query()->max('position') + 1,
        ]);
        $this->reset('nouvelleCategorie');
        $this->chargerCategories();
        $this->toast('success', __('demandes.categories.enregistree'));
    }

    public function supprimerCategorie(int $id): void
    {
        $this->authorize('gererCategories', Demande::class);
        $categorie = DemandeCategorie::query()->findOrFail($id);
        if ($categorie->demandes()->exists()) {
            $this->toast('error', __('demandes.categories.utilisee'));

            return;
        }
        $categorie->delete();
        $this->chargerCategories();
        $this->toast('success', __('demandes.categories.supprimee'));
    }

    private function chargerCategories(): void
    {
        $this->categories = DemandeCategorie::query()->orderBy('position')->orderBy('nom')->get()
            ->mapWithKeys(fn (DemandeCategorie $c) => [$c->id => [
                'nom' => $c->nom, 'priorite' => $c->priorite, 'delai_heures' => $c->delai_heures,
                'service_id' => $c->service_id ?? '', 'actif' => $c->actif,
            ]])->all();
    }

    // --- Données -----------------------------------------------------------------

    /**
     * @return LengthAwarePaginator<int, Demande>
     */
    #[Computed]
    public function demandes(): LengthAwarePaginator
    {
        $query = Demande::query()->with(['client:id,raison_sociale', 'categorie:id,nom', 'assignee:id,name'])
            ->search($this->search)
            ->when($this->categorie !== '', fn (Builder $q) => $q->where('categorie_id', (int) $this->categorie))
            ->when($this->priorite !== '', fn (Builder $q) => $q->where('priorite', $this->priorite))
            ->when($this->miennes, fn (Builder $q) => $q->where('assignee_id', auth()->id()));

        match ($this->vue) {
            'ouvertes' => $query->whereIn('statut', Demande::OUVERTS)
                ->orderByRaw("CASE priorite WHEN 'urgente' THEN 0 WHEN 'haute' THEN 1 WHEN 'normale' THEN 2 ELSE 3 END")->orderBy('echeance'),
            'retard' => $query->enRetard()->orderBy('echeance'),
            'resolues' => $query->where('statut', 'resolue')->orderByDesc('resolue_le'),
            'fermees' => $query->where('statut', 'fermee')->orderByDesc('fermee_le'),
            default => $query->orderByDesc('id'),
        };

        return $query->paginate(20);
    }

    /**
     * @return Collection<int, DemandeCategorie>
     */
    #[Computed]
    public function listeCategories(): Collection
    {
        return DemandeCategorie::query()->orderBy('position')->orderBy('nom')->get();
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale']);
    }

    public function render(Demandes $demandes): View
    {
        return view('livewire.demandes.demande-index', [
            'stats' => $demandes->indicateurs(),
            'services' => $this->showCategories ? Service::query()->orderBy('nom')->get(['id', 'nom']) : collect(),
            'canCategories' => auth()->user()?->can(Permission::DemandesGerer->value) ?? false,
        ]);
    }
}
