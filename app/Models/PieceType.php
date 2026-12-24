<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Pièce demandée dans le dossier de domiciliation (catalogue réglable dans Paramètres).
 *
 * @property int $id
 * @property string $nom
 * @property string|null $description
 * @property string $pour tous | morale | physique
 * @property bool $obligatoire
 * @property int|null $validite_mois durée de validité à compter de la délivrance
 * @property int $ordre
 * @property bool $actif
 */
class PieceType extends Model
{
    use LogsActivity;

    public const POUR = ['tous', Client::MORALE, Client::PHYSIQUE];

    protected $table = 'pieces_types';

    protected $fillable = ['nom', 'description', 'pour', 'obligatoire', 'validite_mois', 'ordre', 'actif'];

    protected $attributes = ['pour' => 'tous', 'obligatoire' => true, 'actif' => true, 'ordre' => 0];

    protected function casts(): array
    {
        return [
            'obligatoire' => 'boolean',
            'actif' => 'boolean',
            'validite_mois' => 'integer',
            'ordre' => 'integer',
        ];
    }

    /**
     * @return HasMany<DossierPiece, $this>
     */
    public function pieces(): HasMany
    {
        return $this->hasMany(DossierPiece::class);
    }

    /**
     * Pièces actives demandées à ce type de client.
     *
     * @param  Builder<self>  $query
     */
    public function scopePourClient(Builder $query, Client $client): void
    {
        $query->where('actif', true)->whereIn('pour', ['tous', $client->personne])->orderBy('ordre')->orderBy('id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('parametres')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
