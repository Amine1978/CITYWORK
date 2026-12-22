<?php

namespace App\Livewire\Tresorerie;

use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Exports\EffetsExport;
use App\Livewire\Concerns\Toasts;
use App\Models\Reglement;
use App\Services\Tresorerie;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Chèques et traites à encaisser : règlements non rapprochés, retards, « Marquer encaissé ».
 *
 * @phpstan-import-type Indicateurs from Tresorerie
 *
 * @property-read Reglement|null $aEncaisser
 */
#[Title('Chèques et traites')]
class EffetsIndex extends Component
{
    use Toasts, WithPagination;

    /** cheque, traite ou vide (tous). */
    #[Url(except: '')]
    public string $type = '';

    /** retard, a_venir ou vide (tous). */
    #[Url(except: '')]
    public string $etat = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $encaisserId = null;

    public string $encaisseLe = '';

    public bool $showEncaisser = false;

    public function mount(): void
    {
        $this->authorize(Permission::JournauxVoir->value);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['type', 'etat', 'search'], true)) {
            $this->resetPage();
        }
    }

    private function filtreType(): ?ModeReglement
    {
        $mode = ModeReglement::tryFrom($this->type);

        return $mode?->exigeNumero() ? $mode : null;
    }

    private function filtreEtat(): ?string
    {
        return in_array($this->etat, ['retard', 'a_venir'], true) ? $this->etat : null;
    }

    /**
     * @return LengthAwarePaginator<int, Reglement>
     */
    #[Computed]
    public function effets(): LengthAwarePaginator
    {
        return app(Tresorerie::class)->aEncaisser($this->filtreType(), $this->filtreEtat(), $this->search)->paginate(25);
    }

    /**
     * @return Indicateurs
     */
    #[Computed]
    public function indicateurs(): array
    {
        return app(Tresorerie::class)->indicateurs();
    }

    #[Computed]
    public function aEncaisser(): ?Reglement
    {
        return $this->encaisserId ? Reglement::query()->with('facture.client:id,raison_sociale')->find($this->encaisserId) : null;
    }

    public function ouvrirEncaissement(int $id): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        $this->encaisserId = $id;
        $this->encaisseLe = today()->toDateString();
        $this->resetValidation();
        unset($this->aEncaisser);
        $this->showEncaisser = true;
    }

    public function encaisser(Tresorerie $tresorerie): void
    {
        $this->authorize(Permission::RapprochementGerer->value);
        $reglement = $this->aEncaisser;
        if ($reglement === null) {
            return;
        }
        $this->validate(
            ['encaisseLe' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$reglement->date->toDateString(), 'before_or_equal:today']],
            [], ['encaisseLe' => __('tresorerie.effects.cashed_on')],
        );

        try {
            $tresorerie->marquerEncaisse($reglement, CarbonImmutable::parse($this->encaisseLe));
        } catch (DomainException $e) {
            $this->addError('encaisseLe', $e->getMessage());

            return;
        }

        $this->showEncaisser = false;
        $this->encaisserId = null;
        unset($this->effets, $this->indicateurs, $this->aEncaisser);
        $this->toast('success', __('tresorerie.effects.cashed', ['type' => $reglement->mode->label(), 'numero' => $reglement->numero]),
            __('tresorerie.effects.cashed_detail', ['montant' => $reglement->montant->format(), 'date' => Fmt::date(CarbonImmutable::parse($this->encaisseLe))]));
    }

    public function export(): BinaryFileResponse
    {
        $this->authorize(Permission::ExportsVoir->value);
        $export = new EffetsExport($this->filtreType(), $this->filtreEtat(), $this->search);
        activity('exports')->log(__('tresorerie.effects.exported'));

        return Excel::download($export, $export->nomFichier());
    }

    public function render(): View
    {
        return view('livewire.tresorerie.effets-index', [
            'delai' => app(Tresorerie::class)->delaiCheque(),
            'today' => CarbonImmutable::today(),
            'canCash' => auth()->user()->can(Permission::RapprochementGerer->value),
            'canExport' => auth()->user()->can(Permission::ExportsVoir->value),
        ]);
    }
}
