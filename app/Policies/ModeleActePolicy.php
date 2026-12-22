<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * Modèles de documents : réservés aux administrateurs (paramètres).
 */
class ModeleActePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ParametresGerer->value);
    }

    public function update(User $user): bool
    {
        return $user->can(Permission::ParametresGerer->value);
    }
}
