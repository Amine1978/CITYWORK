<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Client;
use App\Models\User;

class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ClientsVoir->value);
    }

    public function view(User $user, Client $model): bool
    {
        return $user->can(Permission::ClientsVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ClientsGerer->value);
    }

    public function update(User $user, Client $model): bool
    {
        return $user->can(Permission::ClientsGerer->value);
    }

    public function delete(User $user, Client $model): bool
    {
        return $user->can(Permission::ClientsSupprimer->value);
    }
}
