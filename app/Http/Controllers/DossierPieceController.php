<?php

namespace App\Http\Controllers;

use App\Models\DossierPiece;
use App\Services\Dossiers;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fichier d'une pièce du dossier de domiciliation (disque privé), affiché dans le navigateur.
 */
class DossierPieceController extends Controller
{
    public function __invoke(DossierPiece $piece): StreamedResponse
    {
        Gate::authorize('view', $piece);
        $disque = Storage::disk(Dossiers::DISQUE);
        abort_unless($disque->exists($piece->fichier), 404);
        activity('dossiers')->performedOn($piece)->log('Pièce consultée');

        return $disque->response($piece->fichier, $piece->nom_original, [
            'Content-Type' => $piece->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
