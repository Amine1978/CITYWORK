<?php

namespace App\Mail;

use App\Models\AvisEcheance;
use App\Models\Centre;
use App\Services\Documents\PdfRenderer;
use App\Services\PaiementsEnLigne;
use App\Support\Documents;
use App\Support\Fmt;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Avis d'échéance envoyé au client, avec l'avis en PDF. Envoyé par le job EnvoyerAvisEcheance.
 */
class AvisEcheanceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public AvisEcheance $avis) {}

    public function envelope(): Envelope
    {
        $centre = Centre::current();

        return new Envelope(
            subject: __('avis.mail.subject', ['numero' => $this->avis->numero, 'mois' => $this->avis->moisLabel(), 'centre' => $centre->nom]),
            replyTo: $centre->email ? [new Address($centre->email, $centre->nom)] : [],
        );
    }

    public function content(): Content
    {
        $centre = Centre::current();
        $rib = collect($centre->infos ?? [])->first(fn (array $i) => mb_strtoupper(trim($i['cle'])) === 'RIB')['valeur'] ?? null;

        return new Content(
            markdown: 'mail.avis-echeance',
            with: [
                'avis' => $this->avis,
                'centre' => $centre,
                'contact' => $this->avis->client_snapshot['contact'] ?? null,
                'montant' => $this->avis->net->format(),
                'echeance' => Fmt::date($this->avis->echeance),
                'rib' => $rib,
                'lienPaiement' => $this->lienPaiement(),
            ],
        );
    }

    private function lienPaiement(): ?string
    {
        $paiements = app(PaiementsEnLigne::class);

        return $paiements->lienDansEmails() && $paiements->payable($this->avis) ? $paiements->lien($this->avis) : null;
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $doc = Documents::avisEcheance($this->avis);

        return [
            Attachment::fromData(fn () => app(PdfRenderer::class)->contenu('documents.piece', ['doc' => $doc], $doc['title']), $this->avis->numero.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
