<?php

namespace App\Http\Controllers;

use App\Exports\DirectionExport;
use App\Services\Direction\PeriodeDirection;
use App\Services\Direction\RapportDirection;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rapport de direction : PDF et classeur Excel (accès : droit « direction.voir », par la route).
 */
class DirectionController extends Controller
{
    public function pdf(Request $request, RapportDirection $rapport): Response
    {
        $p = $this->periode($request);
        $this->tracer($p, 'pdf');

        return response($rapport->pdf($p), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$rapport->fichier($p).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function excel(Request $request, RapportDirection $rapport): BinaryFileResponse
    {
        $p = $this->periode($request);
        $this->tracer($p, 'xlsx');

        return Excel::download(new DirectionExport($p, $rapport->complet($p)), $rapport->fichier($p).'.xlsx');
    }

    private function periode(Request $request): PeriodeDirection
    {
        return PeriodeDirection::pour($request->string('mois')->toString(), $request->string('vue', 'annee')->toString());
    }

    private function tracer(PeriodeDirection $p, string $format): void
    {
        activity('exports')->withProperties(['mois' => $p->cle(), 'vue' => $p->vue, 'format' => $format])->log(__('direction.exported'));
    }
}
