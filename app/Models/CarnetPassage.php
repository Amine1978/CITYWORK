<?php

namespace App\Models;

use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Passage décompté d'un carnet flex : une journée de coworking (réservée sur le portail ou
 * pointée à l'accueil) ou des demi-journées de salle de réunion. Annulé, il rend le crédit.
 *
 * @property int $id
 * @property int $carnet_id
 * @property int $client_id
 * @property string $type
 * @property CarbonImmutable $date
 * @property int $quantite
 * @property int|null $reservation_salle_id
 * @property string $origine
 * @property CarbonImmutable|null $arrive_a
 * @property CarbonImmutable|null $annule_le
 * @property int|null $saisi_par
 * @property-read Carnet $carnet
 * @property-read Client $client
 * @property-read ReservationSalle|null $reservation
 */
class CarnetPassage extends Model
{
    use LogsActivity, RestreintAuPortail;

    public const JOURNEE = 'journee';

    public const SALLE = 'salle';

    protected $fillable = ['carnet_id', 'client_id', 'type', 'date', 'quantite', 'reservation_salle_id', 'origine', 'arrive_a', 'annule_le', 'saisi_par'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'quantite' => 'integer',
            'arrive_a' => 'immutable_datetime',
            'annule_le' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('flex')
            ->logOnly(['carnet_id', 'client_id', 'type', 'date', 'quantite', 'origine', 'arrive_a', 'annule_le'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function estAnnule(): bool
    {
        return $this->annule_le !== null;
    }

    /** Le client annule sur le portail une journée réservée tant qu'il n'est pas arrivé. */
    public function annulableParLeClient(?CarbonImmutable $today = null): bool
    {
        $today ??= CarbonImmutable::today();

        return $this->type === self::JOURNEE && ! $this->estAnnule() && $this->arrive_a === null
            && $this->date->greaterThanOrEqualTo($today);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeConfirmes(Builder $query): void
    {
        $query->whereNull('annule_le');
    }

    /**
     * @return BelongsTo<Carnet, $this>
     */
    public function carnet(): BelongsTo
    {
        return $this->belongsTo(Carnet::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<ReservationSalle, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(ReservationSalle::class, 'reservation_salle_id');
    }
}
