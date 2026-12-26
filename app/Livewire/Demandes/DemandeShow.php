<?php

namespace App\Livewire\Demandes;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Demande;
use App\Models\Service;
use App\Models\User;
use App\Services\Demandes;
use App\Support\Money;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Fiche d'une demande : échanges avec le client, notes internes, prise en charge,
 * résolution avec intervention facturable, fermeture.
 */
class DemandeShow extends Component
{
    use Toasts;

    public Demande $demande;

    public string $reponse = '';

    public bool $interne = false;

    public bool $attenteClient = false;

    public string $assigneeId = '';

    // Résolution.
    public bool $showResoudre = false;

    public string $messageResolution = '';

    public bool $facturer = false;

    public string $serviceId = '';

    public int|string $quantite = 1;

    public string $prix = '';

    public function mount(Demande $demande): void
    {
        $this->authorize('view', $demande);
        $this->demande = $demande;
        $this->assigneeId = (string) ($demande->assignee_id ?? '');
    }

    public function prendreEnCharge(Demandes $demandes): void
    {
        $this->authorize('traiter', $this->demande);
        $this->validate(['assigneeId' => ['nullable', 'integer', Rule::in($this->equipe()->pluck('id')->all())]]);
        try {
            $demandes->prendreEnCharge($this->demande, filled($this->assigneeId) ? (int) $this->assigneeId : null);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->assigneeId = (string) $this->demande->assignee_id;
        $this->toast('success', __('demandes.prise_title'));
    }

    public function repondre(Demandes $demandes): void
    {
        $this->authorize('traiter', $this->demande);
        $this->validate(['reponse' => ['required', 'string', 'max:5000']], [], ['reponse' => __('demandes.repondre.label')]);
        try {
            $demandes->repondre($this->demande, trim($this->reponse), $this->interne, ! $this->interne && $this->attenteClient);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->toast('success', $this->interne ? __('demandes.repondre.note_ajoutee') : __('demandes.repondre.envoye'));
        $this->reset('reponse', 'interne', 'attenteClient');
    }

    public function ouvrirResolution(): void
    {
        $this->authorize('traiter', $this->demande);
        $this->messageResolution = __('demandes.resoudre.message_defaut');
        $service = $this->demande->categorie->service;
        $this->serviceId = (string) ($service->id ?? '');
        $this->facturer = false;
        $this->quantite = 1;
        $this->prix = '';
        $this->resetErrorBag();
        $this->showResoudre = true;
    }

    public function resoudre(Demandes $demandes): void
    {
        $this->authorize('traiter', $this->demande);
        if ($this->facturer && ! $this->peutFacturer()) {
            abort(403);
        }
        $this->validate([
            'messageResolution' => ['required', 'string', 'max:5000'],
            'serviceId' => [Rule::requiredIf($this->facturer), 'nullable', 'integer', Rule::exists('services', 'id')],
            'quantite' => [Rule::requiredIf($this->facturer), 'integer', 'min:1', 'max:999'],
            'prix' => ['nullable', 'string', 'max:20'],
        ], [], [
            'messageResolution' => __('demandes.resoudre.message'), 'serviceId' => __('demandes.resoudre.service'),
            'quantite' => __('demandes.resoudre.quantite'), 'prix' => __('demandes.resoudre.prix'),
        ]);
        $prix = null;
        if ($this->facturer && trim($this->prix) !== '') {
            $prix = Money::tryParse($this->prix);
            if ($prix === null || $prix->isNegative()) {
                $this->addError('prix', __('validation.numeric', ['attribute' => __('demandes.resoudre.prix')]));

                return;
            }
        }

        try {
            $demandes->resoudre(
                $this->demande, trim($this->messageResolution),
                $this->facturer ? Service::query()->findOrFail((int) $this->serviceId) : null,
                (int) $this->quantite, $prix,
            );
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->showResoudre = false;
        $this->toast('success', __('demandes.resoudre.done'), __('demandes.resoudre.done_text'));
    }

    public function fermer(Demandes $demandes): void
    {
        $this->authorize('traiter', $this->demande);
        $demandes->fermer($this->demande);
        $this->toast('success', __('demandes.fermee_title'));
    }

    private function peutFacturer(): bool
    {
        return auth()->user()?->can(Permission::ConsommationsSaisir->value) ?? false;
    }

    /**
     * Personnel qui peut traiter les demandes.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function equipe(): Collection
    {
        return User::permission(Permission::DemandesGerer->value)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    public function render(): View
    {
        $this->demande->load(['client:id,raison_sociale,compte_comptable,email,telephone', 'categorie.service', 'assignee:id,name', 'consommation', 'messages.auteur:id,name']);

        return view('livewire.demandes.demande-show', [
            'services' => $this->showResoudre ? Service::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'unite', 'prix_unitaire']) : collect(),
            'canServices' => auth()->user()?->can(Permission::ServicesVoir->value) ?? false,
            'canFacturer' => $this->peutFacturer(),
        ])->title($this->demande->reference().' · '.$this->demande->titre);
    }
}
