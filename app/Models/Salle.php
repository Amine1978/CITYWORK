<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\Creneau;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $nom
 * @property int $capacite
 * @property string|null $equipements
 * @property Money $tarif_demi_journee
 * @property Money $tarif_journee
 * @property bool $active
 */
class Salle extends Model
{
    use LogsActivity;

    protected $fillable = ['nom', 'capacite', 'equipements', 'tarif_demi_journee', 'tarif_journee', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'capacite' => 'integer',
            'tarif_demi_journee' => MoneyCast::class,
            'tarif_journee' => MoneyCast::class,
            'active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ReservationSalle, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(ReservationSalle::class);
    }

    public function tarif(Creneau $creneau): Money
    {
        return $creneau === Creneau::Journee ? $this->tarif_journee : $this->tarif_demi_journee;
    }

    /**
     * @param  Builder<Salle>  $query
     */
    public function scopeActives(Builder $query): void
    {
        $query->where('active', true)->orderBy('nom');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('salles')->logOnly(['nom', 'capacite', 'tarif_demi_journee', 'tarif_journee', 'active'])->logOnlyDirty();
    }
}
