<?php

namespace App\Livewire\Forms;

use App\Actions\Facturation\CreerDevis;
use App\Enums\Periode;
use App\Models\Client;
use App\Models\Formule;
use App\Models\Prospect;
use App\Rules\MoneyAmount;
use App\Support\Money;
use App\Support\Totaux;
use Carbon\CarbonImmutable;
use Livewire\Form;

class DevisForm extends Form
{
    public string $client_id = '';

    /** Devis adressé à un prospect (sans client) : depuis la fiche du prospect. */
    public string $prospect_id = '';

    public string $formule_id = '';

    public string $periode_du = '';

    public string $periode_au = '';

    public string $quantite = '1';

    public string $unite = 'mois';

    public string $prix_unitaire = '';

    public function blank(?int $clientId = null, ?Prospect $prospect = null): void
    {
        $this->reset();
        $this->resetErrorBag();
        $this->client_id = (string) ($clientId ?? '');
        $this->periode_du = today()->toDateString();
        $this->periode_au = today()->addMonthsNoOverflow(12)->subDay()->toDateString();
        if ($prospect !== null) {
            // Formule et date souhaitées par le prospect.
            $this->prospect_id = (string) $prospect->id;
            $this->formule_id = (string) ($prospect->formule_id ?? '');
            if ($prospect->date_souhaitee !== null && $prospect->date_souhaitee->isFuture()) {
                $this->periode_du = $prospect->date_souhaitee->toDateString();
                $this->periode_au = $prospect->date_souhaitee->addMonthsNoOverflow(12)->subDay()->toDateString();
            }
            $this->proposer();
        }
    }

    /**
     * Propose quantité, unité et prix unitaire d'après la formule, le client et la période.
     */
    public function proposer(): void
    {
        $formule = $this->formule_id !== '' ? Formule::query()->find((int) $this->formule_id) : null;
        if (! $formule) {
            return;
        }
        $client = $this->client_id !== '' ? Client::query()->with('contratCourant.formule')->find((int) $this->client_id) : null;

        $tarif = CreerDevis::tarif($formule, $client);
        $this->unite = $tarif['unite'];
        $this->prix_unitaire = $tarif['prix']->toInput();

        // Une formule à la journée se devise rarement sur un an : on part d'une journée.
        $du = $this->date($this->periode_du);
        $au = $this->date($this->periode_au);
        if ($formule->periode === Periode::Jour && $du && $au && $du->diffInDays($au) > 30) {
            $this->periode_au = $this->periode_du;
        }

        if ($du = $this->date($this->periode_du)) {
            if (($au = $this->date($this->periode_au)) && $au->greaterThanOrEqualTo($du)) {
                $this->quantite = (string) CreerDevis::quantite($formule, $du, $au);
            }
        }
    }

    public function totaux(): ?Totaux
    {
        $pu = Money::tryParse($this->prix_unitaire);
        $q = ctype_digit($this->quantite) ? (int) $this->quantite : 0;

        return $pu && $q > 0 && $q <= 3650 ? Totaux::calculer([$pu->times($q)]) : null;
    }

    private function date(string $value): ?CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::parse($value) : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'client_id' => ['required_without:prospect_id', 'nullable', 'integer', 'exists:clients,id'],
            'prospect_id' => ['nullable', 'integer', 'exists:prospects,id'],
            'formule_id' => ['required', 'integer', 'exists:formules,id'],
            'periode_du' => ['required', 'date_format:Y-m-d'],
            'periode_au' => ['required', 'date_format:Y-m-d', 'after_or_equal:periode_du'],
            'quantite' => ['required', 'integer', 'min:1', 'max:3650'],
            'prix_unitaire' => ['required', new MoneyAmount(1)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['periode_au.after_or_equal' => __('devis.errors.period')];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('devis.fields');
    }
}
