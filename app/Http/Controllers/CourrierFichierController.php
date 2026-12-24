<?php

namespace App\Http\Controllers;

use App\Models\CourrierFichier;
use App\Services\Numerisation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Scan d'un courrier (disque privé), affiché dans le navigateur.
 */
class CourrierFichierController extends Controller
{
    public function __invoke(string $fichier): StreamedResponse
    {
        // Recherche explicite : la portée du portail limite aux scans du client connecté.
        $fichier = CourrierFichier::query()->with('courrier')->findOrFail((int) $fichier);
        Gate::authorize('view', $fichier->courrier);
        $disque = Storage::disk(Numerisation::DISQUE);
        abort_unless($disque->exists($fichier->fichier), 404);

        return $disque->response($fichier->fichier, $fichier->nom_original, [
            'Content-Type' => $fichier->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
