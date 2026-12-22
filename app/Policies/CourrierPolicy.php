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
        return $user->can(Permission::CourrierVoir->value);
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
