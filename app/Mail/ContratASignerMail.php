<?php

namespace App\Mail;

use App\Models\Centre;
use App\Models\SignatureContrat;
use App\Support\Fmt;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Invitation à signer un contrat : lien personnel (le jeton n'est jamais stocké en clair).
 */
class ContratASignerMail extends Mailable
{
    public function __construct(public SignatureContrat $signature, public string $lien) {}

    public function envelope(): Envelope
    {
        $centre = Centre::current();

        return new Envelope(
            subject: __('signatures.mail.invite_subject', ['titre' => $this->signature->acte['title'], 'centre' => $centre->nom]),
            replyTo: $centre->email ? [new Address($centre->email, $centre->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.signature-invitation', with: [
            'acte' => $this->signature->acte,
            'lien' => $this->lien,
            'expire' => Fmt::date($this->signature->expire_le),
            'centre' => Centre::current(),
        ]);
    }
}
