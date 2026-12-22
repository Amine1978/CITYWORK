<?php

namespace App\Livewire\Concerns;

use App\Actions\Contrats\RenouvelerContrat;
use App\Models\Contrat;
use App\Support\Fmt;
use DomainException;
use Livewire\Attributes\Computed;

/**
 * Bouton « Renouveler 12 mois » avec fenêtre de confirmation (aperçu de la période et du prix).
 * Le composant doit utiliser le trait Toasts.
 */
trait WithRenouvellement
{
    public ?int $renewingId = null;

    public bool $showRenewModal = false;

    abstract protected function afterRenew(): void;

    public function confirmRenew(int $id): void
    {
        $contrat = Contrat::query()->findOrFail($id);
        $this->authorize('renew', $contrat);
        $this->renewingId = $id;
        unset($this->renewing);
        $this->showRenewModal = true;
    }

    #[Computed]
    public function renewing(): ?Contrat
    {
        return $this->renewingId
            ? Contrat::query()->with(['formule', 'bureau:id,intitule', 'client:id,raison_sociale'])->find($this->renewingId)
            : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function renewPreview(): ?array
    {
        return $this->renewing ? app(RenouvelerContrat::class)->apercu($this->renewing) : null;
    }

    public function renew(RenouvelerContrat $action): void
    {
        $contrat = Contrat::query()->findOrFail($this->renewingId);
        $this->authorize('renew', $contrat);
        $this->showRenewModal = false;

        try {
            $resultat = $action->handle($contrat);
        } catch (DomainException $e) {
            $this->toast('error', __('contrats.renew_failed'), $e->getMessage());

            return;
        }

        $periode = __('contrats.period', ['du' => Fmt::date($resultat->contrat->date_debut), 'au' => Fmt::date($resultat->contrat->date_fin)]);
        if ($resultat->avertissement) {
            $this->toast('warning', __('contrats.renewed'), $resultat->avertissement);
        } else {
            $this->toast('success', __('contrats.renewed'), $periode);
        }

        $this->renewingId = null;
        $this->afterRenew();
    }
}
