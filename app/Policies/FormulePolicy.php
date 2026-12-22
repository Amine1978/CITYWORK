<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Formule;
use App\Models\User;

class FormulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FormulesVoir->value);
    }

    public function view(User $user, Formule $model): bool
    {
        return $user->can(Permission::FormulesVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::FormulesGerer->value);
    }

    public function update(User $user, Formule $model): bool
    {
        return $user->can(Permission::FormulesGerer->value);
    }

    public function delete(User $user, Formule $model): bool
    {
        return $user->can(Permission::FormulesGerer->value);
    }
}
