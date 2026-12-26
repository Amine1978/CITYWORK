<?php

namespace App\Http\Controllers;

use App\Models\Centre;
use App\Models\DepenseFichier;
use App\Models\DepensePaiement;
use App\Services\Depenses\Depenses;
use App\Services\Documents\PdfRenderer;
use App\Services\Marque;
use App\Support\Charte\Charte;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Justificatifs des dépenses et attestations de retenue à la source (droit « Consulter les
 * dépenses » vérifié par la route).
 */
class DepenseController extends Controller
{
    public function fichier(DepenseFichier $fichier): StreamedResponse
    {
        $disque = Storage::disk(Depenses::DISQUE);
        abort_unless($disque->exists($fichier->fichier), 404);

        return $disque->response($fichier->fichier, $fichier->nom_original, [
            'Content-Type' => $fichier->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public function retenue(DepensePaiement $paiement, PdfRenderer $pdf, Marque $marque): Response
    {
        abort_unless($paiement->estRetenue(), 404);
        $paiement->load('depense.fournisseur');

        return $pdf->telecharger('documents.retenue-source', [
            'p' => $paiement, 'centre' => Centre::current(), 'logo' => $marque->dataUri(), 'couleurs' => Charte::documents(),
        ], __('depenses.retenues.pdf_title').' '.$paiement->piece(), 'retenue-'.$paiement->piece());
    }
}
