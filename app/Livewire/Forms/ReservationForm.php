<?php

namespace App\Livewire\Forms;

use Carbon\CarbonImmutable;
use Livewire\Form;

class ReservationForm extends Form
{
    public string $client_id = '';

    public string $bureau_id = '';

    public string $du = '';

    public string $au = '';

    public function blank(?int $bureauId = null, ?string $du = null): void
    {
        $this->reset();
        $debut = $du ? CarbonImmutable::parse($du) : CarbonImmutable::today();
        $this->bureau_id = (string) ($bureauId ?? '');
        $this->du = $debut->toDateString();
        $this->au = $debut->addMonthsNoOverflow(1)->subDay()->toDateString();
        $this->resetErrorBag();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'bureau_id' => ['required', 'integer', 'exists:bureaux,id'],
            'du' => ['required', 'date_format:Y-m-d'],
            'au' => ['required', 'date_format:Y-m-d', 'after_or_equal:du'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['au.after_or_equal' => __('bureaux.errors.periode')];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('bureaux.reservation_fields');
    }
}
