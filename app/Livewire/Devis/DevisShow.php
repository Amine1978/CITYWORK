<?php

namespace App\Livewire\Devis;

use App\Actions\Facturation\ConvertirDevis;
use App\Actions\Facturation\SupprimerDevis;
use App\Enums\ModeleFacture;
use App\Livewire\Concerns\Toasts;
use App\Models\Devis;
use App\Support\Documents;
use DomainException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class DevisShow extends Component
{
    use Toasts;

    public Devis $devis;

    #[Url(except: '')]
    public string $modele = '';

    public bool $showConvertModal = false;

    public bool $showDeleteModal = false;

    public function mount(Devis $devis): void
    {
        $this->authorize('view', $devis);
        $this->devis = $devis;
    }

    public function convert(ConvertirDevis $action): void
    {
        $this->authorize('convert', $this->devis);

        try {
            $facture = $action->handle($this->devis);
        } catch (DomainException $e) {
            $this->showConvertModal = false;
            $this->devis->refresh();
            $this->toast('error', $e->getMessage());

            return;
        }

        session()->flash('toast', ['type' => 'success', 'title' => __($facture->estMemoire() ? 'devis.converted_memoire' : 'devis.converted', ['facture' => $facture->numero, 'numero' => $this->devis->numero])]);
        $this->redirectRoute('factures.show', $facture);
    }

    public function delete(SupprimerDevis $action): void
    {
        $this->authorize('delete', $this->devis);

        try {
            $action->handle($this->devis);
        } catch (DomainException $e) {
            $this->showDeleteModal = false;
            $this->toast('error', $e->getMessage());

            return;
        }

        session()->flash('toast', ['type' => 'success', 'title' => __('devis.deleted', ['numero' => $this->devis->numero])]);
        $this->redirectRoute('devis.index');
    }

    public function render(): View
    {
        $this->devis->loadMissing(['client', 'prospect', 'lignes', 'facture:id,devis_id,numero']);
        $modele = ModeleFacture::tryFrom($this->modele);

        return view('livewire.devis.devis-show', [
            'doc' => Documents::devis($this->devis, $modele),
            'telechargements' => [
                'pdf' => route('devis.download', ['devis' => $this->devis->id, 'format' => 'pdf'] + ($modele ? ['modele' => $modele->value] : [])),
                'docx' => route('devis.download', ['devis' => $this->devis->id, 'format' => 'docx'] + ($modele ? ['modele' => $modele->value] : [])),
            ],
            'modeleCourant' => $modele ?? ModeleFacture::parDefaut(),
            'etat' => $this->devis->etat(),
            'canConvert' => auth()->user()->can('convert', $this->devis),
            'canDelete' => auth()->user()->can('delete', $this->devis),
        ])->title($this->devis->numero);
    }
}
