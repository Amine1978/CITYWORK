<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\EtatContrat;
use App\Enums\StatutContrat;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ContratFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Contrat d'un client pour une période. Le renouvellement crée un nouveau contrat ;
 * l'ancien passe au statut « renouvelé » et reste dans l'historique.
 *
 * @property int $id
 * @property int $client_id
 * @property int $formule_id
 * @property int|null $bureau_id
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable $date_fin
 * @property Money|null $prix_mensuel Prix négocié ; null = équivalent mensuel de la formule.
 * @property StatutContrat $statut
 * @property int|null $precedent_id
 */
class Contrat extends Model
{
    /** @use HasFactory<ContratFactory> */
    use HasFactory, LogsActivity;

    use RestreintAuPortail;

    protected $fillable = [
        'client_id', 'formule_id', 'bureau_id', 'date_debut', 'date_fin',
        'prix_mensuel', 'statut', 'precedent_id',
    ];

    protected $attributes = [
        'statut' => 'actif',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'immutable_date',
            'date_fin' => 'immutable_date',
            'prix_mensuel' => MoneyCast::class,
            'statut' => StatutContrat::class,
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
     * @return BelongsTo<Bureau, $this>
     */
    public function bureau(): BelongsTo
    {
        return $this->belongsTo(Bureau::class);
    }

    /**
     * @return BelongsTo<Contrat, $this>
     */
    public function precedent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'precedent_id');
    }

    /**
     * @return HasOne<Contrat, $this>
     */
    public function successeur(): HasOne
    {
        return $this->hasOne(self::class, 'precedent_id');
    }

    /**
     * @return HasOne<Occupation, $this>
     */
    public function occupation(): HasOne
    {
        return $this->hasOne(Occupation::class);
    }

    public function aUnPrixNegocie(): bool
    {
        return $this->prix_mensuel !== null;
    }

    /**
     * Prix mensuel HT facturé : prix négocié, sinon équivalent mensuel de la formule.
     */
    public function prixMensuelEffectif(): Money
    {
        return $this->prix_mensuel ?? $this->formule->equivalentMensuel();
    }

    /**
     * Jours restants jusqu'à la fin (négatif si expiré).
     */
    public function joursRestants(?CarbonInterface $today = null): int
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();

        return (int) $today->diffInDays($this->date_fin->startOfDay(), false);
    }

    public function etat(?CarbonInterface $today = null): EtatContrat
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();

        if ($this->statut === StatutContrat::Renouvele) {
            return EtatContrat::Renouvele;
        }
        if ($this->statut === StatutContrat::Annule) {
            return EtatContrat::Annule;
        }
        if ($this->date_debut->greaterThan($today)) {
            return EtatContrat::AVenir;
        }

        $jours = $this->joursRestants($today);

        return match (true) {
            $jours < 0 => EtatContrat::Expire,
            $jours <= (int) config('citywork.alerte_renouvellement_jours') => EtatContrat::BientotExpire,
            default => EtatContrat::Actif,
        };
    }

    public function etatLabel(?CarbonInterface $today = null): string
    {
        $etat = $this->etat($today);
        $jours = $this->joursRestants($today);

        return match ($etat) {
            EtatContrat::Expire => trans_choice('contrats.etats.expire', -$jours, ['count' => -$jours]),
            EtatContrat::BientotExpire => trans_choice('contrats.etats.bientot_expire', $jours, ['count' => $jours]),
            default => __('contrats.etats.'.$etat->value),
        };
    }

    public function estRenouvelable(): bool
    {
        return $this->statut === StatutContrat::Actif;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeEnCours(Builder $query): void
    {
        $query->where('statut', StatutContrat::Actif->value);
    }

    /**
     * @return HasMany<SignatureContrat, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(SignatureContrat::class);
    }

    /**
     * Dernière demande de signature (envoyée, signée ou annulée).
     *
     * @return HasOne<SignatureContrat, $this>
     */
    public function derniereSignature(): HasOne
    {
        return $this->hasOne(SignatureContrat::class)->latestOfMany();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('contrats')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
