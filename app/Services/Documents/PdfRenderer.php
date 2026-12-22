<?php

namespace App\Services\Documents;

use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rend un gabarit Blade en PDF A4 avec DomPDF. Les gabarits (pièces, actes) sont les mêmes
 * que ceux de l'aperçu : la mise en page en tableaux et le CSS intégré suffisent à DomPDF.
 */
final class PdfRenderer
{
    /**
     * @param  array<string, mixed>  $donnees
     */
    public function contenu(string $vue, array $donnees, string $titre): string
    {
        return Pdf::loadView('documents.pdf', ['vue' => $vue, 'donnees' => $donnees, 'titre' => $titre])
            ->setPaper('a4')
            ->setOption([
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isFontSubsettingEnabled' => true,
                'isHtml5ParserEnabled' => true,
                'dpi' => 96,
            ])
            ->output();
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function telecharger(string $vue, array $donnees, string $titre, string $fichier): Response
    {
        $pdf = $this->contenu($vue, $donnees, $titre);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$fichier.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
