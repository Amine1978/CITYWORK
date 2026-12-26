<?php

namespace App\Livewire\Depenses;

use App\Enums\Permission;
use App\Enums\StatutDepense;
use App\Exports\DepensesExport;
use App\Livewire\Concerns\Toasts;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\Fournisseur;
use App\Services\Depenses\Depenses;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dépenses du centre : à confirmer, à payer, payées ; filtres et export.
 */
#[Title('Dépenses')]
class DepenseIndex extends Component
{
    use Toasts, WithPagination;

    public const ETATS = ['ouvertes', 'retard', 'payee'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $etat = '';

    #[Url(except: '')]
    public string $categorie = '';

    #[Url(except: '')]
    public string $fournisseur = '';

    /** AAAA-MM, ou vide pour toutes les dates. */
    #[Url(except: '')]
    public string $mois = '';

    public function mount(): void
    {
        $this->authorize(Permission::DepensesVoir->value);
    }

    public function updating(string $propriete): void
    {
        if (in_array($propriete, ['search', 'etat', 'categorie', 'fournisseur', 'mois'], true)) {
            $this->resetPage();
        }
    }

    #[On('depenses-changees')]
    public function rafraichir(): void {}

    /**
     * @return Builder<Depense>
     */
    private function requete(): Builder
    {
        $mois = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $this->mois) === 1 ? CarbonImmutable::parse($this->mois.'-01') : null;

        return Depense::query()->confirmees()->search($this->search)
            ->when($this->etat === 'ouvertes', fn (Builder $q) => $q->whereIn('statut', StatutDepense::ouverts()))
            ->when($this->etat === 'retard', fn (Builder $q) => $q->whereIn('statut', StatutDepense::ouverts())->where('echeance', '<', today()->toDateString()))
            ->when($this->etat === 'payee', fn (Builder $q) => $q->where('statut', StatutDepense::Payee->value))
            ->when($this->categorie !== '', fn (Builder $q) => $q->where('categorie_id', (int) $this->categorie))
            ->when($this->fournisseur !== '', fn (Builder $q) => $q->where('fournisseur_id', (int) $this->fournisseur))
            ->when($mois, fn (Builder $q) => $q->whereBetween('date', [$mois?->toDateString(), $mois?->endOfMonth()->toDateString()]));
    }

    /**
     * @return LengthAwarePaginator<int, Depense>
     */
    private function depenses(): LengthAwarePaginator
    {
        return $this->requete()->with(['fournisseur:id,nom', 'categorie:id,nom'])->withCount('fichiers')
            ->orderByDesc('date')->orderByDesc('id')->paginate(20);
    }

    /**
     * @return Collection<int, Depense>
     */
    private function brouillons(): Collection
    {
        return Depense::query()->where('statut', StatutDepense::Brouillon->value)->with(['fournisseur:id,nom', 'categorie:id,nom'])
            ->orderBy('date')->orderBy('id')->get();
    }

    public function confirmer(int $id, Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        try {
            $depenses->confirmer(Depense::query()->findOrFail($id));
            $this->toast('success', __('depenses.confirmed'));
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());
        }
    }

    public function confirmerTout(Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $n = 0;
        foreach ($this->brouillons() as $d) {
            $depenses->confirmer($d);
            $n++;
        }
        $this->toast('success', trans_choice('depenses.confirmed_many', $n, ['count' => $n]));
    }

    public function supprimer(int $id, Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        try {
            $depenses->supprimer(Depense::query()->findOrFail($id));
            $this->toast('success', __('depenses.deleted'));
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());
        }
    }

    public function export(): BinaryFileResponse
    {
        $this->authorize(Permission::DepensesVoir->value);
        activity('exports')->withProperties(array_filter(['mois' => $this->mois, 'etat' => $this->etat]))->log(__('depenses.exported'));
        $lignes = $this->requete()->with(['fournisseur', 'categorie', 'paiements'])->orderBy('date')->orderBy('id')->get();

        return Excel::download(new DepensesExport($lignes), 'depenses-'.($this->mois ?: today()->format('Y-m-d')).'.xlsx');
    }

    /**
     * @return array{mois: Money, a_payer: Money, nombre: int, retard: Money, nombre_retard: int, retenues: Money}
     */
    private function indicateurs(): array
    {
        $aujourdhui = CarbonImmutable::today();
        $somme = fn (Builder $q): object => (object) $q->toBase()->selectRaw('count(*) as n, coalesce(sum(net - montant_regle), 0) as s')->first();
        $ouvertes = $somme(Depense::query()->ouvertes());
        $retard = $somme(Depense::query()->ouvertes()->where('echeance', '<', $aujourdhui->toDateString()));

        return [
            'mois' => Money::ofMillimes((int) Depense::query()->confirmees()->whereBetween('date', [$aujourdhui->startOfMonth()->toDateString(), $aujourdhui->endOfMonth()->toDateString()])->sum('net')),
            'a_payer' => Money::ofMillimes((int) $ouvertes->s), 'nombre' => (int) $ouvertes->n,
            'retard' => Money::ofMillimes((int) $retard->s), 'nombre_retard' => (int) $retard->n,
            'retenues' => RetenuesOpereesIndex::aReverser(),
        ];
    }

    public function render(): View
    {
        return view('livewire.depenses.depense-index', [
            'depenses' => $this->depenses(),
            'totalFiltre' => Money::ofMillimes((int) $this->requete()->sum('net')),
            'brouillons' => $this->brouillons(),
            'stats' => $this->indicateurs(),
            'categories' => DepenseCategorie::query()->orderBy('position')->orderBy('nom')->get(['id', 'nom']),
            'fournisseurs' => Fournisseur::query()->orderBy('nom')->get(['id', 'nom']),
            'peutGerer' => auth()->user()->can(Permission::DepensesGerer->value),
        ]);
    }
}
