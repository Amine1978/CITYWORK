<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Dépôt de garantie (caution) d'un client pour son contrat : montant demandé, encaissements,
 * imputations sur les factures impayées et remboursement du solde à la sortie. Au
 * renouvellement, il suit le nouveau contrat.
 *
 * @property int $id
 * @property int $client_id
 * @property int|null $contrat_id
 * @property Money $montant montant demandé
 * @property string $statut attendu | encaisse | solde
 * @property CarbonImmutable|null $solde_le
 */
class DepotGarantie extends Model
{
    use LogsActivity, RestreintAuPortail;

    public const ATTENDU = 'attendu';

    public const ENCAISSE = 'encaisse';

    public const SOLDE = 'solde';

    protected $table = 'depots_garantie';

    protected $fillable = ['client_id', 'contrat_id', 'montant', 'statut', 'solde_le'];

    protected $attributes = ['statut' => self::ATTENDU];

    protected function casts(): array
    {
        return [
            'montant' => MoneyCast::class,
            'solde_le' => 'immutable_date',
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
     * @return BelongsTo<Contrat, $this>
     */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }

    /**
     * @return HasMany<DepotMouvement, $this>
     */
    public function mouvements(): HasMany
    {
        return $this->hasMany(DepotMouvement::class, 'depot_id')->orderBy('date')->orderBy('id');
    }

    public function total(string $type): Money
    {
        $somme = $this->relationLoaded('mouvements')
            ? $this->mouvements->where('type', $type)->sum(fn (DepotMouvement $m) => $m->montant->millimes)
            : (int) $this->mouvements()->where('type', $type)->sum('montant');

        return Money::ofMillimes((int) $somme);
    }

    public function encaisse(): Money
    {
        return $this->total(DepotMouvement::ENCAISSEMENT);
    }

    /** Montant détenu : encaissé − imputé − remboursé. */
    public function solde(): Money
    {
        return $this->encaisse()->minus($this->total(DepotMouvement::IMPUTATION))->minus($this->total(DepotMouvement::REMBOURSEMENT));
    }

    /** Reste à encaisser sur le montant demandé. */
    public function resteAEncaisser(): Money
    {
        $reste = $this->montant->minus($this->encaisse());

        return $reste->isNegative() ? Money::zero() : $reste;
    }

    public function estSolde(): bool
    {
        return $this->statut === self::SOLDE;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOuverts(Builder $query): void
    {
        $query->where('statut', '!=', self::SOLDE);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('depots')->logOnly(['montant', 'statut', 'contrat_id', 'solde_le'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
