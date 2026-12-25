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
 * Modèle de carnet flex : nombre de journées de coworking, demi-journées de salle de
 * réunion offertes, prix HT et durée de validité à compter de l'activation.
 *
 * @property int $id
 * @property string $nom
 * @property int $journees
 * @property int $demi_journees_salle
 * @property Money $prix
 * @property int $validite_mois
 * @property bool $actif
 */
class CarnetType extends Model
{
    use LogsActivity;

    protected $table = 'carnets_types';

    protected $fillable = ['nom', 'journees', 'demi_journees_salle', 'prix', 'validite_mois', 'actif'];

    protected $attributes = ['actif' => true, 'demi_journees_salle' => 0];

    protected function casts(): array
    {
        return [
            'journees' => 'integer',
            'demi_journees_salle' => 'integer',
            'prix' => MoneyCast::class,
            'validite_mois' => 'integer',
            'actif' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('flex')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /** Prix d'une journée (salle comprise), pour comparer au passage à l'unité. */
    public function prixJournee(): Money
    {
        return Money::ofMillimes(intdiv($this->prix->millimes, max(1, $this->journees)));
    }

    /**
     * @return HasMany<Carnet, $this>
     */
    public function carnets(): HasMany
    {
        return $this->hasMany(Carnet::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActifs(Builder $query): void
    {
        $query->where('actif', true);
    }
}
