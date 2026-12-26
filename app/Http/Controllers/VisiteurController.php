<?php

namespace App\Http\Controllers;

use App\Models\Centre;
use App\Models\Visiteur;
use App\Services\Marque;
use App\Support\Charte\Charte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Badge visiteur au format carte (86 × 54 mm), à imprimer à l'arrivée.
 */
class VisiteurController extends Controller
{
    public function badge(Visiteur $visiteur, Marque $marque): Response
    {
        Gate::authorize('view', $visiteur);
        abort_if($visiteur->badge === null, 404);
        $visiteur->loadMissing('client:id,raison_sociale');

        $pdf = Pdf::loadView('documents.badge-visiteur', [
            'v' => $visiteur,
            'centre' => Centre::current(),
            'logo' => $marque->dataUri(),
            'couleurs' => Charte::documents(),
        ])->setPaper([0, 0, 243.78, 153.07]) // 86 × 54 mm, paysage
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'dpi' => 96])
            ->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="badge-'.$visiteur->badgeLibelle().'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
