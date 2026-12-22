<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutDevis;
use App\Models\Devis;
use App\Models\User;

class DevisPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FacturesVoir->value);
    }

    public function view(User $user, Devis $devis): bool
    {
        if ($user->estCompteClient()) {
            return $user->client_id !== null && $devis->client_id === $user->client_id;
        }

        return $user->can(Permission::FacturesVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::FacturesGerer->value);
    }

    public function convert(User $user, Devis $devis): bool
    {
        return $user->can(Permission::FacturesGerer->value) && $devis->estConvertible();
    }

    public function delete(User $user, Devis $devis): bool
    {
        return $user->can(Permission::FacturesGerer->value) && $devis->statut === StatutDevis::EnAttente;
    }
}
