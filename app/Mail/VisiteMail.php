<?php

namespace App\Mail;

use App\Models\Centre;
use App\Models\Visite;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Visite des locaux : confirmation, modification, rappel la veille ou annulation, avec
 * l'invitation de calendrier (.ics) en pièce jointe.
 */
class VisiteMail extends Mailable
{
    /**
     * @param  'confirmation'|'modification'|'rappel'|'annulation'  $type
     */
    public function __construct(public Visite $visite, public string $type) {}

    public function envelope(): Envelope
    {
        $centre = Centre::current();

        return new Envelope(
            subject: __('prospects.mail.'.$this->type.'.subject', ['centre' => $centre->nom, 'date' => $this->quand()]),
            replyTo: $centre->email ? [new Address($centre->email, $centre->nom)] : [],
        );
    }

    public function content(): Content
    {
        $centre = Centre::current();

        return new Content(markdown: 'mail.visite', with: [
            'type' => $this->type,
            'visite' => $this->visite,
            'prospect' => $this->visite->prospect,
            'centre' => $centre,
            'quand' => $this->quand(),
            'conseiller' => $this->visite->conseiller?->name,
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $centre = Centre::current();
        $ics = $this->visite->ics((string) $centre->adresse, (string) $centre->nom, $this->type === 'annulation' ? 'CANCEL' : 'REQUEST');

        return [Attachment::fromData(fn () => $ics, 'visite.ics')->withMime('text/calendar; charset=utf-8; method='.($this->type === 'annulation' ? 'CANCEL' : 'REQUEST'))];
    }

    private function quand(): string
    {
        return $this->visite->debut->setTimezone('Africa/Tunis')->translatedFormat('l j F Y \à H\hi');
    }
}
