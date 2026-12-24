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
 * @property bool $partiel avoir partiel (résiliation) : la facture reste valable pour le reste
 * @property string|null $designation détail de l'avoir partiel (une ligne par mois crédité)
 * @property Money $a_rembourser part déjà réglée par le client, à lui rendre
 * @property CarbonImmutable|null $rembourse_le
 */
class Avoir extends Model
{
    use LogsActivity, RestreintAuPortail;

    protected $fillable = ['numero', 'facture_id', 'date', 'motif', 'taux_tva', 'total_ht', 'tva', 'timbre', 'net', 'cree_par', 'partiel', 'designation', 'a_rembourser', 'rembourse_le'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'taux_tva' => 'integer',
            'total_ht' => MoneyCast::class,
            'tva' => MoneyCast::class,
            'timbre' => MoneyCast::class,
            'net' => MoneyCast::class,
            'partiel' => 'boolean',
            'a_rembourser' => MoneyCast::class,
            'rembourse_le' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        // Seul le suivi du remboursement d'un trop-perçu peut changer (date de remboursement).
        static::updating(function (self $avoir) {
            if (array_diff(array_keys($avoir->getDirty()), ['rembourse_le', 'updated_at']) !== []) {
                throw new \LogicException(__('factures.errors.avoir_immutable'));
            }
        });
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
