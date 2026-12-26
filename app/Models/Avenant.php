<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Avenant à un contrat : brouillon → envoyé pour signature → appliqué (signé électroniquement
 * ou validé par le centre), ou annulé. « Signé » : signé mais pas encore appliqué (erreur
 * à corriger). Les champs de changement à null (ou change_* faux) restent inchangés.
 *
 * @phpstan-type ServiceLigne array{service_id: int|null, designation: string, unite: string|null, quantite: int, prix_unitaire: int}
 * @phpstan-type Conditions array{formule_id: int, formule: string, prix: int, prix_negocie: bool, bureau_id: int|null, bureau: string|null, date_fin: string, services: list<ServiceLigne>}
 *
 * @property int $id
 * @property int $contrat_id
 * @property int $contrat_origine_id
 * @property int $numero
 * @property CarbonImmutable $date_effet
 * @property string $statut
 * @property bool $change_prix
 * @property Money|null $prix_mensuel
 * @property int|null $formule_id
 * @property bool $change_bureau
 * @property int|null $bureau_id
 * @property CarbonImmutable|null $date_fin
 * @property list<ServiceLigne>|null $services
 * @property string|null $clause
 * @property Conditions $avant
 * @property int|null $contrat_resultant_id
 * @property bool $valide_manuellement
 * @property CarbonImmutable|null $applique_le
 * @property string|null $erreur
 * @property int|null $cree_par
 * @property int|null $applique_par
 * @property CarbonImmutable $created_at
 */
class Avenant extends Model
{
    use LogsActivity, RestreintAuPortail;

    public const BROUILLON = 'brouillon';

    public const ENVOYE = 'envoye';

    public const SIGNE = 'signe';

    public const APPLIQUE = 'applique';

    public const ANNULE = 'annule';

    /** Avenant en cours : un seul à la fois par contrat. */
    public const EN_COURS = [self::BROUILLON, self::ENVOYE, self::SIGNE];

    protected $fillable = [
        'contrat_id', 'contrat_origine_id', 'numero', 'date_effet', 'statut', 'change_prix', 'prix_mensuel', 'formule_id',
        'change_bureau', 'bureau_id', 'date_fin', 'services', 'clause', 'avant', 'contrat_resultant_id',
        'valide_manuellement', 'applique_le', 'erreur', 'cree_par', 'applique_par',
    ];

    protected $attributes = ['statut' => self::BROUILLON];

    protected function casts(): array
    {
        return [
            'date_effet' => 'immutable_date',
            'date_fin' => 'immutable_date',
            'prix_mensuel' => MoneyCast::class,
            'change_prix' => 'boolean',
            'change_bureau' => 'boolean',
            'valide_manuellement' => 'boolean',
            'services' => 'array',
            'avant' => 'array',
            'applique_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'numero' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Contrat, $this>
     */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }

    /**
     * @return BelongsTo<Contrat, $this>
     */
    public function contratResultant(): BelongsTo
    {
        return $this->belongsTo(Contrat::class, 'contrat_resultant_id');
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
     * @return HasMany<SignatureContrat, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(SignatureContrat::class);
    }

    /**
     * @return HasOne<SignatureContrat, $this>
     */
    public function derniereSignature(): HasOne
    {
        return $this->hasOne(SignatureContrat::class)->latestOfMany();
    }

    /** Nouvelle formule, ou null si inchangée. */
    public function nouvelleFormule(): ?Formule
    {
        return $this->formule_id !== null ? $this->formule : null;
    }

    /** Nouveau bureau, ou null si inchangé ou retiré. */
    public function nouveauBureau(): ?Bureau
    {
        return $this->bureau_id !== null ? $this->bureau : null;
    }

    public function changeFormule(): bool
    {
        return $this->formule_id !== null && $this->formule_id !== $this->avant['formule_id'];
    }

    public function changeDateFin(): bool
    {
        return $this->date_fin !== null && $this->date_fin->toDateString() !== $this->avant['date_fin'];
    }

    public function changeServices(): bool
    {
        return $this->services !== null;
    }

    /** Touche la facturation ou la réservation : ouvre une nouvelle période du contrat. */
    public function changeConditions(): bool
    {
        return $this->change_prix || $this->changeFormule() || $this->change_bureau || $this->changeServices();
    }

    public function estModifiable(): bool
    {
        return $this->statut === self::BROUILLON;
    }

    public function estEnCours(): bool
    {
        return in_array($this->statut, self::EN_COURS, true);
    }

    public function libelle(): string
    {
        return __('avenants.libelle', ['numero' => $this->numero]);
    }

    public function statutLabel(): string
    {
        return __('avenants.statuts.'.$this->statut);
    }

    public function statutColor(): string
    {
        return match ($this->statut) {
            self::BROUILLON => 'neutral',
            self::ENVOYE => 'info',
            self::SIGNE => 'warning',
            self::APPLIQUE => 'success',
            default => 'neutral',
        };
    }

    /**
     * Résumé des changements, une ligne par changement (liste, document).
     *
     * @return list<string>
     */
    public function resume(): array
    {
        $a = $this->avant;
        $lignes = [];
        if ($this->changeFormule()) {
            $lignes[] = __('avenants.resume.formule', ['avant' => $a['formule'], 'apres' => $this->nouvelleFormule()->nom ?? '—']);
        }
        if ($this->change_prix) {
            $lignes[] = __('avenants.resume.prix', [
                'avant' => Money::ofMillimes($a['prix'])->format(),
                'apres' => $this->prix_mensuel?->format() ?? __('avenants.prix_formule'),
            ]);
        } elseif ($this->changeFormule()) {
            $lignes[] = __('avenants.resume.prix_formule');
        }
        if ($this->change_bureau) {
            $lignes[] = __('avenants.resume.bureau', ['avant' => $a['bureau'] ?? __('avenants.aucun_bureau'), 'apres' => $this->nouveauBureau()->intitule ?? __('avenants.aucun_bureau')]);
        }
        if ($this->changeServices()) {
            $lignes[] = $this->services === []
                ? __('avenants.resume.services_aucun')
                : __('avenants.resume.services', ['liste' => self::listeServices($this->services)]);
        }
        if ($this->changeDateFin()) {
            $lignes[] = __('avenants.resume.date_fin', ['avant' => Fmt::date($a['date_fin']), 'apres' => Fmt::date($this->date_fin)]);
        }
        if (filled($this->clause)) {
            $lignes[] = __('avenants.resume.clause');
        }

        return $lignes;
    }

    /**
     * « Parking × 1 (50,000 TND HT), Casier × 2 (10,000 TND HT) ».
     *
     * @param  list<ServiceLigne>  $services
     */
    public static function listeServices(array $services): string
    {
        return collect($services)->map(fn (array $s) => $s['designation'].' × '.$s['quantite'].' ('.Money::ofMillimes($s['prix_unitaire'] * $s['quantite'])->format().' HT)')->join(', ');
    }

    /**
     * Le client ne voit que les avenants de ses contrats (portail).
     *
     * @param  Builder<static>  $query
     */
    public function restreindreAuClient(Builder $query, int $clientId): void
    {
        $query->whereHas('contrat', fn (Builder $c) => $c->where('client_id', $clientId));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('contrats')->logOnly(['statut', 'date_effet'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
