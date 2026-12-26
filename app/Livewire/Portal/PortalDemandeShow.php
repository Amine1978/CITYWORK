<?php

namespace App\Livewire\Portal;

use App\Livewire\Concerns\Toasts;
use App\Models\Demande;
use App\Services\Demandes;
use DomainException;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Portail client : suivi d'une demande, message, confirmation notée ou réouverture.
 */
class PortalDemandeShow extends Component
{
    use Toasts;

    public Demande $demande;

    public string $message = '';

    public int $note = 0;

    public string $commentaire = '';

    public bool $showRouvrir = false;

    public string $motif = '';

    public function mount(Demande $demande): void
    {
        // Le scope du portail ne trouve que les demandes du client ; la policy le confirme.
        $this->authorize('repondreClient', $demande);
        $this->demande = $demande;
    }

    public function envoyer(Demandes $demandes): void
    {
        $this->authorize('repondreClient', $this->demande);
        $this->validate(['message' => ['required', 'string', 'max:5000']], [], ['message' => __('demandes.portal.message')]);
        try {
            $demandes->messageClient($this->demande, trim($this->message));
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->reset('message');
        $this->toast('success', __('demandes.portal.message_envoye'));
    }

    public function confirmer(Demandes $demandes): void
    {
        $this->authorize('repondreClient', $this->demande);
        $this->validate(['note' => ['integer', 'between:0,5'], 'commentaire' => ['nullable', 'string', 'max:500']]);
        try {
            $demandes->confirmer($this->demande, $this->note > 0 ? $this->note : null, filled($this->commentaire) ? trim($this->commentaire) : null);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->toast('success', __('demandes.portal.merci'));
    }

    public function rouvrir(Demandes $demandes): void
    {
        $this->authorize('repondreClient', $this->demande);
        $this->validate(['motif' => ['required', 'string', 'max:2000']], [], ['motif' => __('demandes.portal.motif')]);
        try {
            $demandes->rouvrir($this->demande, trim($this->motif));
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->reset('motif', 'showRouvrir');
        $this->toast('success', __('demandes.portal.rouverte'), __('demandes.portal.rouverte_text'));
    }

    public function render(): View
    {
        $this->demande->load(['categorie:id,nom', 'messages' => fn ($q) => $q->where('interne', false)]);

        return view('livewire.portal.portal-demande-show')
            ->layout('components.layouts.portal')->title($this->demande->reference().' · '.$this->demande->titre);
    }
}
