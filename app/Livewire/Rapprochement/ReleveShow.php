<?php

namespace App\Livewire\Rapprochement;

use App\Enums\Permission;
use App\Enums\StatutLigneReleve;
use App\Livewire\Concerns\Toasts;
use App\Models\ReleveImporte;
use App\Models\ReleveLigne;
use App\Services\Rapprochement\Rapprochement;
use App\Services\Rapprochement\Suggestion;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Lignes d'un relevé importé : propositions, choix de la facture, validation.
 *
 * @property-read ReleveLigne|null $choixLigne
 */
class ReleveShow extends Component
{
    use Toasts, WithPagination;

    public ReleveImporte $releve;

    /** a_traiter, traitees, toutes */
    #[Url(except: 'toutes')]
    public string $vue = 'toutes';

    public ?int $choixLigneId = null;

    public bool $showChoix = false;

    public string $choixRecherche = '';

    public function mount(ReleveImporte $releve): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        $this->releve = $releve;
    }

    public function updatingVue(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, ReleveLigne>
     */
    #[Computed]
    public function lignes(): LengthAwarePaginator
    {
        return $this->releve->lignes()
            ->with(['facture:id,numero,client_id,net,montant_regle,montant_credite,statut,echeance', 'facture.client:id,raison_sociale,compte_comptable', 'reglement:id,rapproche_le,numero'])
            ->when($this->vue === 'a_traiter', fn ($q) => $q->where('statut', StatutLigneReleve::ATraiter->value))
            ->when($this->vue === 'traitees', fn ($q) => $q->where('statut', '!=', StatutLigneReleve::ATraiter->value))
            ->paginate(30);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function compteurs(): array
    {
        return $this->releve->compteurs();
    }

    #[Computed]
    public function choixLigne(): ?ReleveLigne
    {
        return $this->choixLigneId ? $this->releve->lignes()->find($this->choixLigneId) : null;
    }

    /**
     * Factures possibles pour la ligne en cours de choix, avec leur score.
     *
     * @return Collection<int, Suggestion>
     */
    #[Computed]
    public function candidats(): Collection
    {
        $ligne = $this->choixLigne;
        if ($ligne === null) {
            return collect();
        }
        $terme = mb_strtolower(trim($this->choixRecherche));

        return app(Rapprochement::class)->candidats($ligne)
            ->when($terme !== '', fn (Collection $c) => $c->filter(fn (Suggestion $s) => str_contains(mb_strtolower($s->facture->numero.' '.$s->facture->client->raison_sociale.' '.$s->facture->client->compte_comptable), $terme)))
            ->take(30)
            ->values();
    }

    private function rafraichir(): void
    {
        unset($this->lignes, $this->compteurs, $this->candidats, $this->choixLigne);
    }

    private function ligne(int $id): ReleveLigne
    {
        return $this->releve->lignes()->findOrFail($id);
    }

    public function valider(int $id, Rapprochement $rapprochement): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        $ligne = $this->ligne($id);
        try {
            $reglement = $rapprochement->valider($ligne);
        } catch (DomainException $e) {
            $this->toast('error', __('rapprochement.errors.title'), $e->getMessage());

            return;
        }
        $this->rafraichir();
        $this->toast('success', __('rapprochement.validated', ['numero' => $reglement->facture->numero]), $reglement->montant->format());
    }

    public function validerTout(Rapprochement $rapprochement): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        $r = $rapprochement->validerSuggestions($this->releve);
        $this->rafraichir();
        $this->toast($r['echecs'] > 0 ? 'warning' : 'success',
            trans_choice('rapprochement.validated_many', $r['validees'], ['count' => $r['validees']]),
            $r['echecs'] > 0 ? trans_choice('rapprochement.validated_failures', $r['echecs'], ['count' => $r['echecs']]) : '');
    }

    public function ouvrirChoix(int $id): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        $this->choixLigneId = $this->ligne($id)->id;
        $this->choixRecherche = '';
        $this->rafraichir();
        $this->showChoix = true;
    }

    public function choisir(int $factureId, Rapprochement $rapprochement): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        $ligne = $this->choixLigne;
        if ($ligne === null) {
            return;
        }
        try {
            $rapprochement->choisir($ligne, $factureId);
        } catch (DomainException $e) {
            $this->toast('error', __('rapprochement.errors.title'), $e->getMessage());

            return;
        }
        $this->showChoix = false;
        $this->choixLigneId = null;
        $this->rafraichir();
        $this->toast('info', __('rapprochement.chosen'));
    }

    public function retirerChoix(Rapprochement $rapprochement): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        if ($ligne = $this->choixLigne) {
            $rapprochement->choisir($ligne, null);
        }
        $this->showChoix = false;
        $this->choixLigneId = null;
        $this->rafraichir();
    }

    public function ignorer(int $id, Rapprochement $rapprochement): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        try {
            $rapprochement->ignorer($this->ligne($id));
        } catch (DomainException $e) {
            $this->toast('error', __('rapprochement.errors.title'), $e->getMessage());

            return;
        }
        $this->rafraichir();
    }

    public function retablir(int $id, Rapprochement $rapprochement): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        try {
            $rapprochement->retablir($this->ligne($id));
        } catch (DomainException $e) {
            $this->toast('error', __('rapprochement.errors.title'), $e->getMessage());

            return;
        }
        $this->rafraichir();
    }

    public function render(): View
    {
        $suggestions = $this->releve->lignes()->where('statut', StatutLigneReleve::ATraiter->value)->whereNotNull('facture_id')->count();

        return view('livewire.rapprochement.releve-show', [
            'suggestions' => $suggestions,
            'voitDebits' => auth()->user()->can(Permission::DepensesGerer->value) && $this->releve->debits()->exists(),
            'resteATraiter' => app(Rapprochement::class)->resteATraiter($this->releve),
            'seuil' => Rapprochement::SEUIL,
        ])->title(__('rapprochement.show_title', ['fichier' => $this->releve->fichier]));
    }
}
