<?php

namespace App\Models;

use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Demande ou incident d'un client : nouvelle → en cours (→ en attente du client) →
 * résolue → fermée (confirmée par le client ou d'office), avec un délai cible.
 *
 * @property int $id
 * @property int $client_id
 * @property int $categorie_id
 * @property string $titre
 * @property string $description
 * @property string|null $lieu
 * @property string $priorite
 * @property string $statut nouvelle | en_cours | attente | resolue | fermee
 * @property string $origine portail | accueil
 * @property CarbonImmutable $echeance
 * @property int|null $assignee_id
 * @property CarbonImmutable|null $prise_en_charge_le
 * @property CarbonImmutable|null $resolue_le
 * @property CarbonImmutable|null $fermee_le
 * @property int|null $note
 * @property string|null $commentaire_note
 * @property int|null $consommation_id
 * @property CarbonImmutable $created_at
 */
class Demande extends Model
{
    use LogsActivity, RestreintAuPortail;

    public const STATUTS = ['nouvelle', 'en_cours', 'attente', 'resolue', 'fermee'];

    /** Statuts où la demande attend une action du centre (délai cible surveillé). */
    public const OUVERTS = ['nouvelle', 'en_cours', 'attente'];

    protected $fillable = [
        'client_id', 'categorie_id', 'titre', 'description', 'lieu', 'priorite', 'statut', 'origine', 'echeance',
        'assignee_id', 'prise_en_charge_le', 'resolue_le', 'fermee_le', 'note', 'commentaire_note', 'consommation_id', 'cree_par',
    ];

    protected $attributes = ['statut' => 'nouvelle', 'origine' => 'accueil'];

    protected function casts(): array
    {
        return [
            'echeance' => 'immutable_datetime',
            'prise_en_charge_le' => 'immutable_datetime',
            'resolue_le' => 'immutable_datetime',
            'fermee_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'note' => 'integer',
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
     * @return BelongsTo<DemandeCategorie, $this>
     */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(DemandeCategorie::class, 'categorie_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<Consommation, $this>
     */
    public function consommation(): BelongsTo
    {
        return $this->belongsTo(Consommation::class);
    }

    /**
     * @return HasMany<DemandeMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(DemandeMessage::class)->orderBy('id');
    }

    public function reference(): string
    {
        return 'DM-'.$this->created_at->format('Y').'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function estOuverte(): bool
    {
        return in_array($this->statut, self::OUVERTS, true);
    }

    /** Délai dépassé, sauf quand la demande attend une réponse du client. */
    public function enRetard(): bool
    {
        return in_array($this->statut, ['nouvelle', 'en_cours'], true) && $this->echeance->isPast();
    }

    public function statutLabel(): string
    {
        return __('demandes.statuts.'.$this->statut);
    }

    public function statutColor(): string
    {
        return match ($this->statut) {
            'nouvelle' => 'info',
            'en_cours' => 'primary',
            'attente' => 'warning',
            'resolue', 'fermee' => 'success',
            default => 'neutral',
        };
    }

    public static function prioriteColor(string $priorite): string
    {
        return match ($priorite) {
            'urgente' => 'danger',
            'haute' => 'warning',
            'basse' => 'neutral',
            default => 'info',
        };
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeEnRetard(Builder $query): void
    {
        $query->whereIn('statut', ['nouvelle', 'en_cours'])->where('echeance', '<', now());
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
        $id = preg_match('/^(?:DM-\d{4}-)?0*(\d+)$/i', $terme, $m) ? (int) $m[1] : null;
        $query->where(fn (Builder $q) => $q->where('titre', 'like', "%{$terme}%")
            ->orWhereHas('client', fn (Builder $c) => $c->where('raison_sociale', 'like', "%{$terme}%"))
            ->when($id !== null, fn (Builder $w) => $w->orWhereKey($id)));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('demandes')
            ->logOnly(['statut', 'assignee_id', 'priorite', 'note'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
