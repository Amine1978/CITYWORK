<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ModeReglement;
use App\Support\Money;
use App\Support\RetenueSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Paiement d'une dépense, ou retenue à la source opérée sur ce paiement (mode « retenue »).
 *
 * @property int $id
 * @property int $depense_id
 * @property CarbonImmutable $date
 * @property ModeReglement $mode
 * @property Money $montant
 * @property string|null $reference
 * @property string|null $numero N° du chèque ou de la traite émis.
 * @property string|null $banque
 * @property CarbonImmutable|null $echeance
 * @property CarbonImmutable|null $rapproche_le Débité en banque.
 * @property string $source manuel ou releve
 * @property int|null $rs_taux
 * @property string|null $rs_base
 * @property string|null $rs_code Nature de l'opération TEJ.
 * @property CarbonImmutable|null $reverse_le Retenue reversée à l'État.
 * @property string|null $certificat_tej
 * @property int|null $saisi_par
 */
class DepensePaiement extends Model
{
    use LogsActivity;

    protected $fillable = ['depense_id', 'date', 'mode', 'montant', 'reference', 'numero', 'banque', 'echeance', 'rapproche_le', 'source',
        'rs_taux', 'rs_base', 'rs_code', 'reverse_le', 'certificat_tej', 'saisi_par'];

    protected $attributes = ['source' => 'manuel'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'echeance' => 'immutable_date', 'rapproche_le' => 'immutable_date', 'reverse_le' => 'immutable_date',
            'mode' => ModeReglement::class, 'montant' => MoneyCast::class, 'rs_taux' => 'integer'];
    }

    public function piece(): string
    {
        return ($this->estRetenue() ? 'RS-' : 'PD-').str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function estRetenue(): bool
    {
        return $this->mode === ModeReglement::RetenueSource;
    }

    /** Passe par la banque : à retrouver sur le relevé. */
    public function estBancaire(): bool
    {
        return ! $this->estRetenue() && $this->mode !== ModeReglement::Especes;
    }

    public function tauxLabel(): ?string
    {
        return $this->rs_taux === null ? null : RetenueSource::libelle($this->rs_taux, (string) $this->rs_base);
    }

    public function detail(): string
    {
        return collect([$this->numero ? __('comptabilite.labels.numero', ['numero' => $this->numero]) : null, $this->banque, $this->reference, $this->tauxLabel()])
            ->filter()->implode(' · ');
    }

    /**
     * Sorties d'argent : tous les paiements sauf les retenues à la source.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSorties(Builder $query): void
    {
        $query->where('mode', '!=', ModeReglement::RetenueSource->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeRetenues(Builder $query): void
    {
        $query->where('mode', ModeReglement::RetenueSource->value);
    }

    /**
     * Chèques et traites émis, pas encore débités.
     *
     * @param  Builder<self>  $query
     */
    public function scopeADebiter(Builder $query): void
    {
        $query->whereIn('mode', [ModeReglement::Cheque->value, ModeReglement::Traite->value])->whereNull('rapproche_le');
    }

    /**
     * @return BelongsTo<Depense, $this>
     */
    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('depenses')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
