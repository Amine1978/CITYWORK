<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\DossierPiece;
use App\Models\User;

class DossierPiecePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ClientsVoir->value);
    }

    /** Fichier : le personnel qui voit les clients, ou le client lui-même sur le portail. */
    public function view(User $user, DossierPiece $piece): bool
    {
        if ($user->estCompteClient()) {
            return $user->client_id === $piece->client_id;
        }

        return $user->can(Permission::ClientsVoir->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::DossiersGerer->value);
    }

    /** Valider, refuser, supprimer (le portail : seulement sa pièce encore en attente). */
    public function update(User $user, DossierPiece $piece): bool
    {
        if ($user->estCompteClient()) {
            return $user->client_id === $piece->client_id && $piece->par_client && $piece->statut === DossierPiece::EN_ATTENTE;
        }

        return $user->can(Permission::DossiersGerer->value);
    }
}
