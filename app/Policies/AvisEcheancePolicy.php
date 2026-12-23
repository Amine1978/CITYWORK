<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AvisEcheance;
use App\Models\User;

class AvisEcheancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FacturesVoir->value);
    }

    public function view(User $user, AvisEcheance $avis): bool
    {
        if ($user->estCompteClient()) {
            return $user->client_id !== null && $avis->client_id === $user->client_id && ! $avis->estAnnule();
        }

        return $user->can(Permission::FacturesVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::FacturesGerer->value);
    }

    public function send(User $user, AvisEcheance $avis): bool
    {
        return $user->can(Permission::FacturesGerer->value) && ! $avis->estAnnule();
    }

    public function cancel(User $user, AvisEcheance $avis): bool
    {
        return $user->can(Permission::FacturesGerer->value) && ! $avis->estAnnule();
    }
}
