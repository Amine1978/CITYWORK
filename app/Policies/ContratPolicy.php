<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutContrat;
use App\Models\Contrat;
use App\Models\User;
use App\Services\Dossiers;
use Illuminate\Auth\Access\Response;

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

    /** Résilier (ou traiter la demande du client) : facturation touchée, donc aussi le droit de facturer. */
    public function resilier(User $user, Contrat $contrat): bool
    {
        return $user->can(Permission::ContratsGerer->value) && $user->can(Permission::FacturesGerer->value) && $contrat->estResiliable();
    }

    /** Demande de résiliation depuis le portail : le contrat doit être celui du client connecté. */
    public function demanderResiliation(User $user, Contrat $contrat): bool
    {
        return $user->can(Permission::PortailAcces->value) && $user->client_id === $contrat->client_id
            && $contrat->estResiliable() && ! $contrat->resiliationDemandee();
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
        if ($user->estCompteClient()) {
            return $this->sonContrat($user, $contrat);
        }

        return $user->can(Permission::ContratsVoir->value);
    }

    /**
     * Contrat de résiliation : disponible dès que le contrat est résilié, pour qui voit le contrat.
     */
    public function resiliation(User $user, Contrat $contrat): bool
    {
        return $contrat->statut === StatutContrat::Resilie && $this->document($user, $contrat);
    }

    /**
     * Envoi pour signature électronique, relance et annulation de la demande.
     */
    public function signer(User $user, Contrat $contrat): bool
    {
        return ! $user->estCompteClient() && $user->can(Permission::ContratsSigner->value);
    }

    /**
     * Attestation de domiciliation : l'accueil, qui la remet au client, y a aussi accès.
     */
    public function attestation(User $user, Contrat $contrat): Response|bool
    {
        if ($user->estCompteClient()) {
            // Portail : seulement pour son propre contrat de domiciliation.
            if (! $this->sonContrat($user, $contrat) || ! $contrat->formule->estDomiciliation()) {
                return false;
            }
        } elseif (! $user->can(Permission::ContratsVoir->value) && ! $user->can(Permission::ClientsVoir->value)) {
            return false;
        }

        // Domiciliation : le dossier doit être complet (pièces obligatoires validées et valides).
        if ($contrat->formule->estDomiciliation() && ! app(Dossiers::class)->complet($contrat->client_id)) {
            return Response::deny(__('dossiers.attestation_blocked'));
        }

        return true;
    }

    private function sonContrat(User $user, Contrat $contrat): bool
    {
        return $user->client_id !== null && $contrat->client_id === $user->client_id;
    }
}
