<?php

namespace App\Notifications;

use App\Models\Centre;
use App\Models\Visiteur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avis au client : son visiteur est arrivé à l'accueil.
 */
class VisiteurArrive extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Visiteur $visiteur) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $centre = Centre::current();
        $v = $this->visiteur->loadMissing('client');
        $qui = $v->nom.($v->societe ? ' ('.$v->societe.')' : '');

        $mail = (new MailMessage)
            ->subject(__('visiteurs.mail.subject', ['nom' => $qui]))
            ->greeting(__('visiteurs.mail.greeting', ['name' => $v->client?->contact ?: $v->client?->raison_sociale]))
            ->line(__('visiteurs.mail.line', ['nom' => $qui, 'heure' => ($v->arrive_le ?? now())->format('H:i')]));
        if ($v->motif) {
            $mail->line(__('visiteurs.mail.motif', ['motif' => $v->motif]));
        }

        return $mail->salutation(__('courrier.mail.salutation', ['centre' => $centre->nom]));
    }
}
