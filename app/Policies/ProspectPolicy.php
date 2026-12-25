<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Prospect;
use App\Models\User;

class ProspectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ProspectsGerer->value);
    }

    public function view(User $user, Prospect $prospect): bool
    {
        return $user->can(Permission::ProspectsGerer->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ProspectsGerer->value);
    }

    public function update(User $user, Prospect $prospect): bool
    {
        return $user->can(Permission::ProspectsGerer->value);
    }

    /** Suppression (fiche saisie par erreur, demande indésirable) : sans devis ni client. */
    public function delete(User $user, Prospect $prospect): bool
    {
        return $user->can(Permission::ProspectsGerer->value) && $prospect->client_id === null && ! $prospect->devis()->exists();
    }
}
