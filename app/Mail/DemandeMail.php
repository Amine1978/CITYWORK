<?php

namespace App\Mail;

use App\Models\Centre;
use App\Models\Demande;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Suivi d'une demande pour le client : reçue, prise en charge, réponse, résolue.
 */
class DemandeMail extends Mailable
{
    /**
     * @param  'recue'|'prise_en_charge'|'reponse'|'resolue'  $type
     */
    public function __construct(public Demande $demande, public string $type, public ?string $texte = null) {}

    public function envelope(): Envelope
    {
        $centre = Centre::current();

        return new Envelope(
            subject: __('demandes.mail.'.$this->type.'.subject', ['reference' => $this->demande->reference(), 'titre' => $this->demande->titre]),
            replyTo: $centre->email ? [new Address($centre->email, $centre->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.demande', with: [
            'type' => $this->type,
            'demande' => $this->demande,
            'texte' => $this->texte,
            'centre' => Centre::current(),
            'lien' => route('portal.demandes.show', $this->demande),
        ]);
    }
}
