<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ModeleFacture;
use App\Enums\StatutFacture;
use App\Enums\TypeFacture;
use App\Exceptions\FactureImmuable;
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
 * Facture émise. Immuable : seuls le suivi des règlements (montant réglé, statut) et
 * l'annulation par avoir la font évoluer.
 *
 * @property int $id
 * @property string $numero
 * @property TypeFacture $type
 * @property int $client_id
 * @property int|null $contrat_id
 * @property int|null $devis_id
 * @property CarbonImmutable $date
 * @property CarbonImmutable $echeance
 * @property CarbonImmutable|null $periode_du
 * @property CarbonImmutable|null $periode_au
 * @property string|null $mois
 * @property string|null $mois_actif
 * @property int $taux_tva
 * @property Money $total_ht
 * @property Money $tva
 * @property Money $timbre
 * @property Money $net
 * @property Money $montant_regle
 * @property StatutFacture $statut
 * @property ModeleFacture $modele
 * @property array<string, string|null> $client_snapshot
 * @property array<string, string|null> $centre_snapshot
 * @property int|null $cree_par
 * @property-read int|null $relances_envoyees nombre de relances non en échec (withCount)
 * @property-read string|null $derniere_relance date de la dernière relance (withMax)
 */
class Facture extends Model
{
    use LogsActivity, RestreintAuPortail;

    /** Colonnes qui peuvent encore changer après l'émission. */
    public const SUIVI = ['statut', 'montant_regle', 'mois_actif', 'updated_at'];

    protected $fillable = [
        'numero', 'type', 'client_id', 'contrat_id', 'devis_id', 'date', 'echeance',
        'periode_du', 'periode_au', 'mois', 'mois_actif', 'taux_tva', 'total_ht', 'tva',
        'timbre', 'net', 'montant_regle', 'statut', 'modele', 'client_snapshot',
        'centre_snapshot', 'cree_par',
    ];

    protected $attributes = [
        'statut' => 'a_payer',
        'montant_regle' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeFacture::class,
            'statut' => StatutFacture::class,
            'modele' => ModeleFacture::class,
            'date' => 'immutable_date',
            'echeance' => 'immutable_date',
            'periode_du' => 'immutable_date',
            'periode_au' => 'immutable_date',
            'taux_tva' => 'integer',
            'total_ht' => MoneyCast::class,
            'tva' => MoneyCast::class,
            'timbre' => MoneyCast::class,
            'net' => MoneyCast::class,
            'montant_regle' => MoneyCast::class,
            'client_snapshot' => 'encrypted:array',
            'centre_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $facture) {
            if (array_diff(array_keys($facture->getDirty()), self::SUIVI) !== []) {
                throw FactureImmuable::pour($facture->numero);
            }
        });
        static::deleting(fn (self $facture) => throw FactureImmuable::pour($facture->numero));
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
     * @return BelongsTo<Devis, $this>
     */
    public function devis(): BelongsTo
    {
        return $this->belongsTo(Devis::class);
    }

    /**
     * @return HasMany<FactureLigne, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(FactureLigne::class)->orderBy('position');
    }

    /**
     * @return HasMany<Reglement, $this>
     */
    public function reglements(): HasMany
    {
        return $this->hasMany(Reglement::class)->orderBy('date')->orderBy('id');
    }

    /**
     * @return HasOne<Avoir, $this>
     */
    public function avoir(): HasOne
    {
        return $this->hasOne(Avoir::class);
    }

    /**
     * @return HasMany<Relance, $this>
     */
    public function relances(): HasMany
    {
        return $this->hasMany(Relance::class)->latest('id');
    }

    public function ttc(): Money
    {
        return $this->total_ht->plus($this->tva);
    }

    public function reste(): Money
    {
        return $this->statut === StatutFacture::Annulee ? Money::zero() : $this->net->minus($this->montant_regle);
    }

    public function estEnRetard(?CarbonInterface $today = null): bool
    {
        return $this->statut->estOuverte() && $this->echeance->lessThan(($today ?? CarbonImmutable::today())->startOfDay());
    }

    public function joursDeRetard(?CarbonInterface $today = null): int
    {
        return $this->estEnRetard($today) ? (int) $this->echeance->diffInDays(($today ?? CarbonImmutable::today())->startOfDay()) : 0;
    }

    /**
     * Libellé du statut, « En retard » compris.
     */
    public function statutLabel(?CarbonInterface $today = null): string
    {
        if ($this->estEnRetard($today)) {
            return trans_choice('factures.late', $this->joursDeRetard($today), ['count' => $this->joursDeRetard($today)]);
        }
        if ($this->statut === StatutFacture::Partiel) {
            return __('factures.partial_rest', ['reste' => $this->reste()->format()]);
        }

        return $this->statut->label();
    }

    public function statutColor(?CarbonInterface $today = null): string
    {
        return $this->estEnRetard($today) ? 'danger' : $this->statut->color();
    }

    /**
     * Recalcule le montant réglé et le statut à partir des règlements enregistrés.
     * À appeler dans une transaction, la facture verrouillée.
     */
    public function recalculer(): void
    {
        if ($this->statut === StatutFacture::Annulee) {
            return;
        }

        $regle = Money::ofMillimes((int) $this->reglements()->sum('montant'));

        $this->montant_regle = $regle;
        $this->statut = match (true) {
            $regle->millimes >= $this->net->millimes => StatutFacture::Payee,
            $regle->isPositive() => StatutFacture::Partiel,
            default => StatutFacture::APayer,
        };
        $this->save();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOuvertes(Builder $query): void
    {
        $query->whereIn('statut', StatutFacture::ouvertes());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeEnRetard(Builder $query, ?CarbonInterface $today = null): void
    {
        $query->whereIn('statut', StatutFacture::ouvertes())
            ->whereDate('echeance', '<', ($today ?? today())->toDateString());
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
        return LogOptions::defaults()->useLogName('factures')
            ->logOnly(['numero', 'client_id', 'net', 'statut'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
