<?php

namespace App\Livewire\Depenses;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Depense;
use App\Models\DepensePaiement;
use App\Services\Depenses\Depenses;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Fiche d'une dépense : montants, paiements, justificatifs.
 */
class DepenseShow extends Component
{
    use Toasts, WithFileUploads;

    public Depense $depense;

    /** @var array<int, UploadedFile> */
    public array $fichiers = [];

    public bool $showDebit = false;

    public ?int $paiementId = null;

    public string $debiteLe = '';

    public function mount(Depense $depense): void
    {
        $this->authorize(Permission::DepensesVoir->value);
        $this->depense = $depense;
    }

    #[On('depenses-changees')]
    public function rafraichir(): void
    {
        $this->depense->refresh();
    }

    public function confirmer(Depenses $depenses): void
    {
        $this->executer(fn () => $depenses->confirmer($this->depense), __('depenses.confirmed'));
    }

    public function supprimerPaiement(int $id, Depenses $depenses): void
    {
        $this->executer(fn () => $depenses->supprimerPaiement($this->paiement($id)), __('depenses.payment.deleted'));
    }

    public function ouvrirDebit(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->paiementId = $this->paiement($id)->id;
        $this->debiteLe = today()->toDateString();
        $this->resetErrorBag();
        $this->showDebit = true;
    }

    public function marquerDebite(Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->validate(['debiteLe' => ['required', 'date_format:Y-m-d']], [], ['debiteLe' => __('depenses.payment.debited_on')]);
        try {
            $depenses->marquerDebite($this->paiement((int) $this->paiementId), CarbonImmutable::parse($this->debiteLe));
        } catch (DomainException $e) {
            $this->addError('debiteLe', $e->getMessage());

            return;
        }
        $this->showDebit = false;
        $this->toast('success', __('depenses.payment.debited'));
    }

    public function joindre(Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->validate([
            'fichiers' => ['required', 'array', 'max:10'],
            'fichiers.*' => ['file', 'max:'.Depenses::TAILLE_MAX_KO, 'extensions:'.implode(',', Depenses::TYPES_FICHIERS)],
        ], ['fichiers.*.extensions' => __('dossiers.errors.format')], ['fichiers' => __('depenses.fields.fichiers'), 'fichiers.*' => __('depenses.fields.fichiers')]);
        $this->executer(function () use ($depenses) {
            foreach ($this->fichiers as $f) {
                $depenses->joindre($this->depense, $f);
            }
        }, __('depenses.files.added'));
        $this->fichiers = [];
    }

    public function supprimerFichier(int $id, Depenses $depenses): void
    {
        $this->executer(fn () => $depenses->supprimerFichier($this->depense->fichiers()->findOrFail($id)), __('depenses.files.deleted'));
    }

    public function supprimer(Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        try {
            $depenses->supprimer($this->depense);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        session()->flash('toast', ['type' => 'success', 'title' => __('depenses.deleted'), 'message' => '']);
        $this->redirectRoute('depenses.index');
    }

    private function paiement(int $id): DepensePaiement
    {
        return $this->depense->paiements()->findOrFail($id);
    }

    private function executer(callable $action, string $succes): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        try {
            $action();
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->depense->refresh();
        $this->toast('success', $succes);
    }

    public function render(): View
    {
        $this->depense->load(['fournisseur', 'categorie', 'paiements', 'fichiers']);

        return view('livewire.depenses.depense-show', [
            'd' => $this->depense,
            'peutGerer' => auth()->user()->can(Permission::DepensesGerer->value),
        ])->title($this->depense->libelle);
    }
}
