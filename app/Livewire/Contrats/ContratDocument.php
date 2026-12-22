<?php

namespace App\Livewire\Contrats;

use App\Models\Contrat;
use App\Support\Actes;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Aperçu du contrat à signer ou de l'attestation de domiciliation, avec impression,
 * PDF et Word. Le texte vient des modèles resources/views/documents/actes.
 */
class ContratDocument extends Component
{
    public Contrat $contrat;

    public string $type = 'contrat';

    public function mount(Contrat $contrat, string $type): void
    {
        $this->authorize($type === 'attestation' ? 'attestation' : 'document', $contrat);
        $this->contrat = $contrat;
        $this->type = $type;
    }

    public function render(): View
    {
        $this->contrat->loadMissing(['client', 'formule', 'bureau']);
        $acte = $this->type === 'attestation' ? Actes::attestation($this->contrat) : Actes::contrat($this->contrat);
        $user = auth()->user();

        return view('livewire.contrats.contrat-document', [
            'acte' => $acte,
            'onglets' => array_filter([
                'contrat' => $user->can('document', $this->contrat) ? __('actes.contrat.label') : null,
                'attestation' => $user->can('attestation', $this->contrat) ? __('actes.attestation.label') : null,
            ]),
            'telechargements' => [
                'pdf' => route('contrats.download', ['contrat' => $this->contrat->id, 'type' => $this->type, 'format' => 'pdf']),
                'docx' => route('contrats.download', ['contrat' => $this->contrat->id, 'type' => $this->type, 'format' => 'docx']),
            ],
        ])->title($acte['title'].' · '.$this->contrat->client->raison_sociale);
    }
}
