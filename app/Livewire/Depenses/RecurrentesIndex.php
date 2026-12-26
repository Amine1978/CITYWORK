<?php

namespace App\Livewire\Depenses;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\DepenseRecurrente;
use App\Models\Fournisseur;
use App\Rules\MoneyAmount;
use App\Services\Depenses\Depenses;
use App\Services\Depenses\MontantsDepense;
use App\Support\Fmt;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Dépenses récurrentes : loyer, internet, salaires. Chacune est préparée à son mois.
 */
#[Title('Dépenses récurrentes')]
class RecurrentesIndex extends Component
{
    use Toasts;

    public bool $ouvert = false;

    public ?int $recurrenteId = null;

    public string $fournisseur_id = '';

    public string $categorie_id = '';

    public string $libelle = '';

    public string $montant = '';

    public string $taux = '1900';

    public string $tva = '';

    public string $timbre = '0';

    public bool $tva_deductible = true;

    public string $frequence = '1';

    public string $jour = '1';

    public string $echeance_jours = '0';

    public string $prochain_mois = '';

    public string $fin_mois = '';

    public function mount(): void
    {
        $this->authorize(Permission::DepensesVoir->value);
    }

    public function nouvelle(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->reset();
        $this->resetErrorBag();
        $this->prochain_mois = today()->format('Y-m');
        $this->ouvert = true;
    }

    public function modifier(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $r = DepenseRecurrente::query()->findOrFail($id);
        $this->reset();
        $this->resetErrorBag();
        $this->recurrenteId = $r->id;
        $this->fournisseur_id = (string) ($r->fournisseur_id ?? '');
        $this->categorie_id = (string) $r->categorie_id;
        $this->libelle = $r->libelle;
        $this->montant = $r->total_ht->toInput();
        $this->taux = FormulaireDepense::tauxDe($r->total_ht, $r->tva);
        $this->tva = $r->tva->toInput();
        $this->timbre = $r->timbre->toInput();
        $this->tva_deductible = $r->tva_deductible;
        $this->frequence = (string) $r->frequence;
        $this->jour = (string) $r->jour;
        $this->echeance_jours = (string) $r->echeance_jours;
        $this->prochain_mois = $r->prochain_mois;
        $this->fin_mois = (string) $r->fin_mois;
        $this->ouvert = true;
    }

    public function updatedCategorieId(): void
    {
        $c = DepenseCategorie::query()->find((int) $this->categorie_id);
        if ($c !== null && $this->recurrenteId === null) {
            $this->tva_deductible = $c->tva_deductible;
            $this->taux = $c->tva_deductible ? '1900' : '0';
        }
    }

    private function montants(): ?MontantsDepense
    {
        $ht = Money::tryParse($this->montant);
        $timbre = Money::tryParse($this->timbre === '' ? '0' : $this->timbre);
        $tva = $this->taux === 'libre' ? Money::tryParse($this->tva === '' ? '0' : $this->tva) : $ht?->percent((int) $this->taux);

        return $ht === null || $timbre === null || $tva === null ? null : new MontantsDepense($ht, $tva, $timbre);
    }

    public function enregistrer(Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->validate([
            'fournisseur_id' => ['nullable', Rule::exists('fournisseurs', 'id')],
            'categorie_id' => ['required', Rule::exists('depense_categories', 'id')],
            'libelle' => ['required', 'string', 'max:140'],
            'montant' => ['required', new MoneyAmount(1, 1_000_000_000_000)],
            'taux' => ['required', Rule::in(FormulaireDepense::TAUX)],
            'tva' => [$this->taux === 'libre' ? 'required' : 'nullable', new MoneyAmount(0, 1_000_000_000_000)],
            'timbre' => ['nullable', new MoneyAmount(0, 100_000)],
            'frequence' => ['required', Rule::in(array_map(strval(...), DepenseRecurrente::FREQUENCES))],
            'jour' => ['required', 'integer', 'between:1,31'],
            'echeance_jours' => ['required', 'integer', 'between:0,120'],
            'prochain_mois' => ['required', 'date_format:Y-m', 'after_or_equal:'.today()->subYear()->format('Y-m')],
            'fin_mois' => ['nullable', 'date_format:Y-m', 'after_or_equal:prochain_mois'],
        ], [], __('depenses.fields') + ['montant' => __('depenses.fields.total_ht')]);
        $m = $this->montants();
        if ($m === null) {
            return;
        }

        $attributs = [
            'fournisseur_id' => $this->fournisseur_id !== '' ? (int) $this->fournisseur_id : null, 'categorie_id' => (int) $this->categorie_id,
            'libelle' => trim($this->libelle), 'total_ht' => $m->ht, 'tva' => $m->tva, 'timbre' => $m->timbre, 'tva_deductible' => $this->tva_deductible,
            'frequence' => (int) $this->frequence, 'jour' => (int) $this->jour, 'echeance_jours' => (int) $this->echeance_jours,
            'prochain_mois' => $this->prochain_mois, 'fin_mois' => $this->fin_mois ?: null,
        ];
        $r = $this->recurrenteId !== null ? DepenseRecurrente::query()->findOrFail($this->recurrenteId) : null;
        // Un mois déjà préparé ne se prépare pas deux fois.
        $dernier = $r === null ? null : Depense::query()->where('recurrente_id', $r->id)->max('periode');
        if ($dernier !== null && $this->prochain_mois <= $dernier) {
            $this->addError('prochain_mois', __('depenses.recurrentes.already', ['mois' => Fmt::mois($dernier)]));

            return;
        }
        $r === null ? $r = DepenseRecurrente::query()->create($attributs) : $r->update($attributs);
        $n = $depenses->preparer(null, $r);
        $this->ouvert = false;
        $this->toast('success', __('depenses.recurrentes.saved'), $n > 0 ? trans_choice('depenses.recurrentes.prepared', $n, ['count' => $n]) : '');
    }

    public function basculer(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $r = DepenseRecurrente::query()->findOrFail($id);
        // À la reprise, les mois passés pendant la pause ne sont pas rattrapés.
        $r->update($r->actif ? ['actif' => false] : ['actif' => true, 'prochain_mois' => max($r->prochain_mois, today()->format('Y-m'))]);
    }

    public function supprimer(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        DepenseRecurrente::query()->findOrFail($id)->delete();
        $this->toast('success', __('depenses.recurrentes.deleted'));
    }

    public function render(): View
    {
        $recurrentes = DepenseRecurrente::query()->with(['fournisseur:id,nom', 'categorie:id,nom'])->orderByDesc('actif')->orderBy('libelle')->get();

        return view('livewire.depenses.recurrentes-index', [
            'recurrentes' => $recurrentes,
            'parMois' => Money::ofMillimes((int) $recurrentes->where('actif', true)->sum(fn (DepenseRecurrente $r) => $r->net()->multiplyFraction(1, $r->frequence)->millimes)),
            'm' => $this->ouvert ? $this->montants() : null,
            'fournisseurs' => $this->ouvert ? Fournisseur::query()->actifs()->get(['id', 'nom']) : collect(),
            'categories' => $this->ouvert ? DepenseCategorie::query()->actives()->get(['id', 'nom']) : collect(),
            'peutGerer' => auth()->user()->can(Permission::DepensesGerer->value),
        ]);
    }
}
