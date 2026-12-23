<?php

namespace App\Livewire\Concerns;

use App\Actions\Contrats\RenouvelerContrat;
use App\Actions\Facturation\FacturerAbonnements;
use App\Models\Contrat;
use App\Models\Facture;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use DomainException;
use Livewire\Attributes\Computed;

/**
 * Bouton « Renouveler 12 mois » avec fenêtre de confirmation (aperçu de la période et du prix).
 * Le composant doit utiliser le trait Toasts.
 *
 * @property-read array<string, mixed>|null $renewPreview
 */
trait WithRenouvellement
{
    public ?int $renewingId = null;

    public bool $showRenewModal = false;

    /** Facturer le nouveau contrat tout de suite, du premier mois jusqu'à ce mois. */
    public bool $renewFacturer = false;

    public string $renewJusqua = '';

    abstract protected function afterRenew(): void;

    public function confirmRenew(int $id): void
    {
        $contrat = Contrat::query()->findOrFail($id);
        $this->authorize('renew', $contrat);
        $this->renewingId = $id;
        $this->renewFacturer = $contrat->bureau_id !== null; // bureau : facturé d'office (décochable)
        $this->renewJusqua = '';
        unset($this->renewing, $this->renewPreview);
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

    /**
     * Mois du futur contrat (option « Facturer maintenant »).
     *
     * @return list<string>
     */
    public function renewMois(): array
    {
        $p = $this->renewPreview;

        return $p ? FacturerAbonnements::moisEntre(CarbonImmutable::parse($p['debut']), CarbonImmutable::parse($p['fin'])) : [];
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
        if ($this->renewFacturer && auth()->user()->can('create', Facture::class)) {
            $mois = FacturerAbonnements::moisEntre(CarbonImmutable::parse($resultat->contrat->date_debut), CarbonImmutable::parse($resultat->contrat->date_fin));
            $jusqua = in_array($this->renewJusqua, $mois, true) ? $this->renewJusqua : $mois[0];
            try {
                $piece = app(FacturerAbonnements::class)->facturerPeriode($resultat->contrat, CarbonImmutable::parse($mois[0].'-01'), CarbonImmutable::parse($jusqua.'-01'));
                $periode .= ' '.__('factures.avance.billed_now', ['numero' => $piece->numero]);
            } catch (DomainException $e) {
                $this->toast('error', __('factures.avance.button'), $e->getMessage());
            }
        }
        if ($resultat->avertissement) {
            $this->toast('warning', __('contrats.renewed'), $resultat->avertissement);
        } else {
            $this->toast('success', __('contrats.renewed'), $periode);
        }

        $this->renewingId = null;
        $this->afterRenew();
    }
}
