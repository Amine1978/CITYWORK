<?php

namespace App\Http\Controllers;

use App\Models\FactureElectronique;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Téléchargement du XML TEIF d'une pièce : version déposée (à signer avec la clé USB, ou
 * signée) ou version validée par TTN (avec RefTtnVal et signature TTN).
 */
class ElFatooraController extends Controller
{
    public function xml(FactureElectronique $piece, string $version): Response
    {
        $facture = $piece->estAvoir() ? $piece->avoir?->facture : $piece->facture;
        abort_unless($facture !== null, 404);
        Gate::authorize('view', $facture);

        $xml = $version === 'ttn' ? $piece->xml_ttn : $piece->xml;
        abort_if($xml === null || $xml === '', 404);
        $suffixe = match (true) {
            $version === 'ttn' => '-ttn',
            str_contains($xml, 'Id="SigFrs"') => '-signe',
            default => '-a-signer',
        };

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$piece->numero.$suffixe.'.xml"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
