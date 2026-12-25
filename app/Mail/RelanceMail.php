<?php

namespace App\Mail;

use App\Models\Centre;
use App\Models\Relance;
use App\Services\Documents\PdfRenderer;
use App\Services\PaiementsEnLigne;
use App\Support\Documents;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Relance d'une facture impayée, avec la facture en PDF. Le texte (objet et message) est
 * celui validé à l'écran et enregistré dans la relance. Envoyée par le job EnvoyerRelance.
 */
class RelanceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Relance $relance) {}

    public function envelope(): Envelope
    {
        $centre = Centre::current();

        return new Envelope(
            subject: $this->relance->objet,
            replyTo: $centre->email ? [new Address($centre->email, $centre->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.relance',
            with: [
                'paragraphes' => preg_split('/\R{2,}/', trim($this->relance->message)) ?: [],
                'centre' => Centre::current(),
                'lienPaiement' => $this->lienPaiement(),
            ],
        );
    }

    private function lienPaiement(): ?string
    {
        $paiements = app(PaiementsEnLigne::class);
        $facture = $this->relance->facture;

        return $paiements->lienDansEmails() && $paiements->payable($facture) ? $paiements->lien($facture) : null;
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $facture = $this->relance->facture;
        $doc = Documents::facture($facture);

        return [
            Attachment::fromData(fn () => app(PdfRenderer::class)->contenu('documents.piece', ['doc' => $doc], $doc['title']), $facture->numero.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
