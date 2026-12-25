<?php

namespace App\Livewire\Forms;

use App\Models\Prospect;
use App\Rules\MoneyAmount;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Livewire\Form;

class ProspectForm extends Form
{
    public ?int $prospectId = null;

    public string $nom = '';

    public string $societe = '';

    public string $email = '';

    public string $telephone = '';

    public string $source = 'telephone';

    public string $formule_id = '';

    public string $postes = '';

    public string $date_souhaitee = '';

    public string $budget = '';

    public string $besoin = '';

    public string $conseiller_id = '';

    public function blank(): void
    {
        $this->reset();
        $this->conseiller_id = (string) (auth()->id() ?? '');
        $this->resetErrorBag();
    }

    public function edit(Prospect $prospect): void
    {
        $this->prospectId = $prospect->id;
        foreach (['nom', 'societe', 'email', 'telephone', 'source', 'formule_id', 'postes', 'besoin', 'conseiller_id'] as $champ) {
            $this->{$champ} = (string) $prospect->{$champ};
        }
        $this->date_souhaitee = (string) $prospect->date_souhaitee?->toDateString();
        $this->budget = $prospect->budget?->toInput() ?? '';
        $this->resetErrorBag();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $propre = fn (string $v) => trim($v) !== '' ? trim($v) : null;

        return [
            'nom' => trim($this->nom),
            'societe' => $propre($this->societe),
            'email' => $this->email !== '' ? mb_strtolower(trim($this->email)) : null,
            'telephone' => $propre($this->telephone),
            'formule_id' => $this->formule_id !== '' ? (int) $this->formule_id : null,
            'postes' => $this->postes !== '' ? (int) $this->postes : null,
            'date_souhaitee' => $propre($this->date_souhaitee),
            'budget' => $this->budget !== '' ? Money::tryParse($this->budget) : null,
            'besoin' => $propre($this->besoin),
            'conseiller_id' => $this->conseiller_id !== '' ? (int) $this->conseiller_id : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:120'],
            'societe' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'required_without:telephone', 'email', 'max:150'],
            'telephone' => ['nullable', 'required_without:email', 'string', 'max:30'],
            'source' => ['required', Rule::in(Prospect::SOURCES)],
            'formule_id' => ['nullable', 'integer', 'exists:formules,id'],
            'postes' => ['nullable', 'integer', 'min:1', 'max:999'],
            'date_souhaitee' => ['nullable', 'date_format:Y-m-d'],
            'budget' => ['nullable', new MoneyAmount(0)],
            'besoin' => ['nullable', 'string', 'max:2000'],
            'conseiller_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('prospects.fields');
    }
}
