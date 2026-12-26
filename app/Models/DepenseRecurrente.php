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
 * Dépense qui revient (loyer, internet, salaires) : préparée à chaque échéance, à confirmer.
 *
 * @property int $id
 * @property int|null $fournisseur_id
 * @property int $categorie_id
 * @property string $libelle
 * @property Money $total_ht
 * @property Money $tva
 * @property Money $timbre
 * @property bool $tva_deductible
 * @property int $frequence En mois.
 * @property int $jour
 * @property int $echeance_jours
 * @property string $prochain_mois AAAA-MM à préparer.
 * @property string|null $fin_mois
 * @property bool $actif
 */
class DepenseRecurrente extends Model
{
    use LogsActivity;

    public const FREQUENCES = [1, 3, 6, 12];

    protected $table = 'depense_recurrentes';

    protected $fillable = ['fournisseur_id', 'categorie_id', 'libelle', 'total_ht', 'tva', 'timbre', 'tva_deductible', 'frequence', 'jour',
        'echeance_jours', 'prochain_mois', 'fin_mois', 'actif'];

    protected $attributes = ['tva' => 0, 'timbre' => 0, 'tva_deductible' => true, 'frequence' => 1, 'jour' => 1, 'echeance_jours' => 0, 'actif' => true];

    protected function casts(): array
    {
        return ['total_ht' => MoneyCast::class, 'tva' => MoneyCast::class, 'timbre' => MoneyCast::class, 'tva_deductible' => 'boolean',
            'actif' => 'boolean', 'frequence' => 'integer', 'jour' => 'integer', 'echeance_jours' => 'integer'];
    }

    public function net(): Money
    {
        return $this->total_ht->plus($this->tva)->plus($this->timbre);
    }

    /** Date de la dépense pour un mois (le 31 devient le dernier jour d'un mois court). */
    public function dateDuMois(string $mois): CarbonImmutable
    {
        $premier = CarbonImmutable::parse($mois.'-01')->startOfDay();

        return $premier->setDay(min(max(1, $this->jour), $premier->daysInMonth));
    }

    /**
     * Mois à venir jusqu'à une limite, à partir du prochain à préparer.
     *
     * @return list<string>
     */
    public function moisJusqua(string $limite): array
    {
        if (! $this->actif) {
            return [];
        }
        $mois = [];
        $m = $this->prochain_mois;
        while ($m <= $limite && ($this->fin_mois === null || $m <= $this->fin_mois) && count($mois) < 60) {
            $mois[] = $m;
            $m = $this->apres($m);
        }

        return $mois;
    }

    public function apres(string $mois): string
    {
        return CarbonImmutable::parse($mois.'-01')->addMonthsNoOverflow(max(1, $this->frequence))->format('Y-m');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActives(Builder $query): void
    {
        $query->where('actif', true)->where(fn (Builder $q) => $q->whereNull('fin_mois')->orWhereColumn('prochain_mois', '<=', 'fin_mois'));
    }

    /**
     * @return BelongsTo<Fournisseur, $this>
     */
    public function fournisseur(): BelongsTo
    {
        return $this->belongsTo(Fournisseur::class);
    }

    /**
     * @return BelongsTo<DepenseCategorie, $this>
     */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(DepenseCategorie::class, 'categorie_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('depenses')->logFillable()->logExcept(['prochain_mois'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
