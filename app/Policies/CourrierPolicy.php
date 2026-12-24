<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Courrier;
use App\Models\User;

class CourrierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CourrierVoir->value);
    }

    public function view(User $user, Courrier $model): bool
    {
        if ($user->estCompteClient()) {
            return $user->client_id === $model->client_id;
        }

        return $user->can(Permission::CourrierVoir->value);
    }

    /** Demande de numérisation : l'accueil, ou le client pour son propre pli. */
    public function demanderScan(User $user, Courrier $model): bool
    {
        return $user->estCompteClient() ? $user->client_id === $model->client_id : $user->can(Permission::CourrierGerer->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CourrierGerer->value);
    }

    public function update(User $user, Courrier $model): bool
    {
        return $user->can(Permission::CourrierGerer->value);
    }

    public function delete(User $user, Courrier $model): bool
    {
        return $user->can(Permission::CourrierGerer->value);
    }
}
