<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Service;
use App\Models\User;

class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ServicesVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ServicesGerer->value);
    }

    public function update(User $user, Service $service): bool
    {
        return $user->can(Permission::ServicesGerer->value);
    }

    /** Suppression seulement d'un service jamais consommé (sinon : le désactiver). */
    public function delete(User $user, Service $service): bool
    {
        return $user->can(Permission::ServicesGerer->value) && ! $service->consommations()->exists();
    }
}
