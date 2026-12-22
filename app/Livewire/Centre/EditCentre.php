<?php

namespace App\Livewire\Centre;

use App\Livewire\Forms\CentreForm;
use App\Models\Centre;
use App\Services\Messagerie;
use App\Support\ImageSignature;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Title('Fiche du centre')]
class EditCentre extends Component
{
    use WithFileUploads;

    public CentreForm $form;

    /** Signature du représentant tracée (data URI PNG), envoyée par le pavé de signature. */
    public string $signatureTracee = '';

    /** @var TemporaryUploadedFile|null */
    public $signatureFichier = null;

    public string $testDestinataire = '';

    public function mount(): void
    {
        $centre = Centre::current()->load('filiales');
        $this->authorize('update', $centre);
        $this->form->fill($centre);
        $this->testDestinataire = (string) auth()->user()?->email;
    }

    /**
     * Envoie un e-mail de test immédiatement (hors file d'attente) pour vérifier le SMTP.
     */
    public function envoyerTest(Messagerie $messagerie): void
    {
        $this->authorize('update', Centre::current());
        $this->validate(['testDestinataire' => ['required', 'email:rfc', 'max:190']], [], ['testDestinataire' => __('messagerie.fields.destinataire')]);

        $cle = 'mail-test:'.auth()->id();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->dispatch('toast', type: 'warning', title: __('messagerie.failed_title'), message: __('messagerie.throttled'));

            return;
        }
        RateLimiter::hit($cle, 60);

        try {
            $messagerie->envoyerTest($this->testDestinataire, auth()->user());
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', title: __('messagerie.failed_title'), message: $e->getMessage());

            return;
        }

        $this->dispatch('toast', type: 'success', title: __('messagerie.sent_title'), message: __('messagerie.sent_text', ['email' => $this->testDestinataire]));
    }

    public function addInfo(): void
    {
        if (count($this->form->infos) < 30) {
            $this->form->infos[] = ['cle' => '', 'valeur' => ''];
        }
    }

    public function removeInfo(int $index): void
    {
        unset($this->form->infos[$index]);
        $this->form->infos = array_values($this->form->infos);
    }

    public function addFiliale(): void
    {
        if (count($this->form->filiales) < 30) {
            $this->form->filiales[] = ['id' => null, 'nom' => '', 'adresse' => '', 'telephone' => '', 'email' => ''];
        }
    }

    public function removeFiliale(int $index): void
    {
        unset($this->form->filiales[$index]);
        $this->form->filiales = array_values($this->form->filiales);
    }

    public function save(): void
    {
        $centre = Centre::current();
        $this->authorize('update', $centre);

        $this->form->save($centre);
        $this->form->fill($centre->refresh()->load('filiales'));

        $this->dispatch('toast', type: 'success', title: __('centre.saved_title'), message: __('centre.saved_text'));
    }

    /**
     * Enregistre la signature du représentant (tracée ou téléversée), réencodée en PNG transparent.
     */
    public function enregistrerSignature(): void
    {
        $centre = Centre::current();
        $this->authorize('update', $centre);
        try {
            if ($this->signatureFichier !== null) {
                $this->validate(['signatureFichier' => ['image', 'mimes:png,jpg,jpeg', 'max:2048']], [], ['signatureFichier' => __('signatures.centre.title')]);
                $png = ImageSignature::normaliser((string) file_get_contents($this->signatureFichier->getRealPath()), true);
            } else {
                $png = ImageSignature::depuisDataUri($this->signatureTracee);
            }
        } catch (InvalidArgumentException $e) {
            $this->addError('signatureTracee', $e->getMessage());

            return;
        }

        $chemin = 'centre/signature-representant.png';
        Storage::disk('local')->put($chemin, $png);
        $centre->update(['signature_representant' => $chemin]);
        activity('parametres')->performedOn($centre)->log('Signature du représentant enregistrée');
        $this->reset(['signatureTracee', 'signatureFichier']);
        $this->resetErrorBag('signatureTracee');
        $this->dispatch('signature-enregistree');
        $this->dispatch('toast', type: 'success', title: __('signatures.centre.saved'));
    }

    public function updatedSignatureFichier(): void
    {
        $this->enregistrerSignature();
    }

    public function retirerSignature(): void
    {
        $centre = Centre::current();
        $this->authorize('update', $centre);
        if ($centre->signature_representant) {
            Storage::disk('local')->delete($centre->signature_representant);
        }
        $centre->update(['signature_representant' => null]);
        activity('parametres')->performedOn($centre)->log('Signature du représentant retirée');
        $this->dispatch('toast', type: 'success', title: __('signatures.centre.removed'));
    }

    public function render(): View
    {
        $chemin = Centre::current()->signature_representant;

        return view('livewire.centre.edit-centre', [
            'mail' => app(Messagerie::class)->configuration(),
            'signatureCentre' => $chemin && Storage::disk('local')->exists($chemin) ? ImageSignature::dataUri((string) Storage::disk('local')->get($chemin)) : null,
        ]);
    }
}
