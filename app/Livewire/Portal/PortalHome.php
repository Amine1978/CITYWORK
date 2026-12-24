<?php

namespace App\Livewire\Portal;

use App\Enums\StatutCourrier;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Courrier;
use App\Models\Facture;
use App\Models\Occupation;
use App\Models\Reglement;
use App\Models\SignatureContrat;
use App\Services\Annulation\DevisAnnulation;
use App\Services\Annulations;
use App\Support\Money;
use DomainException;
use Illuminate\Contracts\View\View;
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
        $client = Client::query()->with(['contratCourant.formule', 'contratCourant.bureau', 'contratCourant.derniereSignature'])->first();
        $ouvertes = Facture::query()->ouvertes()->orderBy('echeance')->get();

        return view('livewire.portal.portal-home', [
            'client' => $client,
            'contrat' => $client?->contratCourant,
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
