<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Models\Facture;
use App\Models\User;

class FacturePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FacturesVoir->value);
    }

    public function view(User $user, Facture $facture): bool
    {
        if ($user->estCompteClient()) {
            return $user->client_id !== null && $facture->client_id === $user->client_id;
        }

        return $user->can(Permission::FacturesVoir->value);
    }

    /** Émettre des factures (abonnements du mois, conversion de devis). */
    public function create(User $user): bool
    {
        return $user->can(Permission::FacturesGerer->value);
    }

    /** Enregistrer un règlement. */
    public function pay(User $user, Facture $facture): bool
    {
        return $user->can(Permission::ReglementsGerer->value) && $facture->statut->estOuverte();
    }

    /** Supprimer un règlement de cette facture. */
    public function managePayments(User $user, Facture $facture): bool
    {
        return $user->can(Permission::ReglementsSupprimer->value) && $facture->statut !== StatutFacture::Annulee;
    }

    /** Annuler (par un avoir, ou sans avoir pour un mémoire) : pièce ouverte, sans règlement. */
    public function cancel(User $user, Facture $facture): bool
    {
        return $user->can(Permission::FacturesAnnuler->value)
            && $facture->statut->estOuverte()
            && $facture->montant_regle->isZero();
    }

    /** Éditer la facture d'un mémoire de règlement : dès son premier règlement. */
    public function editer(User $user, Facture $facture): bool
    {
        return $user->can(Permission::FacturesGerer->value)
            && $facture->estMemoire()
            && $facture->statut !== StatutFacture::Annulee
            && ! $facture->montant_regle->isZero();
    }

    /**
     * Supprimer une pièce émise par erreur (ou son avoir) : administrateur seulement. Les
     * conditions (dernier numéro, ni réglée ni transmise…) sont vérifiées par SupprimerPiece.
     */
    public function supprimer(User $user, Facture $facture): bool
    {
        return $user->hasRoleEnum(Role::Admin);
    }

    /** Hors de cette exception, une facture émise ne se modifie ni ne se supprime. */
    public function update(User $user, Facture $facture): bool
    {
        return false;
    }

    public function delete(User $user, Facture $facture): bool
    {
        return false;
    }
}
