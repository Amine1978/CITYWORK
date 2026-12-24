<?php

namespace App\Models;

use App\Enums\StatutCourrier;
use App\Enums\TypeCourrier;
use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Database\Factories\CourrierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $client_id
 * @property TypeCourrier $type
 * @property CarbonImmutable $recu_le
 * @property string|null $expediteur
 * @property StatutCourrier $statut
 * @property CarbonImmutable|null $remis_le
 * @property CarbonImmutable|null $notifie_le
 * @property string|null $scan_statut demande | fait
 * @property bool $scan_contenu contenu (pli ouvert) ou enveloppe seulement
 * @property CarbonImmutable|null $scan_demande_le
 * @property bool $scan_par_client
 * @property CarbonImmutable|null $numerise_le
 * @property int|null $consommation_id
 */
class Courrier extends Model
{
    /** @use HasFactory<CourrierFactory> */
    use HasFactory;

    use RestreintAuPortail;

    public const SCAN_DEMANDE = 'demande';

    public const SCAN_FAIT = 'fait';

    protected $fillable = ['client_id', 'type', 'recu_le', 'expediteur', 'statut', 'remis_le', 'notifie_le',
        'scan_statut', 'scan_contenu', 'scan_demande_le', 'scan_par_client', 'numerise_le', 'consommation_id'];

    protected $attributes = [
        'statut' => 'recu',
        'scan_contenu' => true,
        'scan_par_client' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeCourrier::class,
            'statut' => StatutCourrier::class,
            'recu_le' => 'immutable_date',
            'remis_le' => 'immutable_date',
            'notifie_le' => 'immutable_datetime',
            'scan_demande_le' => 'immutable_datetime',
            'numerise_le' => 'immutable_datetime',
            'scan_contenu' => 'boolean',
            'scan_par_client' => 'boolean',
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
     * @return HasMany<CourrierFichier, $this>
     */
    public function fichiers(): HasMany
    {
        return $this->hasMany(CourrierFichier::class)->orderBy('position')->orderBy('id');
    }

    public function estNumerise(): bool
    {
        return $this->scan_statut === self::SCAN_FAIT;
    }

    public function scanDemande(): bool
    {
        return $this->scan_statut === self::SCAN_DEMANDE;
    }

    public function estARemettre(): bool
    {
        return $this->statut === StatutCourrier::Recu;
    }
}
