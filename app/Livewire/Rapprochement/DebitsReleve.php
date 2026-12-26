<?php

namespace App\Livewire\Rapprochement;

use App\Enums\Permission;
use App\Enums\StatutLigneReleve;
use App\Livewire\Concerns\Toasts;
use App\Models\DepenseCategorie;
use App\Models\Fournisseur;
use App\Models\ReleveImporte;
use App\Models\ReleveLigne;
use App\Services\Rapprochement\Rapprochement;
use App\Services\Rapprochement\RapprochementDebits;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Débits d'un relevé : valider la dépense proposée, en choisir une autre ou la créer.
 */
class DebitsReleve extends Component
{
    use Toasts, WithPagination;

    #[Locked]
    public int $releveId;

    public ?int $ligneId = null;

    public bool $showChoix = false;

    public string $recherche = '';

    public bool $showCreation = false;

    public string $fournisseur_id = '';

    public string $categorie_id = '';

    public string $libelle = '';

    public string $taux = '1900';

    public bool $tva_deductible = true;

    public function mount(ReleveImporte $releve): void
    {
        $this->autoriser();
        $this->releveId = $releve->id;
    }

    /** Rapprocher un débit paie une dépense : les deux droits sont nécessaires. */
    private function autoriser(): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        $this->authorize(Permission::DepensesGerer->value);
    }

    private function releve(): ReleveImporte
    {
        return ReleveImporte::query()->findOrFail($this->releveId);
    }

    private function ligne(?int $id): ReleveLigne
    {
        return $this->releve()->debits()->findOrFail($id);
    }

    public function valider(int $id, RapprochementDebits $service): void
    {
        $this->executer(function () use ($id, $service) {
            $p = $service->valider($this->ligne($id));
            $this->toast('success', __('rapprochement.debits.validated'), $p->depense->libelle.' · '.$p->montant->format());
        });
    }

    public function ignorer(int $id, Rapprochement $service): void
    {
        $this->executer(fn () => $service->ignorer($this->ligne($id)));
    }

    public function retablir(int $id, Rapprochement $service): void
    {
        $this->executer(fn () => $service->retablir($this->ligne($id)));
    }

    public function ouvrirChoix(int $id): void
    {
        $this->autoriser();
        $this->ligneId = $this->ligne($id)->id;
        $this->recherche = '';
        $this->showChoix = true;
    }

    public function choisir(int $depenseId, RapprochementDebits $service): void
    {
        $this->executer(function () use ($depenseId, $service) {
            $service->choisir($this->ligne($this->ligneId), $depenseId);
            $this->showChoix = false;
        });
    }

    public function ouvrirCreation(int $id): void
    {
        $this->autoriser();
        $ligne = $this->ligne($id);
        $this->reset('fournisseur_id', 'categorie_id', 'taux', 'tva_deductible');
        $this->resetErrorBag();
        $this->ligneId = $ligne->id;
        $this->libelle = RapprochementDebits::libelle($ligne);
        if (RapprochementDebits::estFraisBancaire($ligne->libelle)) {
            $this->categorie_id = (string) DepenseCategorie::query()->actives()->where('compte', 'like', '627%')->value('id');
        }
        $this->showChoix = false;
        $this->showCreation = true;
    }

    public function updatedCategorieId(): void
    {
        $c = DepenseCategorie::query()->find((int) $this->categorie_id);
        if ($c !== null) {
            $this->tva_deductible = $c->tva_deductible;
            $this->taux = $c->tva_deductible ? '1900' : '0';
        }
    }

    public function creer(RapprochementDebits $service): void
    {
        $this->autoriser();
        $this->validate([
            'fournisseur_id' => ['nullable', Rule::exists('fournisseurs', 'id')],
            'categorie_id' => ['required', Rule::exists('depense_categories', 'id')],
            'libelle' => ['required', 'string', 'max:160'],
            'taux' => ['required', 'in:1900,1300,700,0'],
        ], [], __('depenses.fields'));
        $this->executer(function () use ($service) {
            $p = $service->creer($this->ligne($this->ligneId), [
                'fournisseur_id' => $this->fournisseur_id !== '' ? (int) $this->fournisseur_id : null, 'categorie_id' => (int) $this->categorie_id,
                'libelle' => trim($this->libelle), 'taux' => (int) $this->taux, 'tva_deductible' => $this->tva_deductible,
            ]);
            $this->showCreation = false;
            $this->toast('success', __('rapprochement.debits.created'), $p->montant->format());
        });
    }

    private function executer(callable $action): void
    {
        $this->autoriser();
        try {
            $action();
        } catch (DomainException $e) {
            $this->toast('error', __('rapprochement.errors.title'), $e->getMessage());
        }
    }

    public function render(RapprochementDebits $service): View
    {
        $releve = $this->releve();
        $ligne = $this->ligneId !== null && ($this->showChoix || $this->showCreation) ? $releve->debits()->find($this->ligneId) : null;
        $terme = mb_strtolower(trim($this->recherche));
        $candidats = $ligne !== null && $this->showChoix ? array_slice(array_filter($service->candidats($ligne),
            fn (array $c) => $terme === '' || str_contains(mb_strtolower($c['depense']->libelle.' '.$c['depense']->tiers().' '.$c['depense']->numero_piece), $terme)), 0, 30) : [];

        return view('livewire.rapprochement.debits-releve', [
            'lignes' => $releve->debits()->reorder()->orderByRaw('statut = ? desc', [StatutLigneReleve::ATraiter->value])->orderBy('position')
                ->with(['depense.fournisseur:id,nom', 'depensePaiement'])->paginate(20, pageName: 'debits'),
            'compteurs' => $releve->compteursDebits(),
            'reste' => $service->reste($releve),
            'ligne' => $ligne,
            'candidats' => $candidats,
            'categories' => $this->showCreation ? DepenseCategorie::query()->actives()->get(['id', 'nom']) : collect(),
            'fournisseurs' => $this->showCreation ? Fournisseur::query()->actifs()->get(['id', 'nom']) : collect(),
        ]);
    }
}
