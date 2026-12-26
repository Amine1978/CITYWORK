<?php

namespace App\Livewire\Tresorerie;

use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Exports\JournalCaisseExport;
use App\Livewire\Concerns\Toasts;
use App\Models\CaisseMouvement;
use App\Models\DepensePaiement;
use App\Models\Reglement;
use App\Rules\MoneyAmount;
use App\Services\Depenses\Caisse;
use App\Services\Depenses\Depenses;
use App\Services\Tresorerie;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Journal de caisse : règlements d'une période, filtrés par mode, totaux par mode, export.
 *
 * @phpstan-import-type ParMode from Tresorerie
 *
 * @property-read Collection<int, ParMode> $parMode
 */
#[Title('Journal de caisse')]
class JournalCaisse extends Component
{
    use Toasts, WithPagination;

    /** Règlements reçus, dépenses payées, ou caisse (espèces) avec son solde. */
    public const VUES = ['reglements', 'sorties', 'caisse'];

    #[Url(except: 'reglements')]
    public string $vue = 'reglements';

    // Mouvement de caisse : versement, retrait ou comptage.
    public bool $showMouvement = false;

    public string $mvtType = CaisseMouvement::VERSEMENT;

    public string $mvtDate = '';

    public string $mvtMontant = '';

    public string $mvtNote = '';

    #[Url]
    public string $du = '';

    #[Url]
    public string $au = '';

    #[Url(except: '')]
    public string $mode = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize(Permission::JournauxVoir->value);
        $this->du = $this->dateValide($this->du) ?? today()->startOfMonth()->toDateString();
        $this->au = $this->dateValide($this->au) ?? today()->endOfMonth()->toDateString();
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['du', 'au', 'mode', 'search', 'vue'], true)) {
            $this->resetPage();
        }
    }

    /** Raccourcis de période : mois, mois_precedent, annee. */
    public function periode(string $raccourci): void
    {
        $today = CarbonImmutable::today();
        [$du, $au] = match ($raccourci) {
            'mois_precedent' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'annee' => [$today->startOfYear(), $today->endOfYear()],
            'aujourdhui' => [$today, $today],
            default => [$today->startOfMonth(), $today->endOfMonth()],
        };
        $this->du = $du->toDateString();
        $this->au = $au->toDateString();
        $this->resetPage();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function bornes(): array
    {
        $du = CarbonImmutable::parse($this->dateValide($this->du) ?? today()->startOfMonth()->toDateString());
        $au = CarbonImmutable::parse($this->dateValide($this->au) ?? today()->endOfMonth()->toDateString());

        return $au->lessThan($du) ? [$au, $du] : [$du, $au];
    }

    private function dateValide(string $date): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false ? $date : null;
    }

    /**
     * @return LengthAwarePaginator<int, Reglement>
     */
    #[Computed]
    public function reglements(): LengthAwarePaginator
    {
        [$du, $au] = $this->bornes();

        return app(Tresorerie::class)->journal($du, $au, ModeReglement::tryFrom($this->mode), $this->search)->paginate(25);
    }

    /**
     * @return Collection<int, ParMode>
     */
    #[Computed]
    public function parMode(): Collection
    {
        [$du, $au] = $this->bornes();

        return app(Tresorerie::class)->parMode($du, $au, ModeReglement::tryFrom($this->mode), $this->search);
    }

    /** Onglet affiché ; les sorties et la caisse exigent le droit de voir les dépenses. */
    private function onglet(): string
    {
        return in_array($this->vue, self::VUES, true) && auth()->user()->can(Permission::DepensesVoir->value) ? $this->vue : 'reglements';
    }

    /**
     * @return array{paiements: LengthAwarePaginator<int, DepensePaiement>, modes: list<array{mode: ModeReglement, nombre: int, montant: Money}>, total: Money}
     */
    private function sorties(): array
    {
        [$du, $au] = $this->bornes();
        $requete = fn () => DepensePaiement::query()->sorties()->whereBetween('date', [$du->toDateString(), $au->toDateString()]);
        $sommes = $requete()->toBase()->selectRaw('mode, count(*) as n, sum(montant) as s')->groupBy('mode')->get()->keyBy('mode');
        $modes = array_map(fn (ModeReglement $m) => ['mode' => $m, 'nombre' => (int) ($sommes[$m->value]->n ?? 0), 'montant' => Money::ofMillimes((int) ($sommes[$m->value]->s ?? 0))], Depenses::modes());

        return [
            'paiements' => $requete()->with(['depense:id,fournisseur_id,libelle', 'depense.fournisseur:id,nom'])->orderByDesc('date')->orderByDesc('id')->paginate(25),
            'modes' => $modes,
            'total' => Money::ofMillimes((int) $sommes->sum('s')),
        ];
    }

    public function nouveauMouvement(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->reset('mvtType', 'mvtMontant', 'mvtNote');
        $this->resetErrorBag();
        $this->mvtDate = today()->toDateString();
        $this->showMouvement = true;
    }

    public function enregistrerMouvement(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->validate([
            'mvtType' => ['required', Rule::in(CaisseMouvement::TYPES)],
            'mvtDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'mvtMontant' => ['required', new MoneyAmount($this->mvtType === CaisseMouvement::COMPTAGE ? 0 : 1, 1_000_000_000)],
            'mvtNote' => ['nullable', 'string', 'max:160'],
        ], ['mvtDate.before_or_equal' => __('factures.errors.date_future')], [
            'mvtType' => __('depenses.caisse.type'), 'mvtDate' => __('tresorerie.columns.date'), 'mvtMontant' => __('tresorerie.columns.montant'), 'mvtNote' => __('depenses.fields.note'),
        ]);
        CaisseMouvement::query()->create(['type' => $this->mvtType, 'date' => $this->mvtDate, 'montant' => Money::parse($this->mvtMontant),
            'note' => trim($this->mvtNote) ?: null, 'saisi_par' => auth()->id()]);
        $this->showMouvement = false;
        $this->toast('success', __('depenses.caisse.saved'));
    }

    public function supprimerMouvement(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        CaisseMouvement::query()->findOrFail($id)->delete();
        $this->toast('success', __('depenses.caisse.deleted'));
    }

    public function export(): BinaryFileResponse
    {
        $this->authorize(Permission::ExportsVoir->value);
        [$du, $au] = $this->bornes();
        $export = new JournalCaisseExport($du, $au, ModeReglement::tryFrom($this->mode), auth()->user()->can(Permission::DepensesVoir->value));
        activity('exports')->withProperties(['du' => $du->toDateString(), 'au' => $au->toDateString(), 'mode' => $this->mode ?: null])
            ->log(__('tresorerie.journal.exported'));

        return Excel::download($export, $export->nomFichier());
    }

    public function render(): View
    {
        [$du, $au] = $this->bornes();
        $onglet = $this->onglet();

        return view('livewire.tresorerie.journal-caisse', [
            'onglet' => $onglet,
            'voitDepenses' => auth()->user()->can(Permission::DepensesVoir->value),
            'peutGererCaisse' => auth()->user()->can(Permission::DepensesGerer->value),
            'sorties' => $onglet === 'sorties' ? $this->sorties() : null,
            'caisse' => $onglet === 'caisse' ? app(Caisse::class)->periode($du, $au) : null,
            'modes' => ModeReglement::cases(),
            'total' => app(Tresorerie::class)->total($this->parMode),
            'periodeDu' => $du,
            'periodeAu' => $au,
            'canExport' => auth()->user()->can(Permission::ExportsVoir->value),
        ]);
    }
}
