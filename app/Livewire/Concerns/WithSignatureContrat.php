<?php

namespace App\Livewire\Concerns;

use App\Models\Contrat;
use App\Models\SignatureContrat;
use App\Services\SignaturesContrats;
use DomainException;
use Livewire\Attributes\Computed;

/**
 * Actions de signature électronique d'un contrat (envoi, nouveau lien, annulation), avec
 * la fenêtre d'envoi. Le composant doit utiliser le trait Toasts.
 */
trait WithSignatureContrat
{
    public ?int $signatureContratId = null;

    public bool $showSignatureModal = false;

    public string $signatureEmail = '';

    abstract protected function afterSignature(): void;

    public function preparerSignature(int $contratId): void
    {
        $contrat = Contrat::query()->with('client')->findOrFail($contratId);
        $this->authorize('signer', $contrat);
        $this->signatureContratId = $contrat->id;
        $this->signatureEmail = (string) $contrat->client->email;
        $this->resetErrorBag('signatureEmail');
        unset($this->contratASigner);
        $this->showSignatureModal = true;
    }

    #[Computed]
    public function contratASigner(): ?Contrat
    {
        return $this->signatureContratId ? Contrat::query()->with(['client:id,raison_sociale', 'formule'])->find($this->signatureContratId) : null;
    }

    public function envoyerSignature(SignaturesContrats $service): void
    {
        $contrat = Contrat::query()->findOrFail((int) $this->signatureContratId);
        $this->authorize('signer', $contrat);
        $this->validate(['signatureEmail' => ['required', 'email', 'max:190']], [], ['signatureEmail' => __('signatures.send_email')]);
        try {
            $service->envoyer($contrat, $this->signatureEmail);
        } catch (DomainException $e) {
            $this->addError('signatureEmail', $e->getMessage());

            return;
        }
        $this->showSignatureModal = false;
        $this->toast('success', __('signatures.sent'), __('signatures.sent_text', ['email' => $this->signatureEmail]));
        $this->afterSignature();
    }

    public function relancerSignature(int $signatureId, SignaturesContrats $service): void
    {
        $signature = SignatureContrat::query()->with('contrat')->findOrFail($signatureId);
        $this->authorize('signer', $signature->contrat);
        try {
            $service->relancer($signature);
        } catch (DomainException $e) {
            $this->toast('error', __('signatures.errors.title'), $e->getMessage());

            return;
        }
        $this->toast('success', __('signatures.reminded'), __('signatures.sent_text', ['email' => $signature->email]));
        $this->afterSignature();
    }

    public function annulerSignature(int $signatureId, SignaturesContrats $service): void
    {
        $signature = SignatureContrat::query()->with('contrat')->findOrFail($signatureId);
        $this->authorize('signer', $signature->contrat);
        try {
            $service->annuler($signature);
        } catch (DomainException $e) {
            $this->toast('error', __('signatures.errors.title'), $e->getMessage());

            return;
        }
        $this->toast('success', __('signatures.cancelled'));
        $this->afterSignature();
    }
}
