<?php

namespace App\Http\Controllers;

use App\Models\AvisEcheance;
use App\Models\Centre;
use App\Models\Facture;
use App\Models\PaiementEnLigne;
use App\Services\Paiement\Simulation;
use App\Services\PaiementsEnLigne;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Paiement en ligne : lien signé (sans connexion), bouton du portail, retour du
 * prestataire, webhook et page de simulation.
 */
class PaiementController extends Controller
{
    public function __construct(private readonly PaiementsEnLigne $paiements) {}

    private function cible(string $type, int $id): Facture|AvisEcheance
    {
        return match ($type) {
            'facture' => Facture::query()->findOrFail($id),
            'avis' => AvisEcheance::query()->findOrFail($id),
            default => abort(404),
        };
    }

    /** Page du lien de paiement (signé, valable N jours). */
    public function lien(string $type, int $id): View
    {
        $cible = $this->cible($type, $id);

        return view('paiements.lien', [
            'cible' => $cible,
            'montant' => $this->paiements->actif() ? $this->paiements->montantDu($cible) : null,
            'centre' => Centre::current(),
            'prestataire' => $this->paiements->nomPrestataire(),
            'action' => request()->fullUrl(),
        ]);
    }

    /** Envoi vers la page du prestataire depuis le lien signé. */
    public function payerParLien(Request $request, string $type, int $id): RedirectResponse
    {
        return $this->payer($request, $this->cible($type, $id));
    }

    /** Bouton « Payer en ligne » du portail (la portée limite aux pièces du client). */
    public function payerPortail(Request $request, string $type, int $id): RedirectResponse
    {
        return $this->payer($request, $this->cible($type, $id));
    }

    private function payer(Request $request, Facture|AvisEcheance $cible): RedirectResponse
    {
        try {
            [, $url] = $this->paiements->initier($cible, $request->user(), $request->ip());
        } catch (DomainException $e) {
            return back()->with('paiement_erreur', $e->getMessage())
                ->with('toast', ['type' => 'error', 'title' => $e->getMessage(), 'message' => '']);
        }

        return redirect()->away($url);
    }

    /** Retour du client après la page du prestataire : l'état est vérifié chez le prestataire. */
    public function retour(PaiementEnLigne $paiement): View
    {
        try {
            $paiement = $this->paiements->confirmer($paiement);
        } catch (Throwable $e) {
            report($e);
        }
        $paiement->loadMissing('facture:id,numero,nature,client_id');

        return view('paiements.retour', ['paiement' => $paiement, 'centre' => Centre::current()]);
    }

    /**
     * Notification du prestataire. Son contenu n'est jamais cru tel quel : seule la
     * référence sert à retrouver le paiement, dont l'état est relu chez le prestataire.
     */
    public function webhook(Request $request, string $prestataire): Response
    {
        $reference = (string) ($request->input('payment_ref') ?? $request->input('payment_id') ?? $request->input('orderId') ?? $request->input('data.payment_id') ?? '');
        if ($reference !== '') {
            $paiement = PaiementEnLigne::query()->where('prestataire', $prestataire)->where('reference_prestataire', $reference)->first();
            if ($paiement) {
                try {
                    $this->paiements->confirmer($paiement);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return response('OK', 200);
    }

    /** Page de paiement fictive (prestataire « simulation » seulement). */
    public function simulation(PaiementEnLigne $paiement): View
    {
        abort_unless(! app()->isProduction() && $paiement->prestataire === 'simulation' && $paiement->estEnAttente(), 404);

        return view('paiements.simulation', ['paiement' => $paiement, 'centre' => Centre::current()]);
    }

    public function simuler(Request $request, PaiementEnLigne $paiement): RedirectResponse
    {
        abort_unless(! app()->isProduction() && $paiement->prestataire === 'simulation' && $paiement->estEnAttente(), 404);
        Cache::put(Simulation::cle($paiement), $request->input('issue') === 'paye' ? 'paye' : 'echoue', now()->addHour());

        return redirect()->route('paiement.retour', $paiement);
    }
}
