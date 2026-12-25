<?php

namespace App\Mail;

use App\Models\Carnet;
use App\Models\Centre;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Rappel avant l'expiration d'un carnet flex qui garde un solde.
 */
class CarnetExpirationMail extends Mailable
{
    public function __construct(public Carnet $carnet) {}

    public function envelope(): Envelope
    {
        $centre = Centre::current();

        return new Envelope(
            subject: __('flex.mail.subject', ['centre' => $centre->nom]),
            replyTo: $centre->email ? [new Address($centre->email, $centre->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.carnet-expiration', with: [
            'carnet' => $this->carnet,
            'client' => $this->carnet->client,
            'centre' => Centre::current(),
            'lien' => route('portal.flex'),
        ]);
    }
}
