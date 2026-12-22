<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Centre;
use App\Models\User;

class CentrePolicy
{
    public function view(User $user, Centre $centre): bool
    {
        return $user->isStaff();
    }

    public function update(User $user, Centre $centre): bool
    {
        return $user->can(Permission::ParametresGerer->value);
    }
}
