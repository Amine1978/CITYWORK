<?php

namespace App\Livewire\Depenses;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\DepenseCategorie;
use App\Rules\MoneyAmount;
use App\Services\Depenses\Depenses;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Catégories de dépenses et budgets mensuels : dépensé, écart et dépassement du mois.
 */
#[Title('Budgets des dépenses')]
class BudgetsIndex extends Component
{
    use Toasts;

    #[Url(except: '')]
    public string $mois = '';

    public bool $ouvert = false;

    public ?int $categorieId = null;

    public string $nom = '';

    public string $compte = '';

    public string $budget = '';

    public bool $tva_deductible = true;

    public bool $charge = true;

    public bool $actif = true;

    public function mount(): void
    {
        $this->authorize(Permission::DepensesVoir->value);
    }

    private function periode(): CarbonImmutable
    {
        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $this->mois) === 1
            ? CarbonImmutable::parse($this->mois.'-01') : CarbonImmutable::today()->startOfMonth();
    }

    public function decaler(int $pas): void
    {
        $this->mois = $this->periode()->addMonthsNoOverflow($pas < 0 ? -1 : 1)->format('Y-m');
    }

    public function nouvelle(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->resetExcept('mois');
        $this->resetErrorBag();
        $this->ouvert = true;
    }

    public function modifier(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $c = DepenseCategorie::query()->findOrFail($id);
        $this->resetExcept('mois');
        $this->resetErrorBag();
        $this->categorieId = $c->id;
        $this->nom = $c->nom;
        $this->compte = $c->compte;
        $this->budget = $c->budget_mensuel?->toInput() ?? '';
        $this->tva_deductible = $c->tva_deductible;
        $this->charge = $c->charge;
        $this->actif = $c->actif;
        $this->ouvert = true;
    }

    public function enregistrer(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->validate([
            'nom' => ['required', 'string', 'max:80', Rule::unique('depense_categories', 'nom')->ignore($this->categorieId)],
            'compte' => ['required', 'regex:/^[0-9]{2,20}$/'],
            'budget' => ['nullable', new MoneyAmount(0, 1_000_000_000_000)],
        ], ['compte.regex' => __('depenses.budgets.account_format')], ['nom' => __('depenses.budgets.name'), 'compte' => __('depenses.budgets.account'), 'budget' => __('depenses.budgets.budget')]);

        $categorie = $this->categorieId !== null ? DepenseCategorie::query()->findOrFail($this->categorieId) : new DepenseCategorie;
        $categorie->fill([
            'nom' => trim($this->nom), 'compte' => $this->compte, 'budget_mensuel' => Money::tryParse($this->budget),
            'tva_deductible' => $this->tva_deductible, 'charge' => $this->charge, 'actif' => $this->actif,
        ])->save();
        $this->ouvert = false;
        $this->toast('success', __('depenses.budgets.saved'), $this->nom);
    }

    public function supprimer(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $c = DepenseCategorie::query()->findOrFail($id);
        if ($c->depenses()->exists() || $c->recurrentes()->exists()) {
            $this->toast('error', __('depenses.budgets.used'));

            return;
        }
        $c->delete();
        $this->toast('success', __('depenses.budgets.deleted'));
    }

    public function render(Depenses $depenses): View
    {
        $mois = $this->periode();
        $lignes = $depenses->budgets($mois, $mois->endOfMonth());
        $avecBudget = array_filter($lignes, fn (array $l) => $l['budget'] !== null);
        $somme = fn (array $l, string $cle): Money => Money::ofMillimes((int) array_sum(array_map(fn (array $x) => $x[$cle]->millimes, $l)));

        return view('livewire.depenses.budgets-index', [
            'lignes' => $lignes,
            'cle' => $mois->format('Y-m'),
            'moisLabel' => Fmt::mois($mois->format('Y-m')),
            'totalBudget' => $somme($avecBudget, 'budget'),
            'totalSuivi' => $somme($avecBudget, 'depense'),
            'totalDepense' => $somme($lignes, 'depense'),
            'depassements' => count(array_filter($lignes, fn (array $l) => $l['depasse'])),
            'peutGerer' => auth()->user()->can(Permission::DepensesGerer->value),
        ]);
    }
}
