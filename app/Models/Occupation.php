<?php

namespace App\Models;

use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\OccupationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Réservation d'un bureau du … au … (bornes incluses).
 *
 * @property int $id
 * @property int $bureau_id
 * @property int $client_id
 * @property int|null $contrat_id
 * @property CarbonImmutable $du
 * @property CarbonImmutable $au
 */
class Occupation extends Model
{
    /** @use HasFactory<OccupationFactory> */
    use HasFactory, LogsActivity;

    use RestreintAuPortail;

    protected $fillable = ['bureau_id', 'client_id', 'contrat_id', 'du', 'au'];

    protected function casts(): array
    {
        return [
            'du' => 'immutable_date',
            'au' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Bureau, $this>
     */
    public function bureau(): BelongsTo
    {
        return $this->belongsTo(Bureau::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Contrat, $this>
     */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }

    public function isContrat(): bool
    {
        return $this->contrat_id !== null;
    }

    public function couvre(CarbonInterface $date): bool
    {
        $d = $date->toDateString();

        return $this->du->toDateString() <= $d && $d <= $this->au->toDateString();
    }

    /**
     * Réservations qui chevauchent [du, au] (bornes incluses) : une réservation qui
     * commence le lendemain de la fin d'une autre ne la chevauche pas.
     *
     * @param  Builder<self>  $query
     */
    public function scopeChevauche(Builder $query, CarbonInterface $du, CarbonInterface $au): void
    {
        $query->whereDate('du', '<=', $au->toDateString())->whereDate('au', '>=', $du->toDateString());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeAu(Builder $query, CarbonInterface $date): void
    {
        $query->chevauche($date, $date);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('reservations')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
