<?php

namespace App\Livewire\Factures;

use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Permission;
use App\Enums\StatutFacture;
use App\Enums\TypeFacture;
use App\Exports\EtatFacturationExport;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithSorting;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Reglement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * @property-read Collection<int, Contrat> $aFacturer
 * @property-read int $dejaFactures
 */
#[Title('Factures')]
class FactureIndex extends Component
{
    use Toasts, WithPagination, WithSorting;

    public const STATUTS = ['ouvertes', 'retard', 'a_payer', 'partiel', 'payee', 'annulee'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $statut = '';

    #[Url(except: '')]
    public string $type = '';

    /** memoire, facture ou vide (toutes les pièces). */
    #[Url(except: '')]
    public string $nature = '';

    #[Url(except: '')]
    public string $du = '';

    #[Url(except: '')]
    public string $au = '';

    public bool $showBillModal = false;

    /** Mois à facturer (AAAA-MM). */
    public string $mois = '';

    public bool $showExportModal = false;

    public string $exportDu = '';

    public string $exportAu = '';

    /** @var list<string> */
    protected array $sortable = ['numero', 'date', 'echeance', 'net'];

    public function mount(): void
    {
        $this->authorize('viewAny', Facture::class);
        if ($this->sortField === '') {
            $this->sortField = 'numero';
            $this->sortDirection = 'desc';
        }
        $this->mois = today()->format('Y-m');
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'statut', 'nature', 'type', 'du', 'au'], true)) {
            $this->resetPage();
        }
    }

    // --- Export de l'état de facturation --------------------------------------

    /**
     * Ouvre l'export sur la période filtrée, ou sur le mois en cours.
     */
    public function openExport(): void
    {
        $this->authorize(Permission::ExportsVoir->value);
        $this->exportDu = $this->validDate($this->du) ? $this->du : today()->startOfMonth()->toDateString();
        $this->exportAu = $this->validDate($this->au) ? $this->au : today()->endOfMonth()->toDateString();
        $this->resetErrorBag();
        $this->showExportModal = true;
    }

    public function export(): ?BinaryFileResponse
    {
        $this->authorize(Permission::ExportsVoir->value);
        $this->validate([
            'exportDu' => ['required', 'date_format:Y-m-d'],
            'exportAu' => ['required', 'date_format:Y-m-d', 'after_or_equal:exportDu'],
        ], attributes: ['exportDu' => __('exports.from'), 'exportAu' => __('exports.to')]);

        $du = CarbonImmutable::createFromFormat('!Y-m-d', $this->exportDu);
        $au = CarbonImmutable::createFromFormat('!Y-m-d', $this->exportAu);
        if ($du->addYears(3)->lessThan($au)) {
            $this->addError('exportAu', __('exports.range_too_long'));

            return null;
        }

        $this->showExportModal = false;
        $export = new EtatFacturationExport($du, $au);

        return Excel::download($export, $export->nomFichier());
    }

    // --- Facturation des abonnements ----------------------------------------

    public function openBill(): void
    {
        $this->authorize('create', Facture::class);
        $this->mois = today()->format('Y-m');
        $this->resetErrorBag('mois');
        unset($this->aFacturer, $this->dejaFactures);
        $this->showBillModal = true;
    }

    public function updatedMois(): void
    {
        $this->resetErrorBag('mois');
        unset($this->aFacturer, $this->dejaFactures);
    }

    private function moisChoisi(): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->mois)) {
            return null;
        }
        $mois = CarbonImmutable::createFromFormat('!Y-m', $this->mois);
        $min = today()->toImmutable()->startOfMonth()->subMonthsNoOverflow(12);
        $max = today()->toImmutable()->startOfMonth()->addMonthNoOverflow();

        return $mois && $mois->betweenIncluded($min, $max) ? $mois : null;
    }

    /**
     * @return Collection<int, Contrat>
     */
    #[Computed]
    public function aFacturer(): Collection
    {
        $mois = $this->moisChoisi();

        return $mois ? app(FacturerAbonnements::class)->aFacturer($mois) : collect();
    }

    #[Computed]
    public function dejaFactures(): int
    {
        $mois = $this->moisChoisi();

        return $mois ? app(FacturerAbonnements::class)->dejaFactures($mois) : 0;
    }

    public function bill(FacturerAbonnements $action): void
    {
        $this->authorize('create', Facture::class);
        $mois = $this->moisChoisi();
        if (! $mois) {
            $this->addError('mois', __('factures.month_invalid', [
                'min' => today()->subMonthsNoOverflow(12)->translatedFormat('F Y'),
                'max' => today()->addMonthNoOverflow()->translatedFormat('F Y'),
            ]));

            return;
        }

        $resultat = $action->handle($mois);
        $label = $mois->translatedFormat('F Y');
        $n = $resultat['creees']->count();

        $this->showBillModal = false;
        unset($this->aFacturer, $this->dejaFactures, $this->kpi);
        $this->resetPage();

        if ($n === 0) {
            $this->toast('info', __('factures.billed_none', ['mois' => $label]));
        } else {
            $this->toast('success', trans_choice($resultat['creees']->first()?->estMemoire() ? 'factures.memoire.billed_ok' : 'factures.billed_ok', $n, ['count' => $n, 'mois' => $label]),
                $resultat['ignorees'] ? trans_choice('factures.billed_skipped', $resultat['ignorees'], ['count' => $resultat['ignorees']]) : '');
        }
    }

    // --- Liste --------------------------------------------------------------

    /**
     * @return array{mois: string, facture: Money, nb: int, reste: Money, ouvertes: int, retard: int, reste_retard: Money, encaisse: Money}
     */
    #[Computed]
    public function kpi(): array
    {
        $debut = today()->startOfMonth()->toDateString();
        $fin = today()->endOfMonth()->toDateString();

        $duMois = Facture::query()->whereBetween('date', [$debut, $fin])->where('statut', '!=', StatutFacture::Annulee->value)
            ->selectRaw('count(*) as nb, coalesce(sum(total_ht + tva), 0) as ttc')->first();
        $ouvertes = Facture::query()->ouvertes()->selectRaw('count(*) as nb, coalesce(sum(net - montant_regle - montant_credite), 0) as reste')->first();
        $retard = Facture::query()->enRetard()->selectRaw('count(*) as nb, coalesce(sum(net - montant_regle - montant_credite), 0) as reste')->first();

        return [
            'mois' => today()->translatedFormat('F'),
            'facture' => Money::ofMillimes((int) $duMois?->getAttribute('ttc')),
            'nb' => (int) $duMois?->getAttribute('nb'),
            'reste' => Money::ofMillimes((int) $ouvertes?->getAttribute('reste')),
            'ouvertes' => (int) $ouvertes?->getAttribute('nb'),
            'retard' => (int) $retard?->getAttribute('nb'),
            'reste_retard' => Money::ofMillimes((int) $retard?->getAttribute('reste')),
            'encaisse' => Money::ofMillimes((int) Reglement::query()->whereBetween('date', [$debut, $fin])->sum('montant')),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Facture>
     */
    #[Computed]
    public function factures(): LengthAwarePaginator
    {
        $query = Facture::query()
            ->with(['client:id,raison_sociale,compte_comptable', 'lignes' => fn ($q) => $q->where('position', 1), 'devis:id,numero', 'electronique:id,facture_id,statut,reference_ttn'])
            ->search($this->search)
            ->when(in_array($this->type, ['abonnement', 'devis', 'salle'], true), fn (Builder $q) => $q->where('type', $this->type))
            ->when(in_array($this->nature, ['memoire', 'facture'], true), fn (Builder $q) => $q->where('nature', $this->nature))
            ->when($this->validDate($this->du), fn (Builder $q) => $q->whereDate('date', '>=', $this->du))
            ->when($this->validDate($this->au), fn (Builder $q) => $q->whereDate('date', '<=', $this->au));

        match ($this->statut) {
            'ouvertes' => $query->ouvertes(),
            'retard' => $query->enRetard(),
            'a_payer', 'partiel', 'payee', 'annulee' => $query->where('statut', $this->statut),
            default => null,
        };

        return $query->orderBy($this->sortColumn() === 'numero' ? 'numero' : $this->sortColumn(), $this->sortDir())
            ->orderBy('id', $this->sortDir())
            ->paginate(20);
    }

    private function validDate(string $value): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'statut', 'nature', 'type', 'du', 'au');
        $this->resetPage();
    }

    public function render(): View
    {
        return view('livewire.factures.facture-index', [
            'canBill' => auth()->user()->can('create', Facture::class),
            'canExport' => auth()->user()->can(Permission::ExportsVoir->value),
            'types' => TypeFacture::cases(),
        ]);
    }
}
