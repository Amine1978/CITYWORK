<?php

namespace App\Models\Concerns;

use App\Models\Scopes\PortailScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Modèle dont les lignes appartiennent à un client : restreint par PortailScope pour les
 * comptes du portail. Par défaut, la colonne client_id ; à redéfinir sinon.
 */
trait RestreintAuPortail
{
    public static function bootRestreintAuPortail(): void
    {
        static::addGlobalScope(new PortailScope);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function restreindreAuClient(Builder $query, int $clientId): void
    {
        $query->where($this->qualifyColumn('client_id'), $clientId);
    }
}
