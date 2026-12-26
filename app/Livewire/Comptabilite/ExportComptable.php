<?php

namespace App\Livewire\Comptabilite;

use App\Enums\Permission;
use App\Exports\EcrituresExport;
use App\Models\Centre;
use App\Models\DepenseCategorie;
use App\Services\Comptabilite\Ecritures;
use App\Services\Comptabilite\PlanComptable;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export comptable : écritures de la période (ventes, règlements, encaissements), contrôle
 * d'équilibre, balance, téléchargement .xlsx, .csv, Sage 100 (FEC) ou Ciel Compta (XIMPORT),
 * réglage des comptes et journaux.
 *
 * @phpstan-import-type Ecriture from Ecritures
 *
 * @property-read Collection<int, Ecriture> $ecritures
 */
#[Title('Export comptable')]
class ExportComptable extends Component
{
    use WithPagination;

    #[Url]
    public string $du = '';

    #[Url]
    public string $au = '';

    #[Url(except: '')]
    public string $journal = '';

    /** @var array<string, string> */
    public array $comptes = [];

    /** @var array<string, string> */
    public array $journaux = [];

    public bool $comptesAttente = true;

    public string $collectifClients = '';

    public bool $showReglages = false;

    public function mount(PlanComptable $plan): void
    {
        $this->authorize(Permission::ComptabiliteExporter->value);
        $mois = CarbonImmutable::today()->subMonthNoOverflow();
        $this->du = $this->dateValide($this->du) ?? $mois->startOfMonth()->toDateString();
        $this->au = $this->dateValide($this->au) ?? $mois->endOfMonth()->toDateString();
        $this->remplirReglages($plan);
        // Depuis l'onglet « Plan comptable » des Paramètres : ouvre directement les réglages.
        if (request()->boolean('reglages') && auth()->user()?->can('update', Centre::current())) {
            $this->showReglages = true;
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['du', 'au', 'journal'], true)) {
            $this->resetPage();
        }
    }

    public function periode(string $raccourci): void
    {
        $today = CarbonImmutable::today();
        [$du, $au] = match ($raccourci) {
            'mois' => [$today->startOfMonth(), $today->endOfMonth()],
            'trimestre' => [$today->subMonthsNoOverflow(3)->firstOfQuarter(), $today->subMonthsNoOverflow(3)->lastOfQuarter()],
            'annee' => [$today->startOfYear(), $today->endOfYear()],
            default => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
        };
        $this->du = $du->toDateString();
        $this->au = $au->toDateString();
        $this->resetPage();
    }

    /**
     * @return Collection<int, Ecriture>
     */
    #[Computed]
    public function ecritures(): Collection
    {
        [$du, $au] = $this->bornes();

        return app(Ecritures::class)->periode($du, $au);
    }

    public function telecharger(string $format): BinaryFileResponse|StreamedResponse
    {
        $this->authorize(Permission::ComptabiliteExporter->value);
        [$du, $au] = $this->bornes();
        $export = new EcrituresExport($du, $au);
        activity('exports')->withProperties(['du' => $du->toDateString(), 'au' => $au->toDateString(), 'format' => $format, 'lignes' => $this->ecritures->count()])
            ->log('Export comptable');

        if ($format === 'csv') {
            $contenu = $export->csv();

            return response()->streamDownload(fn () => print ($contenu), $export->nomFichier('csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        if (in_array($format, ['sage', 'ciel'], true)) {
            $contenu = $export->logiciel($format);
            $nom = $format === 'ciel' ? 'XIMPORT-'.$du->format('Ymd').'-'.$au->format('Ymd').'.TXT' : $export->nomFichier('sage-fec.txt');

            return response()->streamDownload(fn () => print ($contenu), $nom, ['Content-Type' => 'text/plain; charset='.($format === 'ciel' ? 'US-ASCII' : 'Windows-1252')]);
        }

        return Excel::download($export, $export->nomFichier());
    }

    public function enregistrerReglages(PlanComptable $plan): void
    {
        $this->authorize('update', Centre::current());
        $regles = [];
        foreach (PlanComptable::COMPTES as $cle) {
            $regles['comptes.'.$cle] = ['required', 'regex:/^[0-9A-Za-z]{2,20}$/'];
        }
        foreach (PlanComptable::JOURNAUX as $cle) {
            $regles['journaux.'.$cle] = ['required', 'regex:/^[0-9A-Za-z]{1,8}$/'];
        }
        $regles['collectifClients'] = ['nullable', 'regex:/^[0-9A-Za-z]{2,20}$/'];
        $this->validate($regles, [], collect(PlanComptable::COMPTES)->mapWithKeys(fn ($c) => ['comptes.'.$c => __('comptabilite.accounts.'.$c)])
            ->merge(collect(PlanComptable::JOURNAUX)->mapWithKeys(fn ($j) => ['journaux.'.$j => __('comptabilite.journals.'.$j)]))
            ->put('collectifClients', __('comptabilite.collectif'))->all());

        Centre::current()->update(['comptabilite' => [
            'comptes' => array_map('strtoupper', array_map('trim', $this->comptes)),
            'journaux' => array_map('strtoupper', array_map('trim', $this->journaux)),
            'comptes_attente' => $this->comptesAttente,
            'collectif_clients' => strtoupper(trim($this->collectifClients)),
        ]]);
        $this->remplirReglages($plan);
        unset($this->ecritures);
        $this->showReglages = false;
        $this->dispatch('toast', type: 'success', title: __('comptabilite.settings_saved'));
    }

    public function reglagesStandard(): void
    {
        $this->authorize('update', Centre::current());
        Centre::current()->update(['comptabilite' => null]);
        $this->remplirReglages(app(PlanComptable::class));
        unset($this->ecritures);
        $this->dispatch('toast', type: 'success', title: __('comptabilite.settings_reset'));
    }

    private function remplirReglages(PlanComptable $plan): void
    {
        $r = $plan->reglages();
        $this->comptes = $r['comptes'];
        $this->journaux = $r['journaux'];
        $this->comptesAttente = $r['comptes_attente'];
        $this->collectifClients = $r['collectif_clients'];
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

    public function render(): View
    {
        $service = app(Ecritures::class);
        $ecritures = $this->ecritures;
        $filtrees = $this->journal !== '' ? $ecritures->where('journal', $this->journal)->values() : $ecritures;
        $page = $this->getPage();
        [$du, $au] = $this->bornes();

        return view('livewire.comptabilite.export-comptable', [
            'periodeDu' => $du,
            'periodeAu' => $au,
            'lignes' => new LengthAwarePaginator($filtrees->forPage($page, 50)->values(), $filtrees->count(), 50, $page),
            'parJournal' => $ecritures->groupBy('journal')->map(fn (Collection $l) => ['lignes' => $l->count(), 'pieces' => $l->unique('piece')->count(), 'debit' => (int) $l->sum('debit')])->sortKeys(),
            'totalDebit' => (int) $ecritures->sum('debit'),
            'totalCredit' => (int) $ecritures->sum('credit'),
            'desequilibres' => $service->desequilibres($ecritures),
            'balance' => $service->balance($ecritures),
            'categories' => DepenseCategorie::query()->orderByDesc('position')->pluck('nom', 'compte')->all(),
            'canEdit' => auth()->user()?->can('update', Centre::current()) ?? false,
        ]);
    }
}
