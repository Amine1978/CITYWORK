<?php

namespace App\Livewire\Tresorerie;

use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Exports\JournalCaisseExport;
use App\Models\Reglement;
use App\Services\Tresorerie;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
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
    use WithPagination;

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
        if (in_array($property, ['du', 'au', 'mode', 'search'], true)) {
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

    public function export(): BinaryFileResponse
    {
        $this->authorize(Permission::ExportsVoir->value);
        [$du, $au] = $this->bornes();
        $export = new JournalCaisseExport($du, $au, ModeReglement::tryFrom($this->mode));
        activity('exports')->withProperties(['du' => $du->toDateString(), 'au' => $au->toDateString(), 'mode' => $this->mode ?: null])
            ->log(__('tresorerie.journal.exported'));

        return Excel::download($export, $export->nomFichier());
    }

    public function render(): View
    {
        [$du, $au] = $this->bornes();

        return view('livewire.tresorerie.journal-caisse', [
            'modes' => ModeReglement::cases(),
            'total' => app(Tresorerie::class)->total($this->parMode),
            'periodeDu' => $du,
            'periodeAu' => $au,
            'canExport' => auth()->user()->can(Permission::ExportsVoir->value),
        ]);
    }
}
