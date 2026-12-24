<?php

namespace App\Livewire\Tresorerie;

use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Reglement;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Retenues à la source : certificats à recevoir et reçus, « Certificat reçu ».
 *
 * @property-read Reglement|null $aRecevoir
 * @property-read LengthAwarePaginator<int, Reglement> $retenues
 * @property-read array{nombre: int, montant: Money, annee: Money, annee_nombre: int} $indicateurs
 */
#[Title('Retenues à la source')]
class RetenuesIndex extends Component
{
    use Toasts, WithPagination;

    /** a_recevoir (défaut), recus ou toutes. */
    #[Url(except: 'a_recevoir')]
    public string $etat = 'a_recevoir';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $recuId = null;

    public string $numero = '';

    public string $recuLe = '';

    public bool $showRecu = false;

    public function mount(): void
    {
        $this->authorize(Permission::JournauxVoir->value);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['etat', 'search'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return Builder<Reglement>
     */
    private function requete(): Builder
    {
        $recherche = trim($this->search);

        return Reglement::query()
            ->where('mode', ModeReglement::RetenueSource->value)
            ->when($this->etat === 'a_recevoir', fn (Builder $q) => $q->whereNull('certificat_recu_le'))
            ->when($this->etat === 'recus', fn (Builder $q) => $q->whereNotNull('certificat_recu_le'))
            ->when($recherche !== '', function (Builder $q) use ($recherche) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $recherche).'%';
                $q->where(fn (Builder $w) => $w->where('numero', 'like', $like)
                    ->orWhereHas('facture', fn (Builder $f) => $f->search($recherche)));
            });
    }

    /**
     * @return LengthAwarePaginator<int, Reglement>
     */
    #[Computed]
    public function retenues(): LengthAwarePaginator
    {
        return $this->requete()
            ->with(['facture:id,numero,client_id,total_ht,tva', 'facture.client:id,raison_sociale'])
            ->orderByRaw('certificat_recu_le is not null')->orderBy('date')->orderBy('id')
            ->paginate(25);
    }

    /**
     * @return array{nombre: int, montant: Money, annee: Money, annee_nombre: int}
     */
    #[Computed]
    public function indicateurs(): array
    {
        $attente = Reglement::query()->certificatsARecevoir()->toBase()
            ->selectRaw('count(*) as nombre, coalesce(sum(montant), 0) as montant')->first();
        $annee = Reglement::query()->where('mode', ModeReglement::RetenueSource->value)
            ->whereYear('date', today()->year)->toBase()
            ->select(DB::raw('count(*) as nombre'), DB::raw('coalesce(sum(montant), 0) as montant'))->first();

        return [
            'nombre' => (int) ($attente->nombre ?? 0),
            'montant' => Money::ofMillimes((int) ($attente->montant ?? 0)),
            'annee_nombre' => (int) ($annee->nombre ?? 0),
            'annee' => Money::ofMillimes((int) ($annee->montant ?? 0)),
        ];
    }

    #[Computed]
    public function aRecevoir(): ?Reglement
    {
        return $this->recuId ? Reglement::query()->with('facture.client:id,raison_sociale')->find($this->recuId) : null;
    }

    public function ouvrirRecu(int $id): void
    {
        $this->authorize(Permission::ReglementsGerer->value);
        $r = Reglement::query()->certificatsARecevoir()->findOrFail($id);
        $this->recuId = $r->id;
        $this->numero = (string) $r->numero;
        $this->recuLe = today()->toDateString();
        $this->resetValidation();
        unset($this->aRecevoir);
        $this->showRecu = true;
    }

    public function marquerRecu(): void
    {
        $this->authorize(Permission::ReglementsGerer->value);
        $reglement = $this->aRecevoir;
        if ($reglement === null || ! $reglement->estRetenue() || $reglement->certificat_recu_le !== null) {
            $this->showRecu = false;

            return;
        }
        $this->validate([
            'numero' => ['required', 'string', 'max:30'],
            'recuLe' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$reglement->date->toDateString(), 'before_or_equal:today'],
        ], [], ['numero' => __('factures.retenue.certificat'), 'recuLe' => __('tresorerie.retenues.recu_le')]);

        $reglement->update(['numero' => trim($this->numero), 'certificat_recu_le' => $this->recuLe]);

        $this->showRecu = false;
        $this->recuId = null;
        unset($this->retenues, $this->indicateurs, $this->aRecevoir);
        $this->toast('success', __('tresorerie.retenues.received', ['numero' => $reglement->numero]),
            __('tresorerie.retenues.received_detail', ['montant' => $reglement->montant->format(), 'date' => Fmt::date(CarbonImmutable::parse($this->recuLe))]));
    }

    public function render(): View
    {
        return view('livewire.tresorerie.retenues-index', [
            'canReceive' => auth()->user()->can(Permission::ReglementsGerer->value),
        ]);
    }
}
