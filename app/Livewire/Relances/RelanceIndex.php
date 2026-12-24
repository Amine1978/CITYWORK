<?php

namespace App\Livewire\Relances;

use App\Enums\Permission;
use App\Enums\StatutRelance;
use App\Livewire\Concerns\Toasts;
use App\Models\Facture;
use App\Models\Relance;
use App\Services\Relances;
use App\Support\Money;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Relances : factures en retard, aperçu modifiable et envoi, journal des envois.
 *
 * @property-read Facture|null $facture
 */
#[Title('Relances')]
class RelanceIndex extends Component
{
    use Toasts, WithPagination;

    /** retards ou journal */
    #[Url(except: 'retards')]
    public string $onglet = 'retards';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $factureId = null;

    public bool $showApercu = false;

    public string $objet = '';

    public string $message = '';

    public function mount(): void
    {
        $this->authorize(Permission::RelancesGerer->value);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['onglet', 'search'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Facture>
     */
    #[Computed]
    public function retards(): LengthAwarePaginator
    {
        return app(Relances::class)->enRetard(recherche: $this->search)->paginate(20);
    }

    /**
     * @return LengthAwarePaginator<int, Relance>
     */
    #[Computed]
    public function journal(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return Relance::query()
            ->with(['facture:id,numero,client_id', 'facture.client:id,raison_sociale', 'envoyePar:id,name'])
            ->when($search !== '', fn ($q) => $q->whereHas('facture', fn ($f) => $f->search($search)))
            ->latest('id')
            ->paginate(20);
    }

    /**
     * @return array{retard: int, montant: Money, mois: int, derniers: int}
     */
    #[Computed]
    public function stats(): array
    {
        $retard = Facture::query()->enRetard()->selectRaw('count(*) as n, coalesce(sum(net - montant_regle - montant_credite), 0) as reste')->toBase()->first();
        $envoyees = fn ($q) => $q->where('statut', '!=', StatutRelance::Echec->value);

        return [
            'retard' => (int) ($retard->n ?? 0),
            'montant' => Money::ofMillimes((int) ($retard->reste ?? 0)),
            'mois' => Relance::query()->where($envoyees)->where('created_at', '>=', now()->startOfMonth())->count(),
            'derniers' => Facture::query()->enRetard()->has('relances', '>=', 3)->count(),
        ];
    }

    #[Computed]
    public function facture(): ?Facture
    {
        return $this->factureId ? app(Relances::class)->enRetard()->whereKey($this->factureId)->first() : null;
    }

    public function preparer(int $id): void
    {
        $this->authorize(Permission::RelancesGerer->value);
        $this->factureId = $id;
        unset($this->facture);
        $facture = $this->facture;
        if ($facture === null) {
            $this->toast('error', __('relances.errors.title'), __('relances.errors.not_open', ['numero' => '']));

            return;
        }
        $this->remplir($facture);
        $this->resetValidation();
        $this->showApercu = true;
    }

    public function retablirTexte(): void
    {
        if ($facture = $this->facture) {
            $this->remplir($facture);
        }
    }

    private function remplir(Facture $facture): void
    {
        $b = app(Relances::class)->brouillon($facture);
        $this->objet = $b['objet'];
        $this->message = $b['message'];
    }

    public function envoyer(Relances $relances): void
    {
        $this->authorize(Permission::RelancesGerer->value);
        $this->validate([
            'objet' => ['required', 'string', 'max:190'],
            'message' => ['required', 'string', 'max:5000'],
        ], [], __('relances.fields'));

        $facture = $this->facture;
        if ($facture === null) {
            return;
        }

        try {
            $relance = $relances->envoyer($facture, $this->objet, $this->message, auth()->user());
        } catch (DomainException $e) {
            $this->toast('error', __('relances.errors.title'), $e->getMessage());

            return;
        }

        $this->showApercu = false;
        $this->factureId = null;
        unset($this->retards, $this->journal, $this->stats, $this->facture);
        $this->toast('success', __('relances.sent'), __('relances.sent_detail', ['niveau' => $relance->niveau->label(), 'email' => $relance->destinataire]));
    }

    public function render(): View
    {
        return view('livewire.relances.relance-index', [
            'auto' => (bool) config('citywork.relances.automatique'),
            'heure' => config('citywork.relances.heure'),
            'intervalle' => config('citywork.relances.intervalle_jours'),
            'relances' => app(Relances::class),
        ]);
    }
}
