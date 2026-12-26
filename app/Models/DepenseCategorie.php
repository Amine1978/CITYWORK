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
 * Catégorie de dépense : compte de charge et budget mensuel.
 *
 * @property int $id
 * @property string $nom
 * @property string $compte
 * @property bool $tva_deductible
 * @property bool $charge Compte dans le résultat (faux : investissement).
 * @property Money|null $budget_mensuel
 * @property bool $actif
 * @property int $position
 */
class DepenseCategorie extends Model
{
    use LogsActivity;

    protected $table = 'depense_categories';

    protected $fillable = ['nom', 'compte', 'tva_deductible', 'charge', 'budget_mensuel', 'actif', 'position'];

    protected $attributes = ['tva_deductible' => true, 'charge' => true, 'actif' => true, 'position' => 100];

    protected function casts(): array
    {
        return ['tva_deductible' => 'boolean', 'charge' => 'boolean', 'actif' => 'boolean', 'budget_mensuel' => MoneyCast::class];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActives(Builder $query): void
    {
        $query->where('actif', true)->orderBy('position')->orderBy('nom');
    }

    /**
     * @return HasMany<Depense, $this>
     */
    public function depenses(): HasMany
    {
        return $this->hasMany(Depense::class, 'categorie_id');
    }

    /**
     * @return HasMany<DepenseRecurrente, $this>
     */
    public function recurrentes(): HasMany
    {
        return $this->hasMany(DepenseRecurrente::class, 'categorie_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('depenses')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
