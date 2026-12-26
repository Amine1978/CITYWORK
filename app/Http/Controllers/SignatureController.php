<?php

namespace App\Http\Controllers;

use App\Models\Avenant;
use App\Models\Contrat;
use App\Models\SignatureContrat;
use App\Services\SignaturesContrats;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Téléchargement du contrat signé (PDF scellé) : par l'équipe, par le client sur le portail,
 * ou par le lien de signature pendant 30 jours après la signature.
 */
class SignatureController extends Controller
{
    public function __construct(private readonly SignaturesContrats $service) {}

    public function parJeton(string $jeton): Response
    {
        $signature = SignatureContrat::parJeton($jeton);
        abort_unless($signature?->estSignee() && $signature->signee_le?->addDays(30)->isFuture(), 404);

        return $this->reponse($signature);
    }

    public function portail(SignatureContrat $signature): Response
    {
        // Liaison de route sous le scope du portail : seulement les contrats du client connecté.
        abort_unless($signature->estSignee(), 404);

        return $this->reponse($signature);
    }

    public function contrat(Contrat $contrat): Response
    {
        Gate::authorize('document', $contrat);
        $signature = $contrat->signatures()->where('statut', SignatureContrat::SIGNEE)->latest('signee_le')->first();
        abort_if($signature === null, 404);

        return $this->reponse($signature);
    }

    public function avenant(Avenant $avenant): Response
    {
        Gate::authorize('view', $avenant);
        $signature = $avenant->signatures()->where('statut', SignatureContrat::SIGNEE)->latest('signee_le')->first();
        abort_if($signature === null, 404);

        return $this->reponse($signature);
    }

    private function reponse(SignatureContrat $signature): Response
    {
        $signature->loadMissing('contrat.client');
        activity('documents')->performedOn($signature->contrat)->log($signature->avenant_id ? 'Avenant signé téléchargé' : 'Contrat signé téléchargé');

        return response($this->service->pdf($signature), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$this->service->nomFichier($signature).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
