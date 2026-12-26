<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Demande;
use App\Models\User;

class DemandePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->estCompteClient() || $user->can(Permission::DemandesGerer->value);
    }

    /** Le client ne voit que ses demandes (le scope du portail le garantit aussi). */
    public function view(User $user, Demande $demande): bool
    {
        return $user->estCompteClient() ? $user->client_id === $demande->client_id : $user->can(Permission::DemandesGerer->value);
    }

    public function create(User $user): bool
    {
        return ($user->estCompteClient() && $user->client_id !== null) || $user->can(Permission::DemandesGerer->value);
    }

    /** Traitement par le personnel : prise en charge, réponse, résolution, fermeture. */
    public function traiter(User $user, Demande $demande): bool
    {
        return ! $user->estCompteClient() && $user->can(Permission::DemandesGerer->value);
    }

    /** Message, confirmation ou réouverture par le client lui-même. */
    public function repondreClient(User $user, Demande $demande): bool
    {
        return $user->estCompteClient() && $user->client_id === $demande->client_id;
    }

    public function gererCategories(User $user): bool
    {
        return $user->can(Permission::DemandesGerer->value);
    }
}
