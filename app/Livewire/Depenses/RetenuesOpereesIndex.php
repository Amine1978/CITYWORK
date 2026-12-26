<?php

namespace App\Livewire\Depenses;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\DepensePaiement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Retenues à la source opérées sur les fournisseurs : à reverser à l'État, attestations.
 */
#[Title('Retenues à reverser')]
class RetenuesOpereesIndex extends Component
{
    use Toasts, WithPagination;

    #[Url(except: 'a_reverser')]
    public string $etat = 'a_reverser';

    /** @var list<string> */
    public array $selection = [];

    public bool $showReverser = false;

    public string $reverseLe = '';

    public bool $showTej = false;

    public ?int $tejId = null;

    public string $tej = '';

    public function mount(): void
    {
        $this->authorize(Permission::DepensesVoir->value);
    }

    public static function aReverser(): Money
    {
        return Money::ofMillimes((int) DepensePaiement::query()->retenues()->whereNull('reverse_le')->sum('montant'));
    }

    public function updatingEtat(): void
    {
        $this->resetPage();
        $this->selection = [];
    }

    public function ouvrirReversement(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        if ($this->selection === []) {
            $this->toast('warning', __('depenses.retenues.select'));

            return;
        }
        $this->reverseLe = today()->toDateString();
        $this->resetErrorBag();
        $this->showReverser = true;
    }

    public function reverser(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->validate(['reverseLe' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], ['reverseLe.before_or_equal' => __('factures.errors.date_future')], ['reverseLe' => __('depenses.retenues.remitted_on')]);
        $date = CarbonImmutable::parse($this->reverseLe);
        $lignes = DepensePaiement::query()->retenues()->whereNull('reverse_le')->whereIn('id', array_map(intval(...), $this->selection))->get();
        if ($lignes->contains(fn (DepensePaiement $p) => $p->date->greaterThan($date))) {
            $this->addError('reverseLe', __('depenses.retenues.before'));

            return;
        }
        $lignes->each(fn (DepensePaiement $p) => $p->update(['reverse_le' => $date]));
        $this->selection = [];
        $this->showReverser = false;
        $this->toast('success', trans_choice('depenses.retenues.remitted_many', $lignes->count(), ['count' => $lignes->count()]));
    }

    public function annulerReversement(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        DepensePaiement::query()->retenues()->findOrFail($id)->update(['reverse_le' => null]);
        $this->toast('success', __('depenses.retenues.undone'));
    }

    public function ouvrirTej(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $p = DepensePaiement::query()->retenues()->findOrFail($id);
        $this->tejId = $p->id;
        $this->tej = (string) $p->certificat_tej;
        $this->resetErrorBag();
        $this->showTej = true;
    }

    public function enregistrerTej(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->validate(['tej' => ['nullable', 'string', 'max:60']], [], ['tej' => __('depenses.retenues.tej')]);
        DepensePaiement::query()->retenues()->findOrFail($this->tejId)->update(['certificat_tej' => trim($this->tej) ?: null]);
        $this->showTej = false;
        $this->toast('success', __('depenses.retenues.tej_saved'));
    }

    public function render(): View
    {
        $annee = CarbonImmutable::today()->startOfYear();
        $moisCourant = CarbonImmutable::today()->startOfMonth();

        return view('livewire.depenses.retenues-operees-index', [
            'retenues' => DepensePaiement::query()->retenues()->with(['depense.fournisseur'])
                ->when($this->etat === 'a_reverser', fn (Builder $q) => $q->whereNull('reverse_le'))
                ->when($this->etat === 'reversees', fn (Builder $q) => $q->whereNotNull('reverse_le'))
                ->orderByDesc('date')->orderByDesc('id')->paginate(25),
            'aReverser' => self::aReverser(),
            // Les retenues d'un mois se déclarent et se paient le mois suivant.
            'moisPrecedents' => Money::ofMillimes((int) DepensePaiement::query()->retenues()->whereNull('reverse_le')->where('date', '<', $moisCourant->toDateString())->sum('montant')),
            'annee' => Money::ofMillimes((int) DepensePaiement::query()->retenues()->where('date', '>=', $annee->toDateString())->sum('montant')),
            'peutGerer' => auth()->user()->can(Permission::DepensesGerer->value),
        ]);
    }
}
