<?php

namespace App\Livewire\Forms;

use App\Models\Bureau;
use App\Models\Contrat;
use App\Models\Formule;
use App\Rules\MoneyAmount;
use App\Services\Reservations;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Formule, période, prix négocié et bureau d'un contrat.
 */
class ContratForm extends Form
{
    public ?int $contratId = null;

    public ?int $occupationId = null;

    public string $formule_id = '';

    public string $date_debut = '';

    public string $date_fin = '';

    public string $prix_mensuel = '';

    public string $bureau_id = '';

    public function blank(): void
    {
        $this->reset();
        $debut = CarbonImmutable::today();
        $this->date_debut = $debut->toDateString();
        $this->date_fin = $debut->addMonthsNoOverflow(12)->subDay()->toDateString();
        $this->resetErrorBag();
    }

    public function edit(Contrat $contrat): void
    {
        $this->contratId = $contrat->id;
        $this->occupationId = $contrat->occupation?->id;
        $this->formule_id = (string) $contrat->formule_id;
        $this->date_debut = $contrat->date_debut->toDateString();
        $this->date_fin = $contrat->date_fin->toDateString();
        $this->prix_mensuel = $contrat->prix_mensuel?->toInput() ?? '';
        $this->bureau_id = (string) ($contrat->bureau_id ?? '');
        $this->resetErrorBag();
    }

    public function formule(): ?Formule
    {
        return $this->formule_id !== '' ? Formule::query()->find((int) $this->formule_id) : null;
    }

    public function periodeValide(): bool
    {
        try {
            return CarbonImmutable::parse($this->date_debut)->lessThanOrEqualTo(CarbonImmutable::parse($this->date_fin));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Bureaux libres sur la période saisie (la réservation du contrat modifié est ignorée).
     *
     * @return Collection<int, Bureau>
     */
    public function bureauxLibres(): Collection
    {
        if (! $this->periodeValide()) {
            return new Collection;
        }

        return app(Reservations::class)->libres(
            CarbonImmutable::parse($this->date_debut),
            CarbonImmutable::parse($this->date_fin),
            $this->occupationId,
        );
    }

    /**
     * @return array{formule_id: int, date_debut: string, date_fin: string, bureau_id: int|null, prix_mensuel: string|null}
     */
    public function payload(): array
    {
        return [
            'formule_id' => (int) $this->formule_id,
            'date_debut' => $this->date_debut,
            'date_fin' => $this->date_fin,
            'bureau_id' => $this->bureau_id !== '' ? (int) $this->bureau_id : null,
            'prix_mensuel' => filled($this->prix_mensuel) ? $this->prix_mensuel : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'formule_id' => ['required', 'integer', 'exists:formules,id'],
            'date_debut' => ['required', 'date_format:Y-m-d'],
            'date_fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
            'prix_mensuel' => ['nullable', new MoneyAmount(0, 1_000_000_000)],
            'bureau_id' => ['nullable', 'integer', 'exists:bureaux,id'],
        ];
    }

    /**
     * Valide la saisie, puis exige un bureau si la formule en réserve un et qu'au moins
     * un bureau est libre sur la période.
     *
     * @return array<string, mixed>
     */
    public function validerTout(): array
    {
        $data = $this->validate();

        if ($this->bureau_id === '' && $this->formule()?->reserve_bureau && $this->bureauxLibres()->isNotEmpty()) {
            throw ValidationException::withMessages([
                $this->getPropertyName().'.bureau_id' => __('contrats.errors.bureau_requis'),
            ]);
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['date_fin.after_or_equal' => __('contrats.errors.periode')];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('contrats.fields');
    }
}
