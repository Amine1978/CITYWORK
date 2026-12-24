<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\DepotGarantie;
use App\Models\User;

class DepotGarantiePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ReglementsGerer->value) || $user->can(Permission::JournauxVoir->value);
    }

    public function view(User $user, DepotGarantie $depot): bool
    {
        return $this->viewAny($user) || $user->can(Permission::ClientsVoir->value)
            || ($user->can(Permission::PortailAcces->value) && $user->client_id === $depot->client_id);
    }

    /** Montant demandé, encaissement. */
    public function update(User $user, DepotGarantie $depot): bool
    {
        return $user->can(Permission::ReglementsGerer->value) && ! $depot->estSolde();
    }

    /** Solde : impute sur les factures et peut facturer des frais. */
    public function solder(User $user, DepotGarantie $depot): bool
    {
        return $this->update($user, $depot) && $user->can(Permission::FacturesGerer->value);
    }
}
