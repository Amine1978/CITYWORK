<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\Client;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Crée un compte (sans mot de passe utilisable) et envoie l'invitation par e-mail.
 */
class InviteUser
{
    /**
     * @param  Client|null  $client  client du compte, pour un accès au portail (rôle client)
     */
    public function handle(string $name, string $email, Role $role, ?User $invitedBy = null, ?Client $client = null): User
    {
        $user = DB::transaction(function () use ($name, $email, $role, $client) {
            $user = User::query()->create([
                'name' => trim($name),
                'email' => Str::lower(trim($email)),
                'password' => Str::password(40),
                'is_active' => true,
                'client_id' => $role === Role::Client ? $client?->id : null,
            ]);
            $user->syncRoles([$role->value]);

            return $user;
        });

        $this->send($user, $invitedBy);

        activity('utilisateurs')->performedOn($user)->causedBy($invitedBy)
            ->withProperties(['role' => $role->value])
            ->log('Invitation envoyée');

        return $user;
    }

    /**
     * (Ré)envoie le lien d'invitation (valable 7 jours).
     */
    public function send(User $user, ?User $invitedBy = null): void
    {
        $token = Password::broker('invitations')->createToken($user);

        $user->notify(new InvitationNotification($token, $invitedBy?->name));
    }
}
