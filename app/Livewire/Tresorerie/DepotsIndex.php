<?php

namespace App\Livewire\Tresorerie;

use App\Enums\StatutContrat;
use App\Models\DepotGarantie;
use App\Models\DepotMouvement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Dépôts de garantie : cautions à encaisser, détenues, à restituer (plus de contrat en cours)
 * et soldées. Les actions se font sur la fiche du client.
 *
 * @property-read LengthAwarePaginator<int, DepotGarantie> $depots
 * @property-read array{detenu: Money, a_encaisser: Money, a_restituer: int} $indicateurs
 */
#[Title('Dépôts de garantie')]
class DepotsIndex extends Component
{
    use WithPagination;

    public const ETATS = ['ouverts', 'attendu', 'encaisse', 'a_restituer', 'solde', 'tous'];

    #[Url(except: 'ouverts')]
    public string $etat = 'ouverts';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', DepotGarantie::class);
        if (! in_array($this->etat, self::ETATS, true)) {
            $this->etat = 'ouverts';
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['etat', 'search'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @param  Builder<DepotGarantie>  $q
     */
    private static function aRestituer(Builder $q): void
    {
        $q->ouverts()->whereDoesntHave('client.contrats', fn (Builder $c) => $c
            ->whereIn('statut', [StatutContrat::Actif->value, StatutContrat::Resilie->value, StatutContrat::Modifie->value])
            ->whereDate('date_fin', '>', CarbonImmutable::today()->toDateString()));
    }

    /**
     * @return LengthAwarePaginator<int, DepotGarantie>
     */
    #[Computed]
    public function depots(): LengthAwarePaginator
    {
        $recherche = trim($this->search);

        return DepotGarantie::query()
            ->with(['client:id,raison_sociale,compte_comptable', 'contrat:id,date_fin,statut'])
            ->withSum(['mouvements as encaisse_sum' => fn (Builder $q) => $q->where('type', DepotMouvement::ENCAISSEMENT)], 'montant')
            ->withSum(['mouvements as sorti_sum' => fn (Builder $q) => $q->whereIn('type', [DepotMouvement::IMPUTATION, DepotMouvement::REMBOURSEMENT])], 'montant')
            ->when($this->etat === 'ouverts', fn (Builder $q) => $q->ouverts())
            ->when(in_array($this->etat, [DepotGarantie::ATTENDU, DepotGarantie::ENCAISSE, DepotGarantie::SOLDE], true), fn (Builder $q) => $q->where('statut', $this->etat))
            ->when($this->etat === 'a_restituer', fn (Builder $q) => self::aRestituer($q))
            ->when($recherche !== '', fn (Builder $q) => $q->whereHas('client', fn (Builder $c) => $c->where('raison_sociale', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $recherche).'%')
                ->orWhere('compte_comptable', 'like', $recherche.'%')))
            ->orderByRaw('statut = ?', [DepotGarantie::SOLDE])->latest('id')
            ->paginate(20);
    }

    /**
     * @return array{detenu: Money, a_encaisser: Money, a_restituer: int}
     */
    #[Computed]
    public function indicateurs(): array
    {
        $ouverts = DepotGarantie::query()->ouverts();
        $encaisse = (int) DepotMouvement::query()->whereHas('depot', fn (Builder $q) => $q->ouverts())->where('type', DepotMouvement::ENCAISSEMENT)->sum('montant');
        $sorti = (int) DepotMouvement::query()->whereHas('depot', fn (Builder $q) => $q->ouverts())->whereIn('type', [DepotMouvement::IMPUTATION, DepotMouvement::REMBOURSEMENT])->sum('montant');
        $demande = (int) (clone $ouverts)->sum('montant');
        $restituer = DepotGarantie::query();
        self::aRestituer($restituer);

        return [
            'detenu' => Money::ofMillimes($encaisse - $sorti),
            'a_encaisser' => Money::ofMillimes(max(0, $demande - $encaisse)),
            'a_restituer' => $restituer->count(),
        ];
    }

    public function render(): View
    {
        return view('livewire.tresorerie.depots-index');
    }
}
