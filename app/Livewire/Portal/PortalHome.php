<?php

namespace App\Livewire\Portal;

use App\Actions\Contrats\ResilierContrat;
use App\Enums\StatutCourrier;
use App\Livewire\Concerns\Toasts;
use App\Models\Avenant;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Courrier;
use App\Models\Facture;
use App\Models\Occupation;
use App\Models\Reglement;
use App\Models\SignatureContrat;
use App\Services\Annulation\DevisAnnulation;
use App\Services\Annulations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Portail client : contrat et bureau, reste à payer, factures ouvertes, derniers
 * règlements, courrier à retirer, attestation. Toutes les requêtes passent par le scope
 * du portail (données du client connecté uniquement).
 */
#[Title('Mon espace')]
class PortalHome extends Component
{
    use Toasts;

    public ?int $annulerBureauId = null;

    public bool $showAnnulerBureau = false;

    public bool $showResiliation = false;

    public string $resSouhaitee = '';

    public string $resMotif = '';

    public function ouvrirResiliation(): void
    {
        $contrat = $this->contratCourant();
        abort_if($contrat === null, 404);
        $this->authorize('demanderResiliation', $contrat);
        $this->resSouhaitee = $contrat->sortieAuPlusTot()->toDateString();
        $this->resMotif = '';
        $this->resetValidation();
        $this->showResiliation = true;
    }

    public function demanderResiliation(ResilierContrat $action): void
    {
        $contrat = $this->contratCourant();
        abort_if($contrat === null, 404);
        $this->authorize('demanderResiliation', $contrat);
        $this->validate([
            'resSouhaitee' => ['required', 'date'],
            'resMotif' => ['nullable', 'string', 'max:255'],
        ], attributes: ['resSouhaitee' => __('resiliations.portal.souhaitee'), 'resMotif' => __('resiliations.portal.motif')]);
        try {
            $action->demander($contrat, CarbonImmutable::parse($this->resSouhaitee), $this->resMotif);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['resSouhaitee' => $e->getMessage()]);
        }
        $this->showResiliation = false;
        $this->toast('success', __('resiliations.portal.sent'), __('resiliations.portal.sent_text'));
    }

    private function contratCourant(): ?Contrat
    {
        return Client::query()->with('contratCourant')->first()?->contratCourant;
    }

    public function demanderAnnulationBureau(int $id): void
    {
        Occupation::query()->findOrFail($id); // scope du portail : les siennes seulement
        $this->annulerBureauId = $id;
        $this->showAnnulerBureau = true;
    }

    public function devisAnnulationBureau(): ?DevisAnnulation
    {
        $o = $this->annulerBureauId ? Occupation::query()->with(['bureau', 'contrat'])->find($this->annulerBureauId) : null;

        return $o ? app(Annulations::class)->devisBureau($o, parLeClient: true) : null;
    }

    public function annulerBureau(Annulations $annulations): void
    {
        $o = Occupation::query()->findOrFail((int) $this->annulerBureauId); // scope du portail
        try {
            $annulation = $annulations->annulerBureau($o, parLeClient: true);
        } catch (DomainException $e) {
            $this->toast('error', __('annulations.title'), $e->getMessage());

            return;
        }
        $this->showAnnulerBureau = false;
        $this->annulerBureauId = null;
        $this->toast('success', __('annulations.done'), $annulation->frais->isZero()
            ? __('annulations.portal_free')
            : __('annulations.portal_fees', ['montant' => $annulation->frais->format()]));
    }

    public function render(): View
    {
        $client = Client::query()->with(['contratCourant.formule', 'contratCourant.bureau', 'contratCourant.derniereSignature', 'contratCourant.depot.mouvements'])->first();
        $ouvertes = Facture::query()->ouvertes()->orderBy('echeance')->get();
        $contrat = $client?->contratCourant;
        // Période issue d'un avenant : le contrat signé est celui d'origine.
        $signe = $contrat?->issu_avenant_id ? $contrat->origine()->derniereSignature : $contrat?->derniereSignature;

        return view('livewire.portal.portal-home', [
            'client' => $client,
            'contrat' => $contrat,
            'contratSigne' => $signe?->estSignee() ? $signe : null,
            'avenants' => Avenant::query()->with('derniereSignature')->whereIn('statut', [Avenant::ENVOYE, Avenant::SIGNE, Avenant::APPLIQUE])
                ->orderByDesc('id')->limit(10)->get(),
            'ouvertes' => $ouvertes,
            'reste' => Money::ofMillimes($ouvertes->sum(fn (Facture $f) => $f->reste()->millimes)),
            'retard' => $ouvertes->filter(fn (Facture $f) => $f->estEnRetard())->count(),
            'reglements' => Reglement::query()->with('facture:id,numero')->latest('date')->latest('id')->limit(5)->get(),
            'aSigner' => SignatureContrat::query()->where('statut', SignatureContrat::ENVOYEE)->where('expire_le', '>', now())->latest('id')->get(),
            'bureauxAVenir' => Occupation::query()->with('bureau:id,intitule')->whereDate('du', '>', today()->toDateString())->orderBy('du')->get(),
            'courriers' => Courrier::query()->where('statut', StatutCourrier::Recu->value)->latest('recu_le')->get(),
        ])->layout('components.layouts.portal');
    }
}
