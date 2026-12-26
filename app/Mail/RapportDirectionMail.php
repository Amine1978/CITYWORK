<?php

namespace App\Mail;

use App\Models\Centre;
use App\Services\Direction\PeriodeDirection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Rapport de direction d'un mois : chiffres clés dans le message, rapport complet en PDF.
 */
class RapportDirectionMail extends Mailable
{
    /**
     * @param  array<string, mixed>  $synthese
     */
    public function __construct(public PeriodeDirection $periode, public array $synthese, private readonly string $pdf, private readonly string $fichier) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('direction.mail.subject', [
            'mois' => mb_strtolower($this->periode->moisLabel()), 'centre' => Centre::current()->nom,
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.rapport-direction', with: [
            'p' => $this->periode,
            's' => $this->synthese,
            'centre' => Centre::current(),
            'lien' => route('direction.index', ['mois' => $this->periode->cle()]),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, $this->fichier)->withMime('application/pdf')];
    }
}
