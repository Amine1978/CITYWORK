<?php

namespace App\Livewire\Concerns;

use App\Actions\Contrats\ResilierContrat;
use App\Models\Contrat;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * Bouton « Résilier » : fenêtre avec date de sortie (préavis proposé), motif et aperçu des
 * effets sur la facturation ; traitement des demandes du portail (valider ou refuser).
 * Le composant doit utiliser le trait Toasts.
 *
 * @property-read Contrat|null $resiliant
 * @property-read array<string, mixed>|null $resiliationApercu
 */
trait WithResiliation
{
    public ?int $resiliantId = null;

    public bool $showResiliationModal = false;

    public bool $showRefusModal = false;

    public string $resDemandeLe = '';

    public string $resSortie = '';

    public string $resMotif = '';

    public string $resRefus = '';

    abstract protected function afterResiliation(): void;

    public function confirmResilier(int $id): void
    {
        $contrat = Contrat::query()->findOrFail($id);
        $this->authorize('resilier', $contrat);
        $this->resiliantId = $id;
        $demande = $contrat->resiliationDemandee() && $contrat->resiliation_demandee_le ? $contrat->resiliation_demandee_le : CarbonImmutable::today();
        $this->resDemandeLe = $demande->toDateString();
        $this->resSortie = ($contrat->resiliationDemandee() && $contrat->resiliation_souhaitee ? $contrat->resiliation_souhaitee : $contrat->sortieAuPlusTot($demande))->toDateString();
        $this->resMotif = (string) $contrat->resiliation_motif;
        $this->resetValidation();
        unset($this->resiliant, $this->resiliationApercu);
        $this->showResiliationModal = true;
    }

    public function updatedResDemandeLe(): void
    {
        $contrat = $this->resiliant;
        if ($contrat && ($d = $this->dateOuNull($this->resDemandeLe))) {
            $this->resSortie = $contrat->sortieAuPlusTot($d)->toDateString();
        }
        unset($this->resiliationApercu);
    }

    public function updatedResSortie(): void
    {
        unset($this->resiliationApercu);
    }

    #[Computed]
    public function resiliant(): ?Contrat
    {
        return $this->resiliantId
            ? Contrat::query()->with(['formule', 'bureau:id,intitule', 'client:id,raison_sociale', 'depot.mouvements'])->find($this->resiliantId)
            : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function resiliationApercu(): ?array
    {
        $contrat = $this->resiliant;
        $sortie = $this->dateOuNull($this->resSortie);
        if (! $contrat || ! $sortie || $sortie->lt($contrat->date_debut) || $sortie->gt($contrat->date_fin)) {
            return null;
        }
        $demande = $this->dateOuNull($this->resDemandeLe) ?? CarbonImmutable::today();

        return [
            'au_plus_tot' => $contrat->sortieAuPlusTot($demande),
            'anticipee' => $sortie->lt($contrat->sortieAuPlusTot($demande)),
            'effets' => app(ResilierContrat::class)->effets($contrat, $sortie),
            'depot' => $contrat->depot && ! $contrat->depot->estSolde() ? $contrat->depot->solde() : Money::zero(),
        ];
    }

    public function resilier(ResilierContrat $action): void
    {
        $contrat = Contrat::query()->findOrFail($this->resiliantId);
        $this->authorize('resilier', $contrat);
        $this->validate([
            'resDemandeLe' => ['required', 'date'],
            'resSortie' => ['required', 'date', 'after_or_equal:'.$contrat->date_debut->toDateString(), 'before_or_equal:'.$contrat->date_fin->toDateString()],
            'resMotif' => ['nullable', 'string', 'max:255'],
        ], attributes: ['resDemandeLe' => __('resiliations.demande_le'), 'resSortie' => __('resiliations.sortie'), 'resMotif' => __('resiliations.motif')]);

        try {
            $r = $action->handle($contrat, CarbonImmutable::parse($this->resSortie), trim($this->resMotif), demandeLe: CarbonImmutable::parse($this->resDemandeLe));
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['resSortie' => $e->getMessage()]);
        }
        $this->showResiliationModal = false;
        $texte = __('resiliations.done_text', ['date' => Fmt::date($r['contrat']->date_fin)]);
        foreach ($r['avoirs'] as $avoir) {
            $texte .= ' '.__('resiliations.toast_credit', ['numero' => $avoir->numero, 'montant' => $avoir->net->format()]);
        }
        foreach ($r['refacturees'] as $piece) {
            $texte .= ' '.__('resiliations.toast_rebilled', ['numero' => $piece->numero]);
        }
        $this->toast('success', __('resiliations.done'), $texte);
        $this->resiliantId = null;
        $this->afterResiliation();
    }

    public function confirmRefus(int $id): void
    {
        $contrat = Contrat::query()->findOrFail($id);
        $this->authorize('resilier', $contrat);
        $this->resiliantId = $id;
        $this->resRefus = '';
        $this->resetValidation();
        $this->showRefusModal = true;
    }

    public function refuserResiliation(ResilierContrat $action): void
    {
        $contrat = Contrat::query()->findOrFail($this->resiliantId);
        $this->authorize('resilier', $contrat);
        $this->validate(['resRefus' => ['required', 'string', 'max:255']], attributes: ['resRefus' => __('resiliations.refuse_reason')]);
        try {
            $action->refuser($contrat, $this->resRefus);
        } catch (DomainException $e) {
            $this->toast('error', __('resiliations.refuse'), $e->getMessage());

            return;
        }
        $this->showRefusModal = false;
        $this->toast('success', __('resiliations.refused'));
        $this->resiliantId = null;
        $this->afterResiliation();
    }

    private function dateOuNull(string $valeur): ?CarbonImmutable
    {
        try {
            return $valeur !== '' ? CarbonImmutable::parse($valeur)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
