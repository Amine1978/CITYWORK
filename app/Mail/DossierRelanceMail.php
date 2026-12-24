<?php

namespace App\Mail;

use App\Models\Centre;
use App\Models\Client;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Relance du dossier de domiciliation : pièces manquantes, refusées ou à renouveler.
 */
class DossierRelanceMail extends Mailable
{
    /**
     * @param  list<array{nom: string, statut: string, expire_le: CarbonImmutable|null, motif: string|null}>  $pieces
     */
    public function __construct(public Client $client, public array $pieces) {}

    public function envelope(): Envelope
    {
        $centre = Centre::current();

        return new Envelope(
            subject: __('dossiers.mail.subject', ['centre' => $centre->nom]),
            replyTo: $centre->email ? [new Address($centre->email, $centre->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.dossier-relance', with: [
            'client' => $this->client,
            'pieces' => $this->pieces,
            'centre' => Centre::current(),
            'lien' => route('portal.dossier'),
        ]);
    }
}
