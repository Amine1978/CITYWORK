<?php

namespace App\Notifications;

use App\Models\Centre;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token, public ?string $invitedBy = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $centre = Centre::current()->nom;
        $url = route('invitation.accept', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject(__('users.invitation_mail.subject', ['centre' => $centre]))
            ->greeting(__('users.invitation_mail.greeting', ['name' => $notifiable->name]))
            ->line(__('users.invitation_mail.intro', ['centre' => $centre, 'role' => $notifiable->roleLabel()]))
            ->when($this->invitedBy, fn (MailMessage $m) => $m->line(__('users.invitation_mail.by', ['name' => $this->invitedBy])))
            ->action(__('users.invitation_mail.action'), $url)
            ->line(__('users.invitation_mail.expiry'))
            ->salutation(__('users.invitation_mail.salutation', ['centre' => $centre]));
    }
}
