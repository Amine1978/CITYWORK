<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ModeleFacture;
use App\Enums\NatureFacture;
use App\Enums\StatutFacture;
use App\Enums\TypeFacture;
use App\Exceptions\FactureImmuable;
use App\Models\Concerns\RestreintAuPortail;
use App\Services\CarnetsFlex;
use App\Services\Consommations;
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
 * Pièce de vente émise : mémoire de règlement (MR-…) ou facture (FA-…). Immuable : seuls
 * le suivi des règlements (montant réglé, statut) et l'annulation la font évoluer, plus,
 * pour un mémoire, son édition en facture (numéro FA, date du jour, coordonnées à jour),
 * qui garde le numéro et la date du mémoire.
 *
 * @property int $id
 * @property string $numero Numéro en cours : MR-… tant que c'est un mémoire, puis FA-….
 * @property NatureFacture $nature
 * @property string|null $memoire_numero
 * @property CarbonImmutable|null $memoire_date
 * @property string|null $motif_annulation Annulation d'un mémoire (sans avoir).
 * @property TypeFacture $type
 * @property int $client_id
 * @property int|null $contrat_id
 * @property int|null $devis_id
 * @property CarbonImmutable $date
 * @property CarbonImmutable $echeance
 * @property CarbonImmutable|null $periode_du
 * @property CarbonImmutable|null $periode_au
 * @property string|null $mois
 * @property string|null $mois_fin
 * @property string|null $mois_actif
 * @property int $taux_tva
 * @property Money $total_ht
 * @property Money $tva
 * @property Money $timbre
 * @property Money $net
 * @property Money $montant_regle
 * @property Money $montant_credite avoirs partiels (résiliation : mois facturés au-delà de la sortie)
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
    public const SUIVI = ['statut', 'montant_regle', 'montant_credite', 'mois_actif', 'motif_annulation', 'updated_at'];

    /** Colonnes que l'édition d'un mémoire en facture peut changer. */
    public const EDITION = ['numero', 'nature', 'date', 'echeance', 'client_snapshot', 'centre_snapshot'];

    protected $fillable = [
        'numero', 'nature', 'memoire_numero', 'memoire_date', 'motif_annulation', 'type', 'client_id', 'contrat_id', 'devis_id', 'date', 'echeance',
        'periode_du', 'periode_au', 'mois', 'mois_fin', 'mois_actif', 'taux_tva', 'total_ht', 'tva',
        'timbre', 'net', 'montant_regle', 'montant_credite', 'statut', 'modele', 'client_snapshot',
        'centre_snapshot', 'cree_par',
    ];

    protected $attributes = [
        'nature' => 'facture',
        'statut' => 'a_payer',
        'montant_regle' => 0,
        'montant_credite' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeFacture::class,
            'nature' => NatureFacture::class,
            'memoire_date' => 'immutable_date',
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
            'montant_credite' => MoneyCast::class,
            'client_snapshot' => 'encrypted:array',
            'centre_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $facture) {
            $permises = $facture->getOriginal('nature') === NatureFacture::Memoire && $facture->nature === NatureFacture::Facture
                ? [...self::SUIVI, ...self::EDITION]
                : self::SUIVI;
            if (array_diff(array_keys($facture->getDirty()), $permises) !== []) {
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
     * Suivi El Fatoora (TTN) de la facture.
     *
     * @return HasOne<FactureElectronique, $this>
     */
    public function electronique(): HasOne
    {
        return $this->hasOne(FactureElectronique::class);
    }

    /**
     * Mois d'abonnement couverts (un seul, ou plusieurs si facturé à l'avance).
     *
     * @return HasMany<FactureMois, $this>
     */
    public function moisCouverts(): HasMany
    {
        return $this->hasMany(FactureMois::class)->orderBy('mois');
    }

    /**
     * « 2027-03 » ou « 2027-03 → 2027-05 ».
     */
    public function moisLabel(): string
    {
        if ($this->mois === null) {
            return '';
        }

        return $this->mois_fin !== null && $this->mois_fin !== $this->mois
            ? __('factures.avance.months_range', ['du' => $this->mois, 'au' => $this->mois_fin])
            : $this->mois;
    }

    /**
     * Libère les mois couverts (annulation) : ils redeviennent facturables.
     */
    public function libererMois(): void
    {
        $this->mois_actif = null;
        $this->moisCouverts()->update(['mois_actif' => null]);
        // Les consommations de services de la pièce redeviennent à facturer.
        Consommations::liberer($this);
        // Les carnets flex vendus sur la pièce sont annulés.
        CarnetsFlex::annulerPourFacture($this);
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

    public function estMemoire(): bool
    {
        return $this->nature === NatureFacture::Memoire;
    }

    /**
     * Facture éditée à partir d'un mémoire de règlement.
     */
    public function vientDUnMemoire(): bool
    {
        return ! $this->estMemoire() && $this->memoire_numero !== null;
    }

    /**
     * Titre de la pièce : « Mémoire de règlement N° MR-… » ou « Facture N° FA-… ».
     */
    public function titre(): string
    {
        return $this->estMemoire()
            ? __('factures.memoire_n', ['numero' => $this->numero])
            : __('factures.invoice_n', ['numero' => $this->numero]);
    }

    /**
     * Désignation dans une phrase : « le mémoire de règlement MR-… » ou « la facture FA-… ».
     */
    public function designation(): string
    {
        return __('factures.designation.'.$this->nature->value, ['numero' => $this->numero]);
    }

    public function ttc(): Money
    {
        return $this->total_ht->plus($this->tva);
    }

    public function reste(): Money
    {
        if ($this->statut === StatutFacture::Annulee) {
            return Money::zero();
        }
        $reste = $this->net->minus($this->montant_regle)->minus($this->montant_credite);

        return $reste->isNegative() ? Money::zero() : $reste;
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
        if ($this->estMemoire() && in_array($this->statut, [StatutFacture::Payee, StatutFacture::Annulee], true)) {
            return __('factures.memoire.statuts.'.$this->statut->value); // accord au masculin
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
            $regle->millimes + $this->montant_credite->millimes >= $this->net->millimes => StatutFacture::Payee,
            $regle->isPositive() => StatutFacture::Partiel,
            default => StatutFacture::APayer,
        };
        $this->save();

        // Pièce payée : les carnets flex vendus dessus s'activent.
        if ($this->statut === StatutFacture::Payee) {
            CarnetsFlex::activerPourFacture($this);
        }
    }

    /**
     * Factures proprement dites (hors mémoires de règlement) : chiffre d'affaires, TVA.
     *
     * @param  Builder<self>  $query
     */
    public function scopeFactures(Builder $query): void
    {
        $query->where('nature', NatureFacture::Facture->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeMemoires(Builder $query): void
    {
        $query->where('nature', NatureFacture::Memoire->value);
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
            ->orWhere('memoire_numero', 'like', $like)
            ->orWhereHas('client', fn (Builder $c) => $c->search($term)));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('factures')
            ->logOnly(['numero', 'nature', 'client_id', 'net', 'statut', 'motif_annulation'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
