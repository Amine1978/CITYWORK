<?php

namespace App\Notifications;

use App\Models\Centre;
use App\Models\Courrier;
use App\Support\Fmt;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avis au client : un courrier ou un colis l'attend à l'accueil.
 */
class CourrierRecu extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Courrier $courrier, public bool $scan = false) {}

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
        $courrier = $this->courrier->loadMissing('client');

        $mail = (new MailMessage)
            ->subject(__($this->scan ? 'courrier.mail.subject_scan' : 'courrier.mail.subject', ['type' => $courrier->type->label(), 'centre' => $centre->nom]))
            ->greeting(__('courrier.mail.greeting', ['name' => $courrier->client->contact ?: $courrier->client->raison_sociale]))
            ->line(__('courrier.mail.line', ['type' => mb_strtolower($courrier->type->label()), 'date' => Fmt::date($courrier->recu_le)]));

        if ($courrier->expediteur) {
            $mail->line(__('courrier.mail.sender', ['expediteur' => $courrier->expediteur]));
        }
        if ($this->scan) {
            $mail->line(__('courrier.mail.scan'))->action(__('courrier.mail.scan_button'), route('portal.courrier'));
        }
        if ($centre->horaires) {
            $mail->line(__('courrier.mail.hours', ['horaires' => $centre->horaires]));
        }

        return $mail->salutation(__('courrier.mail.salutation', ['centre' => $centre->nom]));
    }
}
