<?php

namespace App\Livewire\Rapprochement;

use App\Enums\Permission;
use App\Enums\StatutLigneReleve;
use App\Exceptions\ReleveIllisible;
use App\Livewire\Concerns\Toasts;
use App\Models\ReleveImporte;
use App\Services\Rapprochement\LecteurReleve;
use App\Services\Rapprochement\Rapprochement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Rapprochement bancaire : import d'un relevé (fichier ou lignes collées) et historique.
 */
#[Title('Rapprochement bancaire')]
class RapprochementIndex extends Component
{
    use Toasts, WithFileUploads, WithPagination;

    /** fichier ou collage */
    public string $source = 'fichier';

    /** @var TemporaryUploadedFile|UploadedFile|null */
    public $fichier = null;

    public string $collage = '';

    public function mount(): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
    }

    /**
     * @return LengthAwarePaginator<int, ReleveImporte>
     */
    #[Computed]
    public function releves(): LengthAwarePaginator
    {
        return ReleveImporte::query()
            ->with('importePar:id,name')
            ->withCount([
                'lignes',
                'lignes as a_traiter_count' => fn ($q) => $q->where('statut', StatutLigneReleve::ATraiter->value),
                'lignes as rapprochees_count' => fn ($q) => $q->whereIn('statut', [StatutLigneReleve::Rapprochee->value, StatutLigneReleve::Validee->value]),
            ])
            ->withSum('lignes as montant_total', 'montant')
            ->latest('id')
            ->paginate(10);
    }

    public function importer(LecteurReleve $lecteur, Rapprochement $rapprochement): void
    {
        $this->authorize(Permission::RapprochementGerer->value);

        if ($this->source === 'collage') {
            $this->validate(['collage' => ['required', 'string', 'max:100000']], [], ['collage' => __('rapprochement.import.paste_label')]);
        } else {
            $this->validate(
                ['fichier' => ['required', 'file', 'max:5120', 'extensions:xlsx,xls,csv,txt']],
                ['fichier.extensions' => __('rapprochement.errors.format')],
                ['fichier' => __('rapprochement.import.file_label')],
            );
        }

        try {
            if ($this->source === 'collage') {
                $lecture = $lecteur->lireCollage($this->collage);
                $nom = __('rapprochement.import.pasted_name');
                $format = 'collage';
            } else {
                /** @var UploadedFile $fichier */
                $fichier = $this->fichier;
                $format = strtolower($fichier->getClientOriginalExtension());
                // Copie locale avec la bonne extension : le lecteur choisit son format d'après elle.
                $copie = tempnam(sys_get_temp_dir(), 'releve-').'.'.$format;
                file_put_contents($copie, (string) $fichier->get());
                try {
                    $lecture = $lecteur->lireFichier($copie, $format);
                } finally {
                    @unlink($copie);
                }
                $nom = $fichier->getClientOriginalName();
            }
        } catch (ReleveIllisible $e) {
            $this->addError($this->source === 'collage' ? 'collage' : 'fichier', $e->getMessage());

            return;
        }

        if ($lecture->lignes === [] && ($lecture->debits === [] || ! auth()->user()->can(Permission::DepensesGerer->value))) {
            $this->addError($this->source === 'collage' ? 'collage' : 'fichier', __('rapprochement.errors.no_credit', [
                'lues' => $lecture->lignesLues, 'debits' => $lecture->ignoreesDebit, 'autres' => $lecture->ignoreesCompte,
            ]));

            return;
        }

        $releve = $rapprochement->importer($lecture, $nom, $format);
        $this->reset('fichier', 'collage');
        session()->flash('toast', ['type' => 'success', 'title' => __('rapprochement.import.done'),
            'message' => trans_choice('rapprochement.import.done_detail', count($lecture->lignes), ['count' => count($lecture->lignes)])
                .' · '.trans_choice('rapprochement.kpi.ignored_parts.debits', count($lecture->debits), ['count' => count($lecture->debits)])]);

        $this->redirectRoute('rapprochement.show', $releve, navigate: false);
    }

    public function render(): View
    {
        return view('livewire.rapprochement.rapprochement-index', [
            'prefixe' => config('citywork.compte_client_prefixe'),
        ]);
    }
}
