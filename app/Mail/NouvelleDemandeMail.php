<?php

namespace App\Mail;

use App\Models\Demande;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Alerte au centre (ou à la personne chargée de la demande) : nouvelle demande du portail,
 * message du client, ou demande rouverte.
 */
class NouvelleDemandeMail extends Mailable
{
    /**
     * @param  'nouvelle'|'message'|'rouverte'  $type
     */
    public function __construct(public Demande $demande, public string $type, public ?string $texte = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('demandes.mail.centre.'.$this->type, [
            'reference' => $this->demande->reference(), 'client' => $this->demande->client->raison_sociale, 'titre' => $this->demande->titre,
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.nouvelle-demande', with: [
            'type' => $this->type,
            'demande' => $this->demande,
            'texte' => $this->texte ?? $this->demande->description,
            'lien' => route('demandes.show', $this->demande),
        ]);
    }
}
