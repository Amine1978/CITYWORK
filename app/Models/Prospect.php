<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Prospect : contact intéressé par le centre, suivi par étapes jusqu'à devenir client
 * (gagné) ou être abandonné (perdu, avec un motif).
 *
 * @property int $id
 * @property string $nom
 * @property string|null $societe
 * @property string|null $email
 * @property string|null $telephone
 * @property string $source
 * @property int|null $formule_id
 * @property int|null $postes
 * @property CarbonImmutable|null $date_souhaitee
 * @property Money|null $budget
 * @property string|null $besoin
 * @property string $etape
 * @property int $position
 * @property string|null $motif_perte
 * @property string|null $commentaire_perte
 * @property int|null $conseiller_id
 * @property int|null $client_id
 * @property CarbonImmutable|null $gagne_le
 * @property CarbonImmutable|null $perdu_le
 * @property bool $consentement
 * @property string|null $ip
 * @property CarbonImmutable $created_at
 * @property-read int|null $taches_en_retard_count
 */
class Prospect extends Model
{
    use LogsActivity;

    public const ETAPES = ['nouveau', 'contacte', 'visite_prevue', 'visite_faite', 'devis_envoye', 'gagne', 'perdu'];

    /** Étapes en cours (colonnes de travail). */
    public const OUVERTES = ['nouveau', 'contacte', 'visite_prevue', 'visite_faite', 'devis_envoye'];

    public const SOURCES = ['telephone', 'visite', 'email', 'formulaire', 'site_web', 'facebook', 'instagram', 'linkedin', 'google', 'bouche_a_oreille', 'salon', 'partenaire', 'import', 'autre'];

    public const MOTIFS_PERTE = ['prix', 'emplacement', 'concurrent', 'sans_reponse', 'besoin_annule', 'non_conforme', 'autre'];

    protected $fillable = [
        'nom', 'societe', 'email', 'telephone', 'source', 'formule_id', 'postes', 'date_souhaitee', 'budget', 'besoin',
        'etape', 'position', 'motif_perte', 'commentaire_perte', 'conseiller_id', 'client_id', 'gagne_le', 'perdu_le',
        'consentement', 'ip', 'cree_par',
    ];

    protected $attributes = ['etape' => 'nouveau', 'position' => 0, 'consentement' => false];

    protected function casts(): array
    {
        return [
            'date_souhaitee' => 'immutable_date',
            'budget' => MoneyCast::class,
            'postes' => 'integer',
            'position' => 'integer',
            'gagne_le' => 'immutable_datetime',
            'perdu_le' => 'immutable_datetime',
            'consentement' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Formule, $this>
     */
    public function formule(): BelongsTo
    {
        return $this->belongsTo(Formule::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function conseiller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conseiller_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return HasMany<ProspectActivite, $this>
     */
    public function activites(): HasMany
    {
        return $this->hasMany(ProspectActivite::class)->latest('id');
    }

    /**
     * Tâches de relance à faire, la plus urgente d'abord.
     *
     * @return HasMany<ProspectActivite, $this>
     */
    public function tachesAFaire(): HasMany
    {
        return $this->hasMany(ProspectActivite::class)->where('type', 'tache')->whereNull('faite_le')->orderBy('echeance');
    }

    /**
     * @return HasMany<Visite, $this>
     */
    public function visites(): HasMany
    {
        return $this->hasMany(Visite::class)->orderByDesc('debut');
    }

    /**
     * @return HasMany<Devis, $this>
     */
    public function devis(): HasMany
    {
        return $this->hasMany(Devis::class)->latest('id');
    }

    public function estOuvert(): bool
    {
        return in_array($this->etape, self::OUVERTES, true);
    }

    /** « Société (Nom) » ou le nom seul. */
    public function libelle(): string
    {
        return $this->societe ? $this->societe.' ('.$this->nom.')' : $this->nom;
    }

    public function etapeLabel(): string
    {
        return __('prospects.etapes.'.$this->etape);
    }

    public function etapeColor(): string
    {
        return match ($this->etape) {
            'gagne' => 'success',
            'perdu' => 'danger',
            'visite_prevue', 'visite_faite' => 'info',
            'devis_envoye' => 'warning',
            default => 'neutral',
        };
    }

    public function sourceLabel(): string
    {
        return __('prospects.sources.'.$this->source);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $terme): void
    {
        $terme = trim($terme);
        if ($terme === '') {
            return;
        }
        $query->where(fn (Builder $q) => $q->where('nom', 'like', "%{$terme}%")->orWhere('societe', 'like', "%{$terme}%")
            ->orWhere('email', 'like', "%{$terme}%")->orWhere('telephone', 'like', "%{$terme}%"));
    }

    /**
     * Prospect en cours portant le même e-mail ou le même téléphone (doublon).
     */
    public static function doublon(?string $email, ?string $telephone): ?self
    {
        $email = $email !== null ? mb_strtolower(trim($email)) : '';
        $tel = $telephone !== null ? preg_replace('/\D+/', '', $telephone) : '';
        if ($email === '' && ($tel === '' || strlen((string) $tel) < 8)) {
            return null;
        }

        return self::query()->whereIn('etape', self::OUVERTES)
            ->where(function (Builder $q) use ($email, $tel) {
                if ($email !== '') {
                    $q->orWhereRaw('LOWER(email) = ?', [$email]);
                }
                if ($tel !== '' && strlen((string) $tel) >= 8) {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(telephone, ' ', ''), '.', ''), '-', ''), '+', '') LIKE ?", ['%'.substr((string) $tel, -8)]);
                }
            })->orderBy('id')->first();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('prospects')
            ->logOnly(['nom', 'societe', 'etape', 'conseiller_id', 'client_id', 'motif_perte'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
