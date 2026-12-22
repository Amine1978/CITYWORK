<?php

namespace App\Http\Controllers;

use App\Services\Marque;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert le logo du centre (page de connexion, portail, e-mails). Public : un logo n'est
 * pas confidentiel. En-tête CSP « sandbox » : un SVG ouvert directement ne peut rien exécuter.
 */
class LogoController extends Controller
{
    public function __invoke(Marque $marque, string $variante): BinaryFileResponse
    {
        abort_unless(in_array($variante, Marque::VARIANTES, true), 404);
        $chemin = $marque->chemin($variante) ?? abort(404);

        return response()->file($chemin, [
            'Content-Type' => $marque->mime($chemin),
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
