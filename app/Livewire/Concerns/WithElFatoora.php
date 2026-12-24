<?php

namespace App\Livewire\Concerns;

use App\Enums\Permission;
use App\Enums\StatutElFatoora;
use App\Models\FactureElectronique;
use App\Services\ElFatoora\ElFatoora;
use DomainException;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Actions El Fatoora communes à la fiche facture et à la page de suivi : envoyer (ou renvoyer
 * après correction), consulter TTN, importer le XML signé avec la clé USB.
 */
trait WithElFatoora
{
    /** @var TemporaryUploadedFile|UploadedFile|null */
    public $xmlSigne = null;

    public ?int $importPieceId = null;

    public bool $showImportModal = false;

    private function pieceElectronique(int $id): FactureElectronique
    {
        $this->authorize(Permission::ElFatooraEnvoyer->value);

        return FactureElectronique::query()->with(['facture', 'avoir'])->findOrFail($id);
    }

    public function envoyerTtn(int $id, ElFatoora $elfatoora): void
    {
        $piece = $elfatoora->envoyer($this->pieceElectronique($id));
        $this->notifierElFatoora($piece);
    }

    public function consulterTtn(int $id, ElFatoora $elfatoora): void
    {
        $piece = $elfatoora->consulter($this->pieceElectronique($id));
        $this->notifierElFatoora($piece);
    }

    public function ouvrirImport(int $id): void
    {
        $this->importPieceId = $this->pieceElectronique($id)->id;
        $this->xmlSigne = null;
        $this->resetErrorBag('xmlSigne');
        $this->showImportModal = true;
    }

    public function importerSigne(ElFatoora $elfatoora): void
    {
        $piece = $this->pieceElectronique((int) $this->importPieceId);
        $this->validate(['xmlSigne' => ['required', 'file', 'max:5120', 'mimetypes:application/xml,text/xml,text/plain']], [], ['xmlSigne' => __('elfatoora.import.file')]);

        try {
            $piece = $elfatoora->importerSigne($piece, (string) $this->xmlSigne->get());
        } catch (DomainException $e) {
            $this->addError('xmlSigne', $e->getMessage());

            return;
        }
        $this->showImportModal = false;
        $this->xmlSigne = null;
        $this->notifierElFatoora($piece);
    }

    private function notifierElFatoora(FactureElectronique $piece): void
    {
        $titre = __('elfatoora.toast.'.$piece->statut->value, ['numero' => $piece->numero]);
        $texte = $piece->statut === StatutElFatoora::Validee
            ? __('elfatoora.toast.reference', ['reference' => $piece->reference_ttn])
            : implode(' ', array_slice($piece->erreurs ?? [], 0, 2));
        $this->toast(match ($piece->statut->color()) {
            'success' => 'success', 'danger' => 'error', 'warning' => 'warning', default => 'info',
        }, $titre, $texte);
    }
}
