<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\EtatContrat;
use App\Enums\StatutContrat;
use App\Models\Concerns\RestreintAuPortail;
use App\Services\DepotsGarantie;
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
 * @property CarbonImmutable|null $date_fin_initiale fin prévue avant la résiliation
 * @property string|null $resiliation_statut demandee | refusee | effectuee
 * @property CarbonImmutable|null $resiliation_demandee_le
 * @property CarbonImmutable|null $resiliation_souhaitee date de sortie demandée
 * @property bool $resiliation_par_client
 * @property string|null $resiliation_motif
 * @property string|null $resiliation_refus
 * @property CarbonImmutable|null $resilie_le
 * @property int|null $resilie_par
 * @property int|null $issu_avenant_id période issue d’un avenant
 */
class Contrat extends Model
{
    /** @use HasFactory<ContratFactory> */
    use HasFactory, LogsActivity;

    use RestreintAuPortail;

    protected $fillable = [
        'client_id', 'formule_id', 'bureau_id', 'date_debut', 'date_fin',
        'prix_mensuel', 'statut', 'precedent_id', 'date_fin_initiale', 'resiliation_statut',
        'resiliation_demandee_le', 'resiliation_souhaitee', 'resiliation_par_client', 'resiliation_motif',
        'resiliation_refus', 'resilie_le', 'resilie_par', 'issu_avenant_id',
    ];

    protected static function booted(): void
    {
        // Dépôt de garantie : demandé selon la formule, ou repris du contrat renouvelé.
        static::created(fn (self $contrat) => app(DepotsGarantie::class)->pourContrat($contrat));
    }

    public const RESILIATION_DEMANDEE = 'demandee';

    public const RESILIATION_REFUSEE = 'refusee';

    public const RESILIATION_EFFECTUEE = 'effectuee';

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
            'date_fin_initiale' => 'immutable_date',
            'resiliation_demandee_le' => 'immutable_date',
            'resiliation_souhaitee' => 'immutable_date',
            'resiliation_par_client' => 'boolean',
            'resilie_le' => 'immutable_date',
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
        if ($this->statut === StatutContrat::Resilie) {
            return EtatContrat::Resilie;
        }
        if ($this->statut === StatutContrat::Modifie) {
            return EtatContrat::Modifie;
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
            EtatContrat::Resilie => __('contrats.etats.resilie', ['date' => $this->date_fin->format('d/m/Y')]),
            EtatContrat::Modifie => __('contrats.etats.modifie', ['date' => $this->date_fin->format('d/m/Y')]),
            default => __('contrats.etats.'.$etat->value),
        };
    }

    public function estRenouvelable(): bool
    {
        return $this->statut === StatutContrat::Actif;
    }

    /** Résiliable : contrat actif (pas renouvelé, annulé ni déjà résilié) qui n'est pas terminé. */
    public function estResiliable(?CarbonInterface $today = null): bool
    {
        return $this->statut === StatutContrat::Actif
            && $this->date_fin->greaterThanOrEqualTo(($today ?? CarbonImmutable::today())->startOfDay());
    }

    public function resiliationDemandee(): bool
    {
        return $this->resiliation_statut === self::RESILIATION_DEMANDEE && $this->statut === StatutContrat::Actif;
    }

    /**
     * Date de sortie au plus tôt : demande + préavis (réglage « Préavis de résiliation »),
     * jamais avant le début du contrat ni après sa fin.
     */
    public function sortieAuPlusTot(?CarbonInterface $demande = null): CarbonImmutable
    {
        $demande = CarbonImmutable::instance($demande ?? CarbonImmutable::today())->startOfDay();
        $sortie = $demande->addMonthsNoOverflow((int) config('citywork.preavis_mois'))->subDay();

        return $sortie->max($this->date_debut)->min($this->date_fin);
    }

    /**
     * @return HasOne<DepotGarantie, $this>
     */
    public function depot(): HasOne
    {
        return $this->hasOne(DepotGarantie::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeEnCours(Builder $query): void
    {
        // Un contrat résilié reste en cours jusqu'à sa date de sortie.
        $query->whereIn('statut', [StatutContrat::Actif->value, StatutContrat::Resilie->value, StatutContrat::Modifie->value]);
    }

    /**
     * @return HasMany<SignatureContrat, $this>
     */
    public function signatures(): HasMany
    {
        // Signatures du contrat lui-même ; celles des avenants sont rattachées à l'avenant.
        return $this->hasMany(SignatureContrat::class)->whereNull('avenant_id');
    }

    /**
     * Services facturés chaque mois avec la redevance (parking, casier, postes…).
     *
     * @return HasMany<ContratService, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(ContratService::class)->orderBy('id');
    }

    /**
     * Avenants portant sur ce contrat (cette période).
     *
     * @return HasMany<Avenant, $this>
     */
    public function avenants(): HasMany
    {
        return $this->hasMany(Avenant::class)->orderBy('numero');
    }

    /**
     * Avenant dont cette période est issue.
     *
     * @return BelongsTo<Avenant, $this>
     */
    public function issuAvenant(): BelongsTo
    {
        return $this->belongsTo(Avenant::class, 'issu_avenant_id');
    }

    /** Premier contrat de la chaîne d'avenants (numérotation des avenants, début d'origine). */
    public function origine(): self
    {
        $c = $this;
        $garde = 0;
        while ($c->issu_avenant_id !== null && $c->precedent_id !== null && $garde++ < 50) {
            $precedent = self::query()->find($c->precedent_id);
            if ($precedent === null) {
                break;
            }
            $c = $precedent;
        }

        return $c;
    }

    /** Fin de la dernière période issue d'avenants (la sienne sinon). */
    public function finDeChaine(): CarbonImmutable
    {
        $c = $this;
        $garde = 0;
        while ($c->statut === StatutContrat::Modifie && $garde++ < 50) {
            $suivant = self::query()->where('precedent_id', $c->id)->whereNotNull('issu_avenant_id')->first();
            if ($suivant === null) {
                break;
            }
            $c = $suivant;
        }

        return $c->date_fin;
    }

    /** Total HT des services mensuels. */
    public function totalServices(): Money
    {
        return Money::ofMillimes((int) $this->services->sum(fn (ContratService $s) => $s->prix_unitaire->millimes * $s->quantite));
    }

    /**
     * Dernière demande de signature (envoyée, signée ou annulée).
     *
     * @return HasOne<SignatureContrat, $this>
     */
    public function derniereSignature(): HasOne
    {
        return $this->hasOne(SignatureContrat::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereNull('avenant_id'));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('contrats')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
