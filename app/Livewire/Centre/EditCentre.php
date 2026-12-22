<?php

namespace App\Livewire\Centre;

use App\Livewire\Forms\CentreForm;
use App\Models\Centre;
use App\Services\Messagerie;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Fiche du centre')]
class EditCentre extends Component
{
    public CentreForm $form;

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

    public function render(): View
    {
        return view('livewire.centre.edit-centre', ['mail' => app(Messagerie::class)->configuration()]);
    }
}
