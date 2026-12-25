<?php

namespace App\Livewire\Forms;

use App\Enums\ModeReglement;
use App\Models\Facture;
use App\Rules\MoneyAmount;
use App\Support\Money;
use App\Support\RetenueSource;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Livewire\Form;

class ReglementForm extends Form
{
    public string $mode = 'virement';

    public string $date = '';

    public string $montant = '';

    public string $reference = '';

    public string $numero = '';

    public string $banque = '';

    public string $echeance = '';

    /** Retenue à la source : taux choisi « base:taux » (ex. « ttc:150 »), ou vide (montant libre). */
    public string $retenue = '';

    /** Reste à payer au moment de l'ouverture, en millimes. */
    public int $reste = 0;

    public function pour(Facture $facture): void
    {
        $this->reset();
        $this->resetErrorBag();
        $this->date = today()->toDateString();
        $this->reste = $facture->reste()->millimes;
        $this->montant = $facture->reste()->toInput();
    }

    /**
     * Retenue à la source : applique le taux choisi à la pièce (montant modifiable ensuite),
     * plafonné au reste à payer.
     */
    public function appliquerRetenue(Facture $facture): void
    {
        $choix = $this->tauxRetenue();
        if ($choix === null) {
            return;
        }
        $montant = RetenueSource::montant($facture, $choix['taux'], $choix['base']);
        $this->montant = ($montant->greaterThan($facture->reste()) ? $facture->reste() : $montant)->toInput();
    }

    /**
     * @return array{base: string, taux: int}|null
     */
    public function tauxRetenue(): ?array
    {
        if (! $this->modeEnum()->estRetenue() || ! preg_match('/^(ttc|tva):(\d{1,5})$/', $this->retenue, $m)) {
            return null;
        }
        $taux = (int) $m[2];

        return $taux > 0 && $taux <= 10000 ? ['base' => $m[1], 'taux' => $taux] : null;
    }

    public function modeEnum(): ModeReglement
    {
        return ModeReglement::tryFrom($this->mode) ?? ModeReglement::Autre;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $mode = ModeReglement::tryFrom($this->mode);

        return [
            'mode' => ['required', Rule::enum(ModeReglement::class)->except([ModeReglement::Caution, ModeReglement::EnLigne])],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'montant' => ['required', new MoneyAmount(1, max(1, $this->reste))],
            'reference' => ['nullable', 'string', 'max:60'],
            'numero' => [$mode?->exigeNumero() ? 'required' : 'nullable', 'string', 'max:30'],
            'retenue' => ['nullable', 'regex:/^(ttc|tva):\d{1,5}$/'],
            'banque' => ['nullable', 'string', 'max:60'],
            'echeance' => [$mode?->exigeEcheance() ? 'required' : 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['date.before_or_equal' => __('factures.errors.date_future')];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('factures.fields');
    }

    /**
     * @return array{date: CarbonImmutable, mode: ModeReglement, montant: Money, reference: string|null, numero: string|null, banque: string|null, echeance: CarbonImmutable|null, rs_taux: int|null, rs_base: string|null}
     */
    public function payload(): array
    {
        $retenue = $this->tauxRetenue();

        return [
            'rs_taux' => $retenue['taux'] ?? null,
            'rs_base' => $retenue['base'] ?? null,
            'date' => CarbonImmutable::parse($this->date),
            'mode' => $this->modeEnum(),
            'montant' => Money::parse($this->montant),
            'reference' => trim($this->reference) ?: null,
            'numero' => trim($this->numero) ?: null,
            'banque' => trim($this->banque) ?: null,
            'echeance' => $this->echeance !== '' ? CarbonImmutable::parse($this->echeance) : null,
        ];
    }
}
