<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Salle;
use App\Models\User;

/**
 * Salles de réunion : consultées et réservées comme les bureaux (accueil, admin),
 * créées et tarifées par l'admin (paramètres).
 */
class SallePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::BureauxVoir->value);
    }

    public function view(User $user, Salle $model): bool
    {
        return $user->can(Permission::BureauxVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ParametresGerer->value);
    }

    public function update(User $user, Salle $model): bool
    {
        return $user->can(Permission::ParametresGerer->value);
    }

    public function delete(User $user, Salle $model): bool
    {
        return $user->can(Permission::ParametresGerer->value) && ! $model->reservations()->exists();
    }
}
