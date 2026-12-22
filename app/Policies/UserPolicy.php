<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::UtilisateursGerer->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::UtilisateursGerer->value);
    }

    public function update(User $user, User $model): bool
    {
        return $user->can(Permission::UtilisateursGerer->value);
    }

    /**
     * Désactiver un compte : jamais le sien, jamais le dernier administrateur actif.
     */
    public function deactivate(User $user, User $model): bool
    {
        if (! $user->can(Permission::UtilisateursGerer->value) || $user->is($model)) {
            return false;
        }

        return ! ($model->hasRoleEnum(Role::Admin) && self::activeAdminCount() <= 1);
    }

    public static function activeAdminCount(): int
    {
        return User::query()->active()->role(Role::Admin->value)->count();
    }
}
