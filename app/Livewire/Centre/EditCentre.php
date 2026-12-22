<?php

namespace App\Livewire\Centre;

use App\Livewire\Forms\CentreForm;
use App\Models\Centre;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Fiche du centre')]
class EditCentre extends Component
{
    public CentreForm $form;

    public function mount(): void
    {
        $centre = Centre::current()->load('filiales');
        $this->authorize('update', $centre);
        $this->form->fill($centre);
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
        return view('livewire.centre.edit-centre');
    }
}
