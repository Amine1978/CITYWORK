<?php

namespace App\Livewire\Tresorerie;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\PaiementEnLigne;
use App\Services\PaiementsEnLigne;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Suivi des paiements en ligne : état, frais, anomalies, vérification auprès du prestataire.
 */
#[Title('Paiements en ligne')]
class PaiementsIndex extends Component
{
    use Toasts, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $statut = '';

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'statut'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, PaiementEnLigne>
     */
    #[Computed]
    public function paiements(): LengthAwarePaginator
    {
        return PaiementEnLigne::query()
            ->with(['client:id,raison_sociale', 'facture:id,numero,nature', 'avis:id,numero'])
            ->when(array_key_exists($this->statut, __('paiements.statuts')), fn (Builder $q) => $q->where('statut', $this->statut))
            ->when($this->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('client', fn ($c) => $c->search($this->search))
                ->orWhere('reference_prestataire', 'like', '%'.$this->search.'%')
                ->orWhereHas('facture', fn ($f) => $f->where('numero', 'like', '%'.$this->search.'%'))))
            ->latest('id')->paginate(25);
    }

    /**
     * @return array{encaisse: Money, frais: Money, attente: int, verifier: int}
     */
    #[Computed]
    public function stats(): array
    {
        $mois = PaiementEnLigne::query()->whereIn('statut', [PaiementEnLigne::PAYE, PaiementEnLigne::A_VERIFIER])
            ->where('paye_le', '>=', now()->startOfMonth())
            ->selectRaw('coalesce(sum(montant), 0) as m, coalesce(sum(frais), 0) as f')->first();

        return [
            'encaisse' => Money::ofMillimes((int) ($mois->m ?? 0)),
            'frais' => Money::ofMillimes((int) ($mois->f ?? 0)),
            'attente' => PaiementEnLigne::query()->where('statut', PaiementEnLigne::EN_ATTENTE)->count(),
            'verifier' => PaiementEnLigne::query()->where('statut', PaiementEnLigne::A_VERIFIER)->count(),
        ];
    }

    public function verifier(int $id, PaiementsEnLigne $service): void
    {
        abort_unless(auth()->user()?->can(Permission::ReglementsGerer->value), 403);
        $paiement = PaiementEnLigne::query()->findOrFail($id);
        try {
            $paiement = $service->confirmer($paiement);
        } catch (\Throwable $e) {
            report($e);
            $this->toast('error', __('paiements.errors.provider'));

            return;
        }
        unset($this->paiements, $this->stats);
        $this->toast('success', __('paiements.checked'), __('paiements.statuts.'.$paiement->statut));
    }

    public function render(PaiementsEnLigne $service): View
    {
        $nom = $service->nomPrestataire();

        return view('livewire.tresorerie.paiements-index', [
            'actif' => $service->actif(),
            'prestataire' => $nom,
            'pret' => $service->prestataire($nom)->pret(),
            'peutVerifier' => (bool) auth()->user()?->can(Permission::ReglementsGerer->value),
        ]);
    }
}
