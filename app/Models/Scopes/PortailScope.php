<?php

namespace App\Models\Scopes;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolation du portail client : quand l'utilisateur connecté est un client, toute requête
 * sur un modèle concerné ne voit que les données de son client (aucune s'il n'est rattaché
 * à aucun client). Sans effet pour le personnel, les commandes et les files d'attente.
 *
 * @implements Scope<Model>
 */
class PortailScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        // Auth::user() charge l'utilisateur si besoin (le modèle User n'est pas restreint).
        $user = Auth::user();
        if (! $user instanceof User || ! $user->estCompteClient()) {
            return;
        }

        // Modèles qui utilisent le trait RestreintAuPortail.
        if (method_exists($model, 'restreindreAuClient')) {
            $model->restreindreAuClient($builder, (int) $user->client_id);
        }
    }
}
