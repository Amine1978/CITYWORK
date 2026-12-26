<?php

namespace App\Livewire\Depenses;

use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Livewire\Concerns\SaisitRetenue;
use App\Livewire\Concerns\Toasts;
use App\Models\Depense;
use App\Rules\MoneyAmount;
use App\Services\Depenses\Depenses;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Tiroir de paiement d'une dépense, avec retenue à la source au besoin.
 */
class FormulairePaiement extends Component
{
    use SaisitRetenue, Toasts;

    public bool $ouvert = false;

    public ?int $depenseId = null;

    public string $date = '';

    public string $mode = 'virement';

    public string $montant = '';

    public string $reference = '';

    public string $numero = '';

    public string $banque = '';

    public string $echeance = '';

    #[On('depense-payer')]
    public function ouvrir(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $d = Depense::query()->findOrFail($id);
        if (! $d->estOuverte()) {
            return;
        }
        $this->reset();
        $this->resetErrorBag();
        $this->depenseId = $d->id;
        $this->date = today()->toDateString();
        if (! $d->paiements()->retenues()->exists()) {
            $this->remplirRetenue($d->rs_taux, $d->rs_base, $d->rs_code);
        }
        $this->montant = Money::max(Money::zero(), $d->reste()->minus($this->montantRetenue($d)))->toInput();
        $this->ouvert = true;
    }

    private function depense(): ?Depense
    {
        return $this->depenseId === null ? null : Depense::query()->with(['fournisseur:id,nom', 'paiements'])->find($this->depenseId);
    }

    private function montantRetenue(Depense $d): Money
    {
        $choix = $this->choixRetenue();

        return $choix === null ? Money::zero() : Depenses::retenue($d, $choix['taux'], $choix['base']);
    }

    /** Le montant à verser devient le reste, moins la retenue. */
    protected function retenueChangee(): void
    {
        $d = $this->depense();
        if ($d !== null) {
            $this->montant = Money::max(Money::zero(), $d->reste()->minus($this->montantRetenue($d)))->toInput();
        }
    }

    public function payer(Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $d = $this->depense();
        if ($d === null) {
            return;
        }
        $mode = ModeReglement::tryFrom($this->mode);
        $this->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'mode' => ['required', Rule::in(array_map(fn (ModeReglement $m) => $m->value, Depenses::modes()))],
            'montant' => ['required', new MoneyAmount(1, max(1, $d->reste()->minus($this->montantRetenue($d))->millimes))],
            'reference' => ['nullable', 'string', 'max:60'],
            'numero' => [$mode?->exigeNumero() ? 'required' : 'nullable', 'string', 'max:30'],
            'banque' => ['nullable', 'string', 'max:60'],
            'echeance' => [$mode?->exigeEcheance() ? 'required' : 'nullable', 'date_format:Y-m-d'],
            ...$this->reglesRetenue(),
        ], ['date.before_or_equal' => __('factures.errors.date_future')], __('depenses.fields'));

        try {
            $paiement = $depenses->payer($d, [
                'date' => CarbonImmutable::parse($this->date), 'mode' => ModeReglement::from($this->mode), 'montant' => Money::parse($this->montant),
                'reference' => trim($this->reference) ?: null, 'numero' => trim($this->numero) ?: null, 'banque' => trim($this->banque) ?: null,
                'echeance' => $this->echeance !== '' ? CarbonImmutable::parse($this->echeance) : null,
            ] + $this->donneesRetenue());
        } catch (DomainException $e) {
            $this->addError('montant', $e->getMessage());

            return;
        }
        $this->ouvert = false;
        $this->dispatch('depenses-changees');
        $this->toast('success', __('depenses.payment.saved'), $d->tiers().' · '.$paiement->montant->format());
    }

    public function render(): View
    {
        $d = $this->ouvert ? $this->depense() : null;

        return view('livewire.depenses.formulaire-paiement', [
            'd' => $d,
            'modes' => Depenses::modes(),
            'modeChoisi' => ModeReglement::tryFrom($this->mode),
            'montantRetenue' => $d !== null ? $this->montantRetenue($d) : Money::zero(),
            'peutRetenir' => $d !== null && $d->fournisseur_id !== null && ! $d->paiements->contains(fn ($p) => $p->estRetenue()),
        ]);
    }
}
