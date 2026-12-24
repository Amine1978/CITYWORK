<?php

namespace App\Livewire\Forms;

use App\Enums\Periode;
use App\Models\Formule;
use App\Rules\MoneyAmount;
use App\Rules\Percentage;
use App\Support\Money;
use App\Support\Percent;
use Illuminate\Validation\Rule;
use Livewire\Form;

class FormuleForm extends Form
{
    public ?int $formuleId = null;

    public string $nom = '';

    public string $prix = '';

    public string $periode = 'mois';

    public string $majoration = '0';

    public bool $reserve_bureau = false;

    public bool $numerisation_incluse = false;

    public string $demi_journees_incluses = '0';

    public string $caution_mois = '0';

    public string $description = '';

    public function edit(Formule $formule): void
    {
        $this->formuleId = $formule->id;
        $this->nom = $formule->nom;
        $this->prix = $formule->prix->toInput();
        $this->periode = $formule->periode->value;
        $this->majoration = Percent::toInput($formule->majoration);
        $this->reserve_bureau = $formule->reserve_bureau;
        $this->numerisation_incluse = $formule->numerisation_incluse;
        $this->demi_journees_incluses = (string) $formule->demi_journees_incluses;
        $this->caution_mois = (string) $formule->caution_mois;
        $this->description = (string) $formule->description;
        $this->resetErrorBag();
    }

    public function blank(): void
    {
        $this->reset();
        $this->resetErrorBag();
    }

    /**
     * Équivalent mensuel de la saisie en cours (aperçu), ou null si le prix est invalide.
     */
    public function apercuMensuel(): ?Money
    {
        $prix = Money::tryParse($this->prix);
        $periode = Periode::tryFrom($this->periode);

        return $prix && $periode && ! $prix->isNegative() ? $prix->multiplyFraction($periode->parAn(), 12) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'nom' => trim($this->nom),
            'prix' => Money::parse($this->prix),
            'periode' => $this->periode,
            'majoration' => Percent::parse($this->majoration === '' ? '0' : $this->majoration),
            'reserve_bureau' => $this->reserve_bureau,
            'numerisation_incluse' => $this->numerisation_incluse,
            'demi_journees_incluses' => (int) ($this->demi_journees_incluses === '' ? 0 : $this->demi_journees_incluses),
            'caution_mois' => (int) ($this->caution_mois === '' ? 0 : $this->caution_mois),
            'description' => filled($this->description) ? trim($this->description) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:80', Rule::unique('formules', 'nom')->ignore($this->formuleId)],
            'prix' => ['required', new MoneyAmount(0, 1_000_000_000)],
            'periode' => ['required', Rule::enum(Periode::class)],
            'majoration' => ['nullable', new Percentage(10000)],
            'reserve_bureau' => ['boolean'],
            'numerisation_incluse' => ['boolean'],
            'demi_journees_incluses' => ['nullable', 'integer', 'min:0', 'max:60'],
            'caution_mois' => ['nullable', 'integer', 'min:0', 'max:12'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('formules.fields');
    }
}
