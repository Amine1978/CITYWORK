<?php

namespace App\Livewire\Prospects;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Forms\ProspectForm;
use App\Models\Formule;
use App\Models\Prospect;
use App\Models\ProspectActivite;
use App\Models\User;
use App\Services\Prospects;
use App\Services\Prospects\ImportProspects;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Prospects : colonnes par étape (glisser-déposer), prospects clos (gagnés, perdus),
 * statistiques de conversion par source, saisie rapide et import Excel.
 *
 * @property-read array<string, Collection<int, Prospect>> $colonnes
 * @property-read array<string, int> $totauxColonnes
 * @property-read LengthAwarePaginator<int, Prospect> $clos
 * @property-read array<string, mixed> $stats
 * @property-read Collection<int, User> $conseillers
 * @property-read Collection<int, Formule> $formules
 */
#[Title('Prospects')]
class ProspectIndex extends Component
{
    use Toasts, WithFileUploads, WithPagination;

    /** Colonnes affichées au plus par étape (les plus récentes d'abord, puis « voir plus »). */
    private const PAR_COLONNE = 40;

    #[Url(except: 'tableau')]
    public string $vue = 'tableau';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: '')]
    public string $conseiller = '';

    #[Url(except: '12')]
    public string $periode = '12';

    public ProspectForm $form;

    public bool $showDrawer = false;

    public bool $showImport = false;

    /** @var TemporaryUploadedFile|UploadedFile|null */
    public $fichier = null;

    /** @var list<array<string, mixed>> */
    public array $apercu = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Prospect::class);
        if (! in_array($this->vue, ['tableau', 'clos', 'stats'], true)) {
            $this->vue = 'tableau';
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'source', 'conseiller', 'vue'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize('create', Prospect::class);
        $this->form->blank();
        $this->showDrawer = true;
    }

    public function save(Prospects $prospects): void
    {
        $this->authorize('create', Prospect::class);
        $this->form->validate();
        $donnees = $this->form->payload();

        $doublon = Prospect::doublon($donnees['email'], $donnees['telephone']);
        if ($doublon !== null) {
            $this->addError('form.email', __('prospects.errors.doublon', ['nom' => $doublon->libelle(), 'etape' => $doublon->etapeLabel()]));

            return;
        }

        $prospect = $prospects->creer($donnees, $this->form->source);
        $this->showDrawer = false;
        session()->flash('toast', ['type' => 'success', 'title' => __('prospects.created'), 'message' => $prospect->libelle()]);
        $this->redirectRoute('prospects.show', $prospect, navigate: true);
    }

    /**
     * Glisser-déposer : carte déposée dans une colonne, avec le nouvel ordre de la colonne.
     *
     * @param  list<int|string>  $ordre
     */
    public function deplacer(int $id, string $etape, array $ordre, Prospects $prospects): void
    {
        $prospect = Prospect::query()->findOrFail($id);
        $this->authorize('update', $prospect);
        try {
            $prospects->deplacer($prospect, $etape, array_map('intval', $ordre));
        } catch (DomainException $e) {
            $this->toast('error', __('prospects.errors.title'), $e->getMessage());
        }
        unset($this->colonnes);
    }

    // --- Import ---------------------------------------------------------------

    public function ouvrirImport(): void
    {
        $this->authorize('create', Prospect::class);
        $this->reset(['fichier', 'apercu']);
        $this->resetErrorBag();
        $this->showImport = true;
    }

    public function lireImport(ImportProspects $import): void
    {
        $this->authorize('create', Prospect::class);
        $this->validate(
            ['fichier' => ['required', 'file', 'max:5120', 'extensions:xlsx,xls,csv,txt']],
            ['fichier.extensions' => __('prospects.import.errors.format')],
            ['fichier' => __('prospects.import.file')],
        );
        /** @var UploadedFile $fichier */
        $fichier = $this->fichier;
        $format = strtolower($fichier->getClientOriginalExtension());
        $copie = tempnam(sys_get_temp_dir(), 'prospects-').'.'.$format;
        file_put_contents($copie, (string) $fichier->get());
        try {
            $this->apercu = array_slice($import->lire($copie, $format), 0, 1000);
        } catch (DomainException $e) {
            $this->addError('fichier', $e->getMessage());
        } finally {
            @unlink($copie);
        }
        if ($this->apercu === [] && ! $this->getErrorBag()->has('fichier')) {
            $this->addError('fichier', __('prospects.import.errors.vide'));
        }
    }

    public function confirmerImport(ImportProspects $import): void
    {
        $this->authorize('create', Prospect::class);
        $n = $import->importer($this->apercu, auth()->id());
        $this->showImport = false;
        $this->reset(['fichier', 'apercu']);
        unset($this->colonnes);
        $this->toast('success', __('prospects.import.done_title'), trans_choice('prospects.import.done', $n, ['count' => $n]));
    }

    // --- Données --------------------------------------------------------------

    /**
     * @return array<string, Collection<int, Prospect>>
     */
    #[Computed]
    public function colonnes(): array
    {
        $prospects = $this->filtres(Prospect::query())
            ->whereIn('etape', Prospect::OUVERTES)
            ->with(['formule:id,nom', 'conseiller:id,name'])
            ->withCount(['activites as taches_en_retard_count' => fn (Builder $q) => $q->where('type', 'tache')->whereNull('faite_le')->where('echeance', '<', now())])
            ->withMin(['visites as prochaine_visite' => fn (Builder $q) => $q->where('statut', 'prevue')], 'debut')
            ->orderBy('position')->orderByDesc('id')
            ->get()->groupBy('etape');

        $colonnes = [];
        foreach (Prospect::OUVERTES as $etape) {
            $colonnes[$etape] = ($prospects[$etape] ?? new Collection)->take(self::PAR_COLONNE)->values();
        }

        return $colonnes;
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function totauxColonnes(): array
    {
        return $this->filtres(Prospect::query())->whereIn('etape', Prospect::OUVERTES)
            ->selectRaw('etape, count(*) as n')->groupBy('etape')->pluck('n', 'etape')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * @return LengthAwarePaginator<int, Prospect>
     */
    #[Computed]
    public function clos(): LengthAwarePaginator
    {
        return $this->filtres(Prospect::query())->whereIn('etape', ['gagne', 'perdu'])
            ->with(['client:id,raison_sociale,compte_comptable', 'conseiller:id,name'])
            ->orderByDesc('updated_at')->paginate(20);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function stats(): array
    {
        $mois = in_array($this->periode, ['3', '6', '12', '24'], true) ? (int) $this->periode : 12;

        return app(Prospects::class)->statistiques(CarbonImmutable::today()->subMonthsNoOverflow($mois)->startOfDay());
    }

    /** Tâches de relance à faire aujourd'hui ou en retard. */
    #[Computed]
    public function tachesDuJour(): int
    {
        return ProspectActivite::query()->where('type', 'tache')->whereNull('faite_le')
            ->where('echeance', '<=', now()->endOfDay())
            ->whereHas('prospect', fn (Builder $q) => $q->whereIn('etape', Prospect::OUVERTES))->count();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function conseillers(): Collection
    {
        return User::query()->active()->permission(Permission::ProspectsGerer->value)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Formule>
     */
    #[Computed]
    public function formules(): Collection
    {
        return Formule::query()->orderBy('nom')->get(['id', 'nom']);
    }

    /**
     * @param  Builder<Prospect>  $q
     * @return Builder<Prospect>
     */
    private function filtres(Builder $q): Builder
    {
        return $q->search($this->search)
            ->when(in_array($this->source, Prospect::SOURCES, true), fn (Builder $w) => $w->where('source', $this->source))
            ->when($this->conseiller !== '', fn (Builder $w) => $this->conseiller === 'aucun'
                ? $w->whereNull('conseiller_id') : $w->where('conseiller_id', (int) $this->conseiller));
    }

    public function render(): View
    {
        return view('livewire.prospects.prospect-index', [
            'lienPublic' => config('citywork.prospects.formulaire') ? route('demande.visite') : null,
        ]);
    }
}
