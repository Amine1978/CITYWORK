<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Avoir d'annulation totale d'une facture.
 *
 * @property int $id
 * @property string $numero
 * @property int $facture_id
 * @property CarbonImmutable $date
 * @property string $motif
 * @property int $taux_tva
 * @property Money $total_ht
 * @property Money $tva
 * @property Money $timbre
 * @property Money $net
 */
class Avoir extends Model
{
    use LogsActivity, RestreintAuPortail;

    protected $fillable = ['numero', 'facture_id', 'date', 'motif', 'taux_tva', 'total_ht', 'tva', 'timbre', 'net', 'cree_par'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'taux_tva' => 'integer',
            'total_ht' => MoneyCast::class,
            'tva' => MoneyCast::class,
            'timbre' => MoneyCast::class,
            'net' => MoneyCast::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException(__('factures.errors.avoir_immutable')));
        static::deleting(fn () => throw new \LogicException(__('factures.errors.avoir_immutable')));
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * Suivi El Fatoora (TTN) de l'avoir.
     *
     * @return HasOne<FactureElectronique, $this>
     */
    public function electronique(): HasOne
    {
        return $this->hasOne(FactureElectronique::class);
    }

    public function ttc(): Money
    {
        return $this->total_ht->plus($this->tva);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('factures')->logOnly(['numero', 'facture_id', 'motif', 'net']);
    }

    /**
     * Portail : rattaché au client par sa facture.
     *
     * @param  Builder<static>  $query
     */
    public function restreindreAuClient(Builder $query, int $clientId): void
    {
        $query->whereHas('facture', fn ($f) => $f->where('client_id', $clientId));
    }
}
