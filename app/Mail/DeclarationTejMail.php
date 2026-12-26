<?php

namespace App\Mail;

use App\Models\Centre;
use App\Services\Tej\DeclarationsTej;
use App\Support\Fmt;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Fichier TEJ du mois à déposer, ou certificats à compléter. Sans pièce jointe : le fichier
 * contient des matricules et des CIN, il se télécharge dans l'application.
 */
class DeclarationTejMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $mois, public int $nombre, public int $montant, public ?string $raison = null, public bool $rappel = false) {}

    public function envelope(): Envelope
    {
        $cle = $this->raison !== null ? 'subject_incomplet' : ($this->rappel ? 'subject_rappel' : 'subject');

        return new Envelope(subject: __('tej.mail.'.$cle, ['mois' => mb_strtolower(Fmt::mois($this->mois))]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.declaration-tej', with: [
            'libelle' => mb_strtolower(Fmt::mois($this->mois)), 'total' => Money::ofMillimes($this->montant),
            'echeance' => DeclarationsTej::echeance($this->mois), 'centre' => Centre::current(), 'lien' => route('depenses.tej', ['mois' => $this->mois]),
        ]);
    }
}
