<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutContrat;
use App\Models\Avenant;
use App\Models\Contrat;
use App\Models\User;

/**
 * Avenants : préparés et appliqués par qui gère les contrats, envoyés pour signature par qui
 * signe les contrats ; le client consulte (et signe) ceux de ses contrats depuis le portail.
 */
class AvenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ContratsVoir->value);
    }

    /** Aperçu, PDF et Word : un brouillon n'est pas montré au client. */
    public function view(User $user, Avenant $avenant): bool
    {
        if ($user->estCompteClient()) {
            $avenant->loadMissing('contrat');

            return $user->client_id !== null && $avenant->contrat->client_id === $user->client_id
                && in_array($avenant->statut, [Avenant::ENVOYE, Avenant::SIGNE, Avenant::APPLIQUE], true);
        }

        return $user->can(Permission::ContratsVoir->value);
    }

    public function create(User $user, Contrat $contrat): bool
    {
        return ! $user->estCompteClient() && $user->can(Permission::ContratsGerer->value)
            && $contrat->statut === StatutContrat::Actif && ! $contrat->resiliationDemandee();
    }

    public function update(User $user, Avenant $avenant): bool
    {
        return ! $user->estCompteClient() && $user->can(Permission::ContratsGerer->value) && $avenant->estModifiable();
    }

    /** Application sans signature électronique (avenant signé sur papier). */
    public function appliquer(User $user, Avenant $avenant): bool
    {
        return ! $user->estCompteClient() && $user->can(Permission::ContratsGerer->value) && $avenant->estEnCours();
    }

    public function annuler(User $user, Avenant $avenant): bool
    {
        return $this->appliquer($user, $avenant);
    }

    public function signer(User $user, Avenant $avenant): bool
    {
        return ! $user->estCompteClient() && $user->can(Permission::ContratsSigner->value)
            && in_array($avenant->statut, [Avenant::BROUILLON, Avenant::ENVOYE], true);
    }
}
