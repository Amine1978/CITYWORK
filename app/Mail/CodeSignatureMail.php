<?php

namespace App\Mail;

use App\Models\Centre;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Code à usage unique qui confirme l'adresse e-mail du signataire.
 */
class CodeSignatureMail extends Mailable
{
    public function __construct(public string $code, public string $titre) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('signatures.mail.code_subject', ['code' => $this->code]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.signature-code', with: [
            'code' => $this->code,
            'titre' => $this->titre,
            'minutes' => (int) config('citywork.signature.code_minutes'),
            'centre' => Centre::current(),
        ]);
    }
}
