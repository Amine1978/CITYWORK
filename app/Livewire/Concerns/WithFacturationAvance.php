<?php

namespace App\Livewire\Concerns;

use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\StatutContrat;
use App\Exceptions\MoisDejaFactures;
use App\Models\Contrat;
use App\Models\Facture;
use App\Support\Money;
use App\Support\Totaux;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * « Facturer à l'avance » : une pièce pour plusieurs mois d'un contrat, à tout moment.
 * Le composant doit utiliser le trait Toasts.
 *
 * @property-read Contrat|null $avanceContrat
 * @property-read Collection<int, Contrat> $avanceContrats
 * @property-read list<string> $avanceMoisDisponibles
 * @property-read array{mois: list<string>, totaux: Totaux, ht: Money}|null $avanceApercu
 */
trait WithFacturationAvance
{
    public ?int $avanceContratId = null;

    public string $avanceDu = '';

    public string $avanceAu = '';

    public bool $showAvanceModal = false;

    public function confirmAvance(int $contratId): void
    {
        $this->authorize('create', Facture::class);
        $this->avanceContratId = Contrat::query()->findOrFail($contratId)->id;
        $this->resetErrorBag(['avanceDu', 'avanceAu']);
        $this->reinitialiserAvance();
        $this->showAvanceModal = true;
    }

    public function updatedAvanceContratId(): void
    {
        $this->resetErrorBag(['avanceDu', 'avanceAu']);
        $this->reinitialiserAvance();
    }

    public function updatedAvanceDu(): void
    {
        if ($this->avanceAu < $this->avanceDu) {
            $this->avanceAu = $this->avanceDu;
        }
        unset($this->avanceApercu);
    }

    private function reinitialiserAvance(): void
    {
        unset($this->avanceContrat, $this->avanceContrats, $this->avanceMoisDisponibles, $this->avanceApercu);
        $mois = $this->avanceMoisDisponibles;
        $this->avanceDu = $mois[0] ?? '';
        $this->avanceAu = $mois[0] ?? '';
    }

    #[Computed]
    public function avanceContrat(): ?Contrat
    {
        return $this->avanceContratId
            ? Contrat::query()->with(['formule', 'client:id,raison_sociale'])->find($this->avanceContratId)
            : null;
    }

    /**
     * Contrats du même client pas encore terminés (en cours, renouvelés ou à venir).
     *
     * @return Collection<int, Contrat>
     */
    #[Computed]
    public function avanceContrats(): Collection
    {
        $contrat = $this->avanceContrat;
        if (! $contrat) {
            return new Collection;
        }

        return Contrat::query()->with('formule:id,nom')->where('client_id', $contrat->client_id)
            ->where('statut', '!=', StatutContrat::Annule->value)
            ->where(fn ($q) => $q->whereDate('date_fin', '>=', today()->startOfMonth()->toDateString())->orWhere('id', $contrat->id))
            ->orderBy('date_debut')->get();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function avanceMoisDisponibles(): array
    {
        return $this->avanceContrat ? app(FacturerAbonnements::class)->moisFacturables($this->avanceContrat) : [];
    }

    /**
     * @return array{mois: list<string>, totaux: Totaux, ht: Money}|null
     */
    #[Computed]
    public function avanceApercu(): ?array
    {
        if (! $this->avanceContrat || ! $this->moisValide($this->avanceDu) || ! $this->moisValide($this->avanceAu) || $this->avanceAu < $this->avanceDu) {
            return null;
        }
        $mois = FacturerAbonnements::moisEntre($this->moisDate($this->avanceDu), $this->moisDate($this->avanceAu));
        $prix = [];
        foreach ($mois as $m) {
            foreach (FacturerAbonnements::lignesDuMois($this->avanceContrat, $m) as $l) {
                $prix[] = $l['prix_unitaire']->times($l['quantite']);
            }
        }
        $totaux = Totaux::calculer($prix);

        return ['mois' => $mois, 'totaux' => $totaux, 'ht' => $totaux->ht];
    }

    public function facturerAvance(FacturerAbonnements $action): void
    {
        $this->authorize('create', Facture::class);
        $contrat = $this->avanceContrat;
        if (! $contrat) {
            return;
        }
        if (! $this->moisValide($this->avanceDu)) {
            $this->addError('avanceDu', __('factures.avance.errors.month'));

            return;
        }
        if (! $this->moisValide($this->avanceAu)) {
            $this->addError('avanceAu', __('factures.avance.errors.month'));

            return;
        }

        try {
            $facture = $action->facturerPeriode($contrat, $this->moisDate($this->avanceDu), $this->moisDate($this->avanceAu));
        } catch (MoisDejaFactures|DomainException $e) {
            $this->addError('avanceAu', $e->getMessage());

            return;
        }

        $this->showAvanceModal = false;
        $n = $facture->moisCouverts()->count();
        session()->flash('toast', ['type' => 'success', 'title' => __('factures.avance.done', ['numero' => $facture->numero]),
            'message' => trans_choice('factures.avance.done_text', $n, ['count' => $n, 'mois' => $facture->moisLabel()])]);
        $this->redirectRoute('factures.show', $facture);
    }

    private function moisValide(string $mois): bool
    {
        return $this->avanceContrat !== null && in_array($mois, app(FacturerAbonnements::class)->moisDuContrat($this->avanceContrat), true);
    }

    private function moisDate(string $mois): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $mois) ?: CarbonImmutable::today();
    }
}
