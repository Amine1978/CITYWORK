<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/**
 * Trace les connexions dans le journal d'audit.
 */
class RecordLogin
{
    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        activity('securite')
            ->causedBy($event->user)
            ->performedOn($event->user)
            ->withProperties(['ip' => request()->ip()])
            ->log('Connexion');
    }

    public function handleFailed(Failed $event): void
    {
        activity('securite')
            ->withProperties([
                'email' => $event->credentials['email'] ?? null,
                'ip' => request()->ip(),
            ])
            ->log('Échec de connexion');
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            activity('securite')->causedBy($event->user)->performedOn($event->user)->log('Déconnexion');
        }
    }
}
