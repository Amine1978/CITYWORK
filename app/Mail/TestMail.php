<?php

namespace App\Mail;

use App\Models\Centre;
use App\Support\Fmt;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * E-mail de vérification de la configuration SMTP (jamais mis en file d'attente).
 */
class TestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $configuration
     */
    public function __construct(public array $configuration, public ?string $demandeur = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('messagerie.mail.subject', ['centre' => Centre::current()->nom]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.test', with: [
            'centre' => Centre::current(),
            'configuration' => $this->configuration,
            'demandeur' => $this->demandeur,
            'date' => Fmt::dateTime(now()->toImmutable()),
        ]);
    }
}
