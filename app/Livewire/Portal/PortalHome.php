<?php

namespace App\Livewire\Portal;

use App\Enums\StatutCourrier;
use App\Models\Client;
use App\Models\Courrier;
use App\Models\Facture;
use App\Models\Reglement;
use App\Models\SignatureContrat;
use App\Support\Money;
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
            'courriers' => Courrier::query()->where('statut', StatutCourrier::Recu->value)->latest('recu_le')->get(),
        ])->layout('components.layouts.portal');
    }
}
