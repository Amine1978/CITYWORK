<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ReservationSalle;
use App\Models\User;

/**
 * Réservations de salles : l'équipe qui gère les bureaux réserve et annule ; la
 * facturation demande le droit de facturer ; le client agit sur les siennes (portail).
 */
class ReservationSallePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::BureauxVoir->value) || $user->can(Permission::PortailAcces->value);
    }

    public function view(User $user, ReservationSalle $model): bool
    {
        return $user->can(Permission::BureauxVoir->value) || $this->sienne($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::BureauxGerer->value) || ($user->can(Permission::PortailAcces->value) && $user->client_id !== null);
    }

    public function annuler(User $user, ReservationSalle $model): bool
    {
        // Avec ou sans frais (Annulations) ; une pièce déjà réglée bloque au moment d'annuler.
        if ($user->can(Permission::BureauxGerer->value)) {
            return ! $model->estAnnulee();
        }

        return $this->sienne($user, $model) && $model->annulableParLeClient();
    }

    public function facturer(User $user, ReservationSalle $model): bool
    {
        return $user->can(Permission::FacturesGerer->value) && $model->estAFacturer();
    }

    private function sienne(User $user, ReservationSalle $model): bool
    {
        return $user->can(Permission::PortailAcces->value) && $user->client_id !== null && $user->client_id === $model->client_id;
    }
}
