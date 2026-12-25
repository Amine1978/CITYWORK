<?php

namespace App\Mail;

use App\Models\Centre;
use App\Models\Prospect;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Alerte au centre : une demande est arrivée par le formulaire public.
 */
class NouveauProspectMail extends Mailable
{
    public function __construct(public Prospect $prospect, public string $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('prospects.mail.nouveau.subject', ['nom' => $this->prospect->libelle()]),
            replyTo: $this->prospect->email ? [new Address($this->prospect->email, $this->prospect->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.nouveau-prospect', with: [
            'prospect' => $this->prospect,
            'texte' => $this->message,
            'centre' => Centre::current(),
            'lien' => route('prospects.show', $this->prospect),
        ]);
    }
}
