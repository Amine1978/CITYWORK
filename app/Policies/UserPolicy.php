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

        // Il doit rester un autre compte actif capable de gérer les utilisateurs.
        return ! $model->can(Permission::UtilisateursGerer->value) || self::autresGestionnairesActifs($model) > 0;
    }

    /**
     * Comptes actifs, autres que $sauf, qui gardent le droit de gérer les utilisateurs
     * (droits du rôle et ajustements compris).
     */
    public static function autresGestionnairesActifs(User $sauf): int
    {
        return User::query()->active()->whereKeyNot($sauf->id)->with(['roles', 'permissions'])->get()
            ->filter(fn (User $u) => $u->can(Permission::UtilisateursGerer->value))->count();
    }

    public static function activeAdminCount(): int
    {
        return User::query()->active()->role(Role::Admin->value)->count();
    }
}
