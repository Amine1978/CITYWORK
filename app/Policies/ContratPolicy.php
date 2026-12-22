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

    /**
     * Contrat à signer (aperçu, PDF, Word) : personnes qui consultent les contrats.
     */
    public function document(User $user, Contrat $contrat): bool
    {
        return $user->can(Permission::ContratsVoir->value);
    }

    /**
     * Attestation de domiciliation : l'accueil, qui la remet au client, y a aussi accès.
     */
    public function attestation(User $user, Contrat $contrat): bool
    {
        return $user->can(Permission::ContratsVoir->value) || $user->can(Permission::ClientsVoir->value);
    }
}
