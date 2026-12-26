<?php

namespace App\Http\Controllers;

use App\Enums\ModeleFacture;
use App\Livewire\Contrats\ContratDocument;
use App\Models\Avenant;
use App\Models\AvisEcheance;
use App\Models\Avoir;
use App\Models\Centre;
use App\Models\Contrat;
use App\Models\DepotGarantie;
use App\Models\DepotMouvement;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\SignatureContrat;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\WordActe;
use App\Services\Documents\WordPiece;
use App\Services\Documents\WordWriter;
use App\Support\Actes;
use App\Support\Documents;
use App\Support\Fmt;
use App\Support\Money;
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

    /**
     * Reçu de restitution d'un dépôt de garantie soldé (PDF).
     */
    public function recuDepot(DepotGarantie $depot): Response
    {
        Gate::authorize('view', $depot);
        abort_unless($depot->estSolde(), 404);
        $depot->load(['client', 'mouvements.facture:id,numero']);
        $centre = Centre::current();
        $rendu = Money::ofMillimes((int) $depot->mouvements->whereIn('type', [DepotMouvement::REMBOURSEMENT, DepotMouvement::TROP_PERCU])->sum(fn (DepotMouvement $m) => $m->montant->millimes));
        $acte = [
            'title' => __('depots.receipt_title'),
            'reference' => __('actes.reference', ['compte' => $depot->client->compte_comptable, 'date' => $depot->solde_le?->format('Ymd')]),
            'ville' => (string) config('citywork.ville'),
            'fait_le' => Fmt::date($depot->solde_le ?? now()),
            'centre' => [
                'nom' => (string) $centre->nom, 'representant' => (string) ($centre->representant_legal ?? ''),
                'matricule_fiscal' => (string) ($centre->matricule_fiscal ?? ''), 'adresse' => (string) ($centre->adresse ?? ''),
                'telephone' => (string) ($centre->telephone ?? ''), 'email' => (string) ($centre->email ?? ''),
            ],
            'client' => (string) $depot->client->raison_sociale,
            'rendu' => $rendu->format(),
        ];
        $this->tracer($depot, $acte['title'], 'pdf');

        return $this->pdf->telecharger('documents.actes.recu-depot', ['acte' => $acte, 'depot' => $depot], $acte['title'],
            'recu-depot-'.$depot->client->compte_comptable.'-'.$depot->solde_le?->format('Ymd'));
    }

    public function acte(Contrat $contrat, string $type, string $format): Response
    {
        Gate::authorize(ContratDocument::droit($type), $contrat);

        $acte = Actes::pour($contrat, $type);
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
     * Avenant : instantané figé à l'envoi pour signature, sinon texte du modèle en vigueur.
     */
    public function avenant(Avenant $avenant, string $format): Response
    {
        Gate::authorize('view', $avenant);
        $avenant->loadMissing(['contrat.client', 'derniereSignature']);
        $sig = $avenant->derniereSignature;
        $acte = $sig !== null && $sig->statut !== SignatureContrat::ANNULEE ? $sig->acte : Actes::avenant($avenant);
        $fichier = Actes::nomFichierAvenant($avenant);
        $this->tracer($avenant->contrat, $acte['title'], $format);

        if ($format === 'pdf') {
            return $this->pdf->telecharger('documents.actes.contrat', ['acte' => $acte], $acte['title'], $fichier);
        }

        $html = view('documents.actes.contrat', ['acte' => $acte])->render();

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
