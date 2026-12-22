<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Bureau;
use App\Models\User;

class BureauPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::BureauxVoir->value);
    }

    public function view(User $user, Bureau $model): bool
    {
        return $user->can(Permission::BureauxVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::BureauxGerer->value);
    }

    public function update(User $user, Bureau $model): bool
    {
        return $user->can(Permission::BureauxGerer->value);
    }

    public function delete(User $user, Bureau $model): bool
    {
        return $user->can(Permission::BureauxGerer->value);
    }
}
