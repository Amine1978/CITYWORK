<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Service facturable à l'unité (impression, photocopie, nettoyage, pause café…), prix HT.
 *
 * @property int $id
 * @property string $nom
 * @property string $unite
 * @property Money $prix_unitaire
 * @property bool $actif
 */
class Service extends Model
{
    use LogsActivity;

    protected $fillable = ['nom', 'unite', 'prix_unitaire', 'actif'];

    protected $attributes = ['actif' => true];

    protected function casts(): array
    {
        return [
            'prix_unitaire' => MoneyCast::class,
            'actif' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('services')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return HasMany<Consommation, $this>
     */
    public function consommations(): HasMany
    {
        return $this->hasMany(Consommation::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActifs(Builder $query): void
    {
        $query->where('actif', true);
    }
}
