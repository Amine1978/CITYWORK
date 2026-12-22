<?php

namespace App\Livewire\Forms;

use App\Enums\ModeReglement;
use App\Models\Facture;
use App\Rules\MoneyAmount;
use App\Support\Money;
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
            'mode' => ['required', Rule::enum(ModeReglement::class)],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'montant' => ['required', new MoneyAmount(1, max(1, $this->reste))],
            'reference' => ['nullable', 'string', 'max:60'],
            'numero' => [$mode?->exigeNumero() ? 'required' : 'nullable', 'string', 'max:30'],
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
     * @return array{date: CarbonImmutable, mode: ModeReglement, montant: Money, reference: string|null, numero: string|null, banque: string|null, echeance: CarbonImmutable|null}
     */
    public function payload(): array
    {
        return [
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
