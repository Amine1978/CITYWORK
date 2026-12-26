<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\Visiteur;

class VisiteurPolicy
{
    public function viewAny(User $user): bool
    {
        return ($user->estCompteClient() && $user->client_id !== null) || $user->can(Permission::VisiteursGerer->value);
    }

    /** Badge et fiche : le personnel ; le client ne voit que ses visiteurs. */
    public function view(User $user, Visiteur $visiteur): bool
    {
        return $user->estCompteClient() ? $visiteur->client_id === $user->client_id : $user->can(Permission::VisiteursGerer->value);
    }

    /** Annonce d'un visiteur par le client. */
    public function annoncer(User $user): bool
    {
        return $user->estCompteClient() && $user->client_id !== null;
    }

    /** Annulation d'une annonce : le client qui l'a faite, ou l'accueil. */
    public function annuler(User $user, Visiteur $visiteur): bool
    {
        return $visiteur->statut === 'annonce' && $this->view($user, $visiteur);
    }

    public function gerer(User $user): bool
    {
        return ! $user->estCompteClient() && $user->can(Permission::VisiteursGerer->value);
    }
}
