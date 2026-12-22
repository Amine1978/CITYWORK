<?php

namespace App\Mail;

use App\Models\Centre;
use App\Models\SignatureContrat;
use App\Support\Fmt;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Storage;

/**
 * Contrat signé, PDF scellé en pièce jointe (au client, copie au centre).
 */
class ContratSigneMail extends Mailable
{
    public function __construct(public SignatureContrat $signature, public string $fichier) {}

    public function envelope(): Envelope
    {
        $centre = Centre::current();

        return new Envelope(
            subject: __('signatures.mail.signed_subject', ['titre' => $this->signature->acte['title']]),
            replyTo: $centre->email ? [new Address($centre->email, $centre->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.signature-signee', with: [
            'acte' => $this->signature->acte,
            'le' => Fmt::date($this->signature->signee_le ?? now()),
            'signataire' => $this->signature->signataire_nom,
            'centre' => Centre::current(),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $chemin = (string) $this->signature->pdf_chemin;

        return [Attachment::fromData(fn () => (string) Storage::disk('local')->get($chemin), $this->fichier.'.pdf')->withMime('application/pdf')];
    }
}
