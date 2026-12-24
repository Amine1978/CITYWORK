<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Consommation d'un service par un client. Libellé, unité et prix sont figés à la saisie.
 * Tant que facture_id est vide, elle est « à facturer » (modifiable, supprimable).
 *
 * @property int $id
 * @property int $client_id
 * @property int $service_id
 * @property CarbonImmutable $date
 * @property int $quantite
 * @property string $designation
 * @property string $unite
 * @property Money $prix_unitaire
 * @property string|null $note
 * @property int|null $facture_id
 * @property int|null $saisi_par
 */
class Consommation extends Model
{
    use LogsActivity;

    protected $fillable = ['client_id', 'service_id', 'date', 'quantite', 'designation', 'unite', 'prix_unitaire', 'note', 'facture_id', 'saisi_par'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'quantite' => 'integer',
            'prix_unitaire' => MoneyCast::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('services')
            ->logOnly(['client_id', 'designation', 'date', 'quantite', 'prix_unitaire', 'facture_id'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function montant(): Money
    {
        return $this->prix_unitaire->times($this->quantite);
    }

    public function estFacturee(): bool
    {
        return $this->facture_id !== null;
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeAFacturer(Builder $query): void
    {
        $query->whereNull('facture_id');
    }
}
