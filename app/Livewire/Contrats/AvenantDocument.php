<?php

namespace App\Livewire\Contrats;

use App\Models\Avenant;
use App\Models\SignatureContrat;
use App\Support\Actes;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Aperçu d'un avenant (impression, PDF, Word) : le texte figé à l'envoi pour signature,
 * sinon le modèle en vigueur appliqué aux conditions de l'avenant.
 */
class AvenantDocument extends Component
{
    public Avenant $avenant;

    public function mount(Avenant $avenant): void
    {
        $this->authorize('view', $avenant);
        $this->avenant = $avenant;
    }

    public function render(): View
    {
        $this->avenant->loadMissing(['contrat.client', 'contrat.formule', 'derniereSignature']);
        $sig = $this->avenant->derniereSignature;
        $acte = $sig !== null && $sig->statut !== SignatureContrat::ANNULEE ? $sig->acte : Actes::avenant($this->avenant);

        return view('livewire.contrats.contrat-document', [
            'contrat' => $this->avenant->contrat,
            'type' => 'avenant',
            'acte' => $acte,
            'onglets' => [],
            'telechargements' => [
                'pdf' => route('avenants.download', ['avenant' => $this->avenant->id, 'format' => 'pdf']),
                'docx' => route('avenants.download', ['avenant' => $this->avenant->id, 'format' => 'docx']),
            ],
        ])->title($acte['title'].' · '.$this->avenant->contrat->client->raison_sociale);
    }
}
