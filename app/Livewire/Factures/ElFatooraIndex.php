<?php

namespace App\Livewire\Factures;

use App\Enums\Permission;
use App\Enums\StatutElFatoora;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithElFatoora;
use App\Models\Centre;
use App\Models\Facture;
use App\Models\FactureElectronique;
use App\Services\ElFatoora\ElFatoora;
use App\Services\ElFatoora\Identifiant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

/**
 * Suivi El Fatoora : configuration (mode, matricule, certificat), compteurs par statut et
 * liste des factures et avoirs transmis à TTN.
 *
 * @property-read LengthAwarePaginator<int, FactureElectronique> $pieces
 */
class ElFatooraIndex extends Component
{
    use Toasts, WithElFatoora, WithFileUploads, WithPagination;

    #[Url(except: '')]
    public string $statut = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Facture::class);
    }

    public function updatedStatut(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function traiter(): void
    {
        $this->authorize(Permission::ElFatooraEnvoyer->value);
        Artisan::call('citywork:elfatoora');
        unset($this->pieces);
        $this->toast('success', trim(Artisan::output()));
    }

    /**
     * @return LengthAwarePaginator<int, FactureElectronique>
     */
    #[Computed]
    public function pieces(): LengthAwarePaginator
    {
        $q = trim($this->search);

        return FactureElectronique::query()
            ->with(['facture:id,numero,date,net,client_id', 'facture.client:id,raison_sociale,compte_comptable', 'avoir:id,numero,date,net,facture_id', 'avoir.facture:id,client_id', 'avoir.facture.client:id,raison_sociale,compte_comptable'])
            ->when(StatutElFatoora::tryFrom($this->statut), fn ($b, $s) => $b->where('statut', $s))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('numero', 'like', "%{$q}%")
                ->orWhere('reference_ttn', 'like', "%{$q}%")
                ->orWhereHas('facture.client', fn ($c) => $c->where('raison_sociale', 'like', "%{$q}%"))
                ->orWhereHas('avoir.facture.client', fn ($c) => $c->where('raison_sociale', 'like', "%{$q}%"))))
            ->latest('id')
            ->paginate(20);
    }

    public function render(ElFatoora $elfatoora): View
    {
        /** @var array<string, int> $compteurs */
        $compteurs = FactureElectronique::query()->selectRaw('statut, count(*) as n')->groupBy('statut')->pluck('n', 'statut')->all();

        return view('livewire.factures.elfatoora-index', [
            'compteurs' => $compteurs,
            'config' => $this->configuration($elfatoora),
            'canTtn' => auth()->user()->can(Permission::ElFatooraEnvoyer->value),
        ])->title(__('elfatoora.title'));
    }

    /**
     * @return array{actif: bool, mode: string, mf: ?string, mfValide: bool, certificat: array<string, mixed>|null, certificatErreur: ?string, soap: bool}
     */
    private function configuration(ElFatoora $elfatoora): array
    {
        $mf = Centre::current()->matricule_fiscal;
        $certificat = null;
        $erreur = null;
        try {
            $c = $elfatoora->certificat();
            $certificat = $c ? $c->infos() + ['simulation' => $c->simulation] : null;
        } catch (Throwable $e) {
            $erreur = $e->getMessage();
        }

        return [
            'actif' => $elfatoora->actif(),
            'mode' => $elfatoora->mode(),
            'mf' => $mf,
            'mfValide' => Identifiant::matricule($mf) !== null,
            'certificat' => $certificat,
            'certificatErreur' => $erreur,
            'soap' => extension_loaded('soap'),
        ];
    }
}
