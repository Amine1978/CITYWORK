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
 * Carnet flex vendu à un client. Contenu et prix figés à la vente ; actif au paiement de sa
 * facture (ou dès la vente sur décision de l'accueil, ou s'il est offert), valable
 * validite_mois mois à compter de l'activation. Les soldes se lisent sur les passages.
 *
 * @property int $id
 * @property int $client_id
 * @property int|null $carnet_type_id
 * @property string $nom
 * @property int $journees
 * @property int $demi_journees_salle
 * @property Money $prix_ht
 * @property int $validite_mois
 * @property bool $offert
 * @property int|null $facture_id
 * @property CarbonImmutable|null $active_le
 * @property CarbonImmutable|null $expire_le
 * @property CarbonImmutable|null $annule_le
 * @property CarbonImmutable|null $rappel_envoye_le
 * @property int|null $vendu_par
 * @property int|null $journees_utilisees somme chargée par Carnet::avecSoldes()
 * @property int|null $salle_utilisees somme chargée par Carnet::avecSoldes()
 * @property-read Client $client
 * @property-read Facture|null $facture
 */
class Carnet extends Model
{
    use LogsActivity, RestreintAuPortail;

    public const EN_ATTENTE = 'en_attente';

    public const ACTIF = 'actif';

    public const EPUISE = 'epuise';

    public const EXPIRE = 'expire';

    public const ANNULE = 'annule';

    protected $fillable = [
        'client_id', 'carnet_type_id', 'nom', 'journees', 'demi_journees_salle', 'prix_ht', 'validite_mois',
        'offert', 'facture_id', 'active_le', 'expire_le', 'annule_le', 'rappel_envoye_le', 'vendu_par',
    ];

    protected function casts(): array
    {
        return [
            'journees' => 'integer',
            'demi_journees_salle' => 'integer',
            'prix_ht' => MoneyCast::class,
            'validite_mois' => 'integer',
            'offert' => 'boolean',
            'active_le' => 'immutable_date',
            'expire_le' => 'immutable_date',
            'annule_le' => 'immutable_datetime',
            'rappel_envoye_le' => 'immutable_date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('flex')
            ->logOnly(['client_id', 'nom', 'journees', 'demi_journees_salle', 'prix_ht', 'facture_id', 'active_le', 'expire_le', 'annule_le'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * Ajoute les journées et demi-journées de salle consommées (passages non annulés).
     *
     * @param  Builder<self>  $query
     */
    public function scopeAvecSoldes(Builder $query): void
    {
        $query->withSum(['passages as journees_utilisees' => fn ($q) => $q->where('type', CarnetPassage::JOURNEE)->whereNull('annule_le')], 'quantite')
            ->withSum(['passages as salle_utilisees' => fn ($q) => $q->where('type', CarnetPassage::SALLE)->whereNull('annule_le')], 'quantite');
    }

    /**
     * Carnets utilisables à une date : actifs, non annulés, valables ce jour-là.
     *
     * @param  Builder<self>  $query
     */
    public function scopeValablesLe(Builder $query, CarbonImmutable $date): void
    {
        $query->whereNull('annule_le')->whereNotNull('active_le')
            ->whereDate('active_le', '<=', $date->toDateString())
            ->whereDate('expire_le', '>=', $date->toDateString());
    }

    public function journeesUtilisees(): int
    {
        return (int) ($this->journees_utilisees ?? $this->passages()->where('type', CarnetPassage::JOURNEE)->whereNull('annule_le')->sum('quantite'));
    }

    public function salleUtilisees(): int
    {
        return (int) ($this->salle_utilisees ?? $this->passages()->where('type', CarnetPassage::SALLE)->whereNull('annule_le')->sum('quantite'));
    }

    public function journeesRestantes(): int
    {
        return max(0, $this->journees - $this->journeesUtilisees());
    }

    public function salleRestantes(): int
    {
        return max(0, $this->demi_journees_salle - $this->salleUtilisees());
    }

    public function statut(?CarbonImmutable $today = null): string
    {
        $today ??= CarbonImmutable::today();

        return match (true) {
            $this->annule_le !== null => self::ANNULE,
            $this->active_le === null => self::EN_ATTENTE,
            $this->expire_le !== null && $this->expire_le->lessThan($today) => self::EXPIRE,
            $this->journeesRestantes() === 0 && $this->salleRestantes() === 0 => self::EPUISE,
            default => self::ACTIF,
        };
    }

    public function couleur(): string
    {
        return match ($this->statut()) {
            self::ACTIF => 'success',
            self::EN_ATTENTE => 'warning',
            self::EPUISE => 'info',
            self::EXPIRE => 'neutral',
            default => 'danger',
        };
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<CarnetType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(CarnetType::class, 'carnet_type_id');
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * @return HasMany<CarnetPassage, $this>
     */
    public function passages(): HasMany
    {
        return $this->hasMany(CarnetPassage::class)->orderByDesc('date')->orderByDesc('id');
    }
}
