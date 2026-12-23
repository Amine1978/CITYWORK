<?php

namespace App\Http\Controllers;

use App\Enums\ModeleFacture;
use App\Models\AvisEcheance;
use App\Models\Avoir;
use App\Models\Contrat;
use App\Models\Devis;
use App\Models\Facture;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\WordActe;
use App\Services\Documents\WordPiece;
use App\Services\Documents\WordWriter;
use App\Support\Actes;
use App\Support\Documents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * @phpstan-import-type Doc from Documents
 *
 * Téléchargement des documents en PDF ou en Word (.docx). Chaque document est produit à partir
 * des mêmes données et du même gabarit que son aperçu à l'écran.
 */
class DocumentController extends Controller
{
    public function __construct(
        private readonly PdfRenderer $pdf,
        private readonly WordPiece $wordPiece,
        private readonly WordActe $wordActe,
        private readonly WordWriter $word,
    ) {}

    public function facture(Request $request, Facture $facture, string $format): Response
    {
        Gate::authorize('view', $facture);

        $doc = Documents::facture($facture, $this->modele($request));

        return $this->piece($doc, $facture->numero, $format, $facture);
    }

    public function avoir(Request $request, Avoir $avoir, string $format): Response
    {
        Gate::authorize('view', $avoir->facture);

        $doc = Documents::avoir($avoir, $this->modele($request));

        return $this->piece($doc, $avoir->numero, $format, $avoir);
    }

    public function avisEcheance(Request $request, AvisEcheance $avis, string $format): Response
    {
        Gate::authorize('view', $avis);

        $doc = Documents::avisEcheance($avis, $this->modele($request));

        return $this->piece($doc, $avis->numero, $format, $avis);
    }

    public function devis(Request $request, Devis $devis, string $format): Response
    {
        Gate::authorize('view', $devis);

        $doc = Documents::devis($devis, $this->modele($request));

        return $this->piece($doc, $devis->numero, $format, $devis);
    }

    public function acte(Contrat $contrat, string $type, string $format): Response
    {
        Gate::authorize($type === 'attestation' ? 'attestation' : 'document', $contrat);

        $acte = $type === 'attestation' ? Actes::attestation($contrat) : Actes::contrat($contrat);
        $vue = 'documents.actes.'.$type;
        $fichier = Actes::nomFichier($contrat, $type);
        $this->tracer($contrat, $acte['title'], $format);

        if ($format === 'pdf') {
            return $this->pdf->telecharger($vue, ['acte' => $acte], $acte['title'], $fichier);
        }

        $html = view($vue, ['acte' => $acte])->render();

        return $this->word->telecharger($this->wordActe->construire($html, $acte['title'], $acte['centre']['nom']), $fichier);
    }

    /**
     * @param  Doc  $doc
     */
    private function piece(array $doc, string $numero, string $format, Model $sujet): Response
    {
        $this->tracer($sujet, $doc['title'], $format);

        if ($format === 'pdf') {
            return $this->pdf->telecharger('documents.piece', ['doc' => $doc], $doc['title'], $numero);
        }

        return $this->word->telecharger($this->wordPiece->construire($doc), $numero);
    }

    private function modele(Request $request): ?ModeleFacture
    {
        return ModeleFacture::tryFrom((string) $request->query('modele'));
    }

    private function tracer(Model $sujet, string $titre, string $format): void
    {
        activity('documents')
            ->performedOn($sujet)
            ->withProperties(['format' => $format])
            ->log(__('documents.downloaded', ['document' => $titre, 'format' => strtoupper($format === 'docx' ? 'Word' : $format)]));
    }
}
