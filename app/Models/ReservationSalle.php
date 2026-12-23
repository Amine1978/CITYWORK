<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\Creneau;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Réservation d'une salle de réunion pour une demi-journée ou une journée. Une réservation
 * « du … au … » crée une ligne par jour, reliées par le même groupe.
 *
 * @property int $id
 * @property int $salle_id
 * @property int $client_id
 * @property string|null $groupe Période à laquelle appartient le jour (null : jour isolé).
 * @property CarbonImmutable $date
 * @property Creneau $creneau
 * @property string|null $objet
 * @property int|null $participants
 * @property Money $prix_ht Tarif du créneau.
 * @property int $demi_journees_incluses Demi-journées décomptées du forfait de la formule.
 * @property Money $montant_ht Montant à facturer.
 * @property string $origine accueil ou portail.
 * @property int|null $facture_id
 * @property CarbonImmutable|null $annulee_le
 * @property int|null $cree_par
 * @property-read Salle $salle
 * @property-read Client $client
 * @property-read Facture|null $facture
 * @property-read Collection<int, ReservationSalle> $jours
 */
class ReservationSalle extends Model
{
    use LogsActivity, RestreintAuPortail;

    protected $table = 'reservations_salles';

    protected $fillable = [
        'salle_id', 'client_id', 'groupe', 'date', 'creneau', 'objet', 'participants', 'prix_ht',
        'demi_journees_incluses', 'montant_ht', 'origine', 'facture_id', 'annulee_le', 'cree_par',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'creneau' => Creneau::class,
            'participants' => 'integer',
            'prix_ht' => MoneyCast::class,
            'demi_journees_incluses' => 'integer',
            'montant_ht' => MoneyCast::class,
            'annulee_le' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Salle, $this>
     */
    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * Tous les jours de la même période (vide pour un jour isolé).
     *
     * @return HasMany<ReservationSalle, $this>
     */
    public function jours(): HasMany
    {
        return $this->hasMany(self::class, 'groupe', 'groupe')->orderBy('date');
    }

    public function estPeriode(): bool
    {
        return $this->groupe !== null;
    }

    /**
     * @param  Builder<ReservationSalle>  $query
     */
    public function scopeConfirmees(Builder $query): void
    {
        $query->whereNull('annulee_le');
    }

    /**
     * Réservations à facturer : confirmées, payantes et pas encore facturées.
     *
     * @param  Builder<ReservationSalle>  $query
     */
    public function scopeAFacturer(Builder $query): void
    {
        $query->whereNull('annulee_le')->whereNull('facture_id')->where('montant_ht', '>', 0);
    }

    public function estAnnulee(): bool
    {
        return $this->annulee_le !== null;
    }

    public function estAFacturer(): bool
    {
        return ! $this->estAnnulee() && $this->facture_id === null && $this->montant_ht->millimes > 0;
    }

    public function debut(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date->toDateString().' '.$this->creneau->debut());
    }

    /**
     * Le client peut annuler depuis le portail jusqu'à N heures avant le début.
     */
    public function annulableParLeClient(?CarbonImmutable $maintenant = null): bool
    {
        $maintenant ??= CarbonImmutable::now();

        return ! $this->estAnnulee() && $this->facture_id === null
            && $maintenant->lessThanOrEqualTo($this->debut()->subHours((int) config('citywork.salles.delai_annulation_heures')));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('salles')
            ->logOnly(['salle_id', 'client_id', 'groupe', 'date', 'creneau', 'montant_ht', 'facture_id', 'annulee_le'])->logOnlyDirty();
    }
}
