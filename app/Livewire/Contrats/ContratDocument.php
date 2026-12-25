<?php

namespace App\Livewire\Contrats;

use App\Models\Contrat;
use App\Support\Actes;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Aperçu du contrat à signer, de l'attestation de domiciliation ou du contrat de résiliation, avec impression,
 * PDF et Word. Le texte vient des modèles resources/views/documents/actes.
 */
class ContratDocument extends Component
{
    public Contrat $contrat;

    public string $type = 'contrat';

    public function mount(Contrat $contrat, string $type): void
    {
        $this->authorize(self::droit($type), $contrat);
        $this->contrat = $contrat;
        $this->type = $type;
    }

    /** Droit (ContratPolicy) qui ouvre chaque document du contrat. */
    public static function droit(string $type): string
    {
        return match ($type) {
            'attestation' => 'attestation',
            'resiliation' => 'resiliation',
            default => 'document',
        };
    }

    public function render(): View
    {
        $this->contrat->loadMissing(['client', 'formule', 'bureau']);
        $acte = Actes::pour($this->contrat, $this->type);
        $user = auth()->user();

        return view('livewire.contrats.contrat-document', [
            'acte' => $acte,
            'onglets' => array_filter([
                'contrat' => $user->can('document', $this->contrat) ? __('actes.contrat.label') : null,
                'attestation' => $user->can('attestation', $this->contrat) ? __('actes.attestation.label') : null,
                'resiliation' => $user->can('resiliation', $this->contrat) ? __('actes.resiliation.label') : null,
            ]),
            'telechargements' => [
                'pdf' => route('contrats.download', ['contrat' => $this->contrat->id, 'type' => $this->type, 'format' => 'pdf']),
                'docx' => route('contrats.download', ['contrat' => $this->contrat->id, 'type' => $this->type, 'format' => 'docx']),
            ],
        ])->title($acte['title'].' · '.$this->contrat->client->raison_sociale);
    }
}
