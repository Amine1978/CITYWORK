<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Carnet;
use App\Models\User;

class CarnetPolicy
{
    /** Page Coworking flex : l'accueil (pointage) et la facturation (ventes). */
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FlexPointer->value) || $user->can(Permission::FacturesVoir->value);
    }

    /** Pointer une arrivée, réserver ou annuler une journée pour un client. */
    public function pointer(User $user): bool
    {
        return $user->can(Permission::FlexPointer->value);
    }

    /** Vendre un carnet : la facture est émise tout de suite. */
    public function create(User $user): bool
    {
        return $user->can(Permission::FacturesGerer->value);
    }

    /** Modèles de carnets, carnet offert, prolongation. */
    public function gerer(User $user): bool
    {
        return $user->can(Permission::FlexGerer->value);
    }

    public function prolonger(User $user, Carnet $carnet): bool
    {
        return $this->gerer($user) && $carnet->annule_le === null && $carnet->active_le !== null;
    }
}
