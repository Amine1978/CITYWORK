<?php

namespace App\Models;

use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Passage d'un visiteur : annoncé par le client (portail), puis arrivé et parti, ou annulé /
 * absent. Le téléphone et la pièce d'identité sont chiffrés au repos.
 *
 * @property int $id
 * @property int|null $client_id
 * @property string $nom
 * @property string|null $societe
 * @property string|null $telephone
 * @property string|null $piece_type
 * @property string|null $piece_numero
 * @property string|null $motif
 * @property string $statut annonce | present | parti | annule | absent
 * @property CarbonImmutable|null $attendu_le
 * @property CarbonImmutable|null $arrive_le
 * @property CarbonImmutable|null $parti_le
 * @property int|null $badge
 * @property CarbonImmutable|null $notifie_le
 * @property CarbonImmutable|null $anonymise_le
 * @property int|null $annonce_par
 * @property int|null $enregistre_par
 * @property CarbonImmutable $created_at
 */
class Visiteur extends Model
{
    use LogsActivity, RestreintAuPortail;

    public const STATUTS = ['annonce', 'present', 'parti', 'annule', 'absent'];

    public const PIECES = ['cin', 'passeport', 'permis', 'autre'];

    protected $fillable = [
        'client_id', 'nom', 'societe', 'telephone', 'piece_type', 'piece_numero', 'motif', 'statut',
        'attendu_le', 'arrive_le', 'parti_le', 'badge', 'notifie_le', 'annonce_par', 'enregistre_par',
    ];

    protected $attributes = ['statut' => 'present'];

    protected function casts(): array
    {
        return [
            'telephone' => 'encrypted',
            'piece_numero' => 'encrypted',
            'attendu_le' => 'immutable_datetime',
            'arrive_le' => 'immutable_datetime',
            'parti_le' => 'immutable_datetime',
            'notifie_le' => 'immutable_datetime',
            'anonymise_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'badge' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function annonceur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'annonce_par');
    }

    public function statutLabel(): string
    {
        return __('visiteurs.statuts.'.$this->statut);
    }

    public function statutColor(): string
    {
        return match ($this->statut) {
            'annonce' => 'info',
            'present' => 'warning',
            'parti' => 'success',
            'absent' => 'danger',
            default => 'neutral',
        };
    }

    /** « V-007 » : numéro du badge du jour. */
    public function badgeLibelle(): ?string
    {
        return $this->badge !== null ? 'V-'.str_pad((string) $this->badge, 3, '0', STR_PAD_LEFT) : null;
    }

    /** Pièce d'identité masquée : « CIN ••••5678 ». */
    public function pieceMasquee(): ?string
    {
        if ($this->piece_numero === null || $this->piece_numero === '') {
            return null;
        }

        return __('visiteurs.pieces.'.($this->piece_type ?? 'autre')).' ••••'.mb_substr($this->piece_numero, -4);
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
            ->orWhereHas('client', fn (Builder $c) => $c->where('raison_sociale', 'like', "%{$terme}%")));
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Pas de données personnelles dans le journal : le statut seulement.
        return LogOptions::defaults()->useLogName('visiteurs')->logOnly(['statut'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
