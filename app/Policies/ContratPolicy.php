<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Contrat;
use App\Models\User;

class ContratPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ContratsVoir->value);
    }

    public function view(User $user, Contrat $contrat): bool
    {
        return $user->can(Permission::ContratsVoir->value) || $user->can(Permission::ClientsVoir->value);
    }

    public function update(User $user, Contrat $contrat): bool
    {
        return $user->can(Permission::ContratsGerer->value) && $contrat->estRenouvelable();
    }

    public function renew(User $user, Contrat $contrat): bool
    {
        return $user->can(Permission::ContratsGerer->value) && $contrat->estRenouvelable();
    }
}
