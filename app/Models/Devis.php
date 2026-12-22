<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\EtatDevis;
use App\Enums\StatutDevis;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $numero
 * @property int $client_id
 * @property int|null $formule_id
 * @property CarbonImmutable $date
 * @property CarbonImmutable $valable_jusqu_au
 * @property CarbonImmutable $periode_du
 * @property CarbonImmutable $periode_au
 * @property int $taux_tva
 * @property Money $total_ht
 * @property Money $tva
 * @property Money $timbre
 * @property Money $net
 * @property StatutDevis $statut
 */
class Devis extends Model
{
    use LogsActivity, RestreintAuPortail;

    protected $table = 'devis';

    protected $fillable = [
        'numero', 'client_id', 'formule_id', 'date', 'valable_jusqu_au', 'periode_du', 'periode_au',
        'taux_tva', 'total_ht', 'tva', 'timbre', 'net', 'statut', 'cree_par',
    ];

    protected $attributes = [
        'statut' => 'en_attente',
    ];

    protected function casts(): array
    {
        return [
            'statut' => StatutDevis::class,
            'date' => 'immutable_date',
            'valable_jusqu_au' => 'immutable_date',
            'periode_du' => 'immutable_date',
            'periode_au' => 'immutable_date',
            'taux_tva' => 'integer',
            'total_ht' => MoneyCast::class,
            'tva' => MoneyCast::class,
            'timbre' => MoneyCast::class,
            'net' => MoneyCast::class,
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Formule, $this>
     */
    public function formule(): BelongsTo
    {
        return $this->belongsTo(Formule::class);
    }

    /**
     * @return HasMany<DevisLigne, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(DevisLigne::class)->orderBy('position');
    }

    /**
     * @return HasOne<Facture, $this>
     */
    public function facture(): HasOne
    {
        return $this->hasOne(Facture::class);
    }

    public function ttc(): Money
    {
        return $this->total_ht->plus($this->tva);
    }

    public function etat(?CarbonInterface $today = null): EtatDevis
    {
        return match (true) {
            $this->statut === StatutDevis::Converti => EtatDevis::Converti,
            $this->estExpire($today) => EtatDevis::Expire,
            default => EtatDevis::EnAttente,
        };
    }

    public function estExpire(?CarbonInterface $today = null): bool
    {
        return $this->valable_jusqu_au->lessThan(($today ?? CarbonImmutable::today())->startOfDay());
    }

    public function estConvertible(?CarbonInterface $today = null): bool
    {
        return $this->statut === StatutDevis::EnAttente && ! $this->estExpire($today);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);
        if ($term === '') {
            return;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
        $query->where(fn (Builder $w) => $w->where('numero', 'like', $like)
            ->orWhereHas('client', fn (Builder $c) => $c->search($term)));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('devis')
            ->logOnly(['numero', 'client_id', 'net', 'statut'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
