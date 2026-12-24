<?php

namespace App\Models;

use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Pièce déposée au dossier de domiciliation d'un client (fichier privé). Déposée par le
 * client sur le portail, elle attend la validation du centre ; déposée par le centre, elle
 * est validée d'office. Les pièces remplacées restent au dossier (historique).
 *
 * @property int $id
 * @property int $client_id
 * @property int $piece_type_id
 * @property string $fichier chemin sur le disque privé
 * @property string $nom_original
 * @property string $mime
 * @property int $taille
 * @property CarbonImmutable|null $delivre_le
 * @property CarbonImmutable|null $expire_le
 * @property string $statut en_attente | validee | refusee
 * @property string|null $motif_refus
 * @property bool $par_client
 * @property int|null $depose_par
 * @property int|null $valide_par
 * @property CarbonImmutable|null $valide_le
 * @property CarbonImmutable $created_at
 */
class DossierPiece extends Model
{
    use LogsActivity, RestreintAuPortail;

    public const EN_ATTENTE = 'en_attente';

    public const VALIDEE = 'validee';

    public const REFUSEE = 'refusee';

    protected $fillable = ['client_id', 'piece_type_id', 'fichier', 'nom_original', 'mime', 'taille', 'delivre_le', 'expire_le',
        'statut', 'motif_refus', 'par_client', 'depose_par', 'valide_par', 'valide_le'];

    protected $attributes = ['statut' => self::EN_ATTENTE, 'par_client' => false];

    protected function casts(): array
    {
        return [
            'delivre_le' => 'immutable_date',
            'expire_le' => 'immutable_date',
            'valide_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'par_client' => 'boolean',
            'taille' => 'integer',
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
     * @return BelongsTo<PieceType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(PieceType::class, 'piece_type_id');
    }

    public function estExpiree(?CarbonImmutable $today = null): bool
    {
        return $this->expire_le !== null && $this->expire_le->lt(($today ?? CarbonImmutable::today())->startOfDay());
    }

    public function tailleLabel(): string
    {
        return $this->taille >= 1_048_576
            ? number_format($this->taille / 1_048_576, 1, ',', ' ').' Mo'
            : max(1, (int) round($this->taille / 1024)).' ko';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('dossiers')->logOnly(['piece_type_id', 'statut', 'expire_le', 'motif_refus'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
