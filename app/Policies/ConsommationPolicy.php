<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Consommation;
use App\Models\User;

class ConsommationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ServicesVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ConsommationsSaisir->value);
    }

    /** Une consommation facturée est figée, comme sa pièce. */
    public function update(User $user, Consommation $consommation): bool
    {
        return $user->can(Permission::ConsommationsSaisir->value) && ! $consommation->estFacturee();
    }

    public function delete(User $user, Consommation $consommation): bool
    {
        return $this->update($user, $consommation);
    }

    /** Facturer seules les consommations en attente d'un client. */
    public function facturer(User $user): bool
    {
        return $user->can(Permission::FacturesGerer->value);
    }
}
