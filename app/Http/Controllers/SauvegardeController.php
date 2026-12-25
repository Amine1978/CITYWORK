<?php

namespace App\Http\Controllers;

use App\Models\Sauvegarde;
use App\Models\SauvegardeDestination;
use App\Services\Sauvegardes\Destinations\Fabrique;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Téléchargement des archives, récupération automatique par un PC (jeton) et connexion
 * OAuth des destinations cloud.
 */
class SauvegardeController extends Controller
{
    /** Téléchargement depuis l'interface (droit « Sauvegardes »). */
    public function telecharger(Sauvegarde $sauvegarde): BinaryFileResponse
    {
        abort_unless($sauvegarde->disponible(), 404);
        activity('sauvegardes')->event('downloaded')->withProperties(['fichier' => $sauvegarde->fichier])
            ->log(__('sauvegardes.log_download', ['fichier' => $sauvegarde->fichier]));

        return $this->fichier($sauvegarde);
    }

    /**
     * Dernière archive pour un PC (script planifié) : jeton dans l'en-tête Authorization
     * (Bearer). Réponse 404 pour un jeton inconnu, sans indiquer pourquoi.
     */
    public function recuperer(Request $request): BinaryFileResponse
    {
        $jeton = (string) $request->bearerToken();
        $destination = $jeton === '' ? null : SauvegardeDestination::query()
            ->where('type', 'pc')->where('actif', true)->where('jeton_hash', hash('sha256', $jeton))->first();
        abort_if($destination === null, 404);

        $sauvegarde = Sauvegarde::query()->where('statut', Sauvegarde::REUSSIE)->orderByDesc('id')->get()
            ->first(fn (Sauvegarde $s) => $s->disponible());
        abort_if($sauvegarde === null, 404);

        $destination->update(['derniere_copie_le' => now(), 'dernier_statut' => 'ok', 'dernier_message' => $sauvegarde->fichier]);

        return $this->fichier($sauvegarde);
    }

    /** Vers la page d'autorisation du fournisseur (Google, Dropbox, Microsoft). */
    public function connecter(Request $request, SauvegardeDestination $destination, Fabrique $fabrique): RedirectResponse
    {
        abort_unless($destination->estOauth(), 404);
        $nonce = Str::random(32);
        $request->session()->put('sauvegardes.oauth', $nonce);
        $etat = Crypt::encryptString((string) json_encode(['id' => $destination->id, 'nonce' => $nonce]));

        return redirect()->away($fabrique->oauth($destination)->lienAutorisation(route('sauvegardes.oauth'), $etat));
    }

    /** Retour du fournisseur : le code est échangé contre un jeton de rafraîchissement. */
    public function retourOauth(Request $request, Fabrique $fabrique): RedirectResponse
    {
        try {
            $etat = json_decode(Crypt::decryptString((string) $request->query('state')), true);
        } catch (Throwable) {
            $etat = null;
        }
        $nonce = $request->session()->pull('sauvegardes.oauth');
        abort_unless(is_array($etat) && is_string($nonce) && hash_equals($nonce, (string) ($etat['nonce'] ?? '')), 403);
        $destination = SauvegardeDestination::query()->findOrFail((int) $etat['id']);

        if ($request->filled('error') || ! $request->filled('code')) {
            $toast = ['type' => 'error', 'title' => __('sauvegardes.oauth.refuse'), 'message' => (string) $request->query('error_description', $request->query('error', ''))];
        } else {
            try {
                $fabrique->oauth($destination)->connecter((string) $request->query('code'), route('sauvegardes.oauth'));
                $toast = ['type' => 'success', 'title' => __('sauvegardes.oauth.connecte', ['nom' => $destination->nom]), 'message' => ''];
            } catch (Throwable $e) {
                $toast = ['type' => 'error', 'title' => __('sauvegardes.oauth.refuse'), 'message' => $e->getMessage()];
            }
        }
        session()->flash('toast', $toast);

        return redirect()->route('sauvegardes.index');
    }

    private function fichier(Sauvegarde $sauvegarde): BinaryFileResponse
    {
        return response()->download($sauvegarde->chemin(), (string) $sauvegarde->fichier, [
            'Content-Type' => 'application/zip',
            'X-Sauvegarde-Nom' => (string) $sauvegarde->fichier,
            'X-Sauvegarde-Sha256' => (string) $sauvegarde->sha256,
            'Cache-Control' => 'no-store',
        ]);
    }
}
