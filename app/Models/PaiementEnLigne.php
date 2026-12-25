<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Tentative de paiement en ligne d'une facture, d'un mémoire ou d'un avis d'échéance.
 *
 * @property int $id
 * @property string $uuid
 * @property int $client_id
 * @property int|null $facture_id
 * @property int|null $avis_echeance_id
 * @property string $prestataire
 * @property string|null $reference_prestataire
 * @property Money $montant
 * @property Money $frais
 * @property string $statut en_attente | paye | echoue | a_verifier
 * @property string|null $moyen
 * @property string|null $message
 * @property int|null $reglement_id
 * @property CarbonImmutable|null $paye_le
 * @property int|null $initie_par
 * @property string|null $ip
 * @property CarbonImmutable $created_at
 * @property-read Client $client
 * @property-read Facture|null $facture
 * @property-read AvisEcheance|null $avis
 * @property-read Reglement|null $reglement
 */
class PaiementEnLigne extends Model
{
    use LogsActivity, RestreintAuPortail;

    public const EN_ATTENTE = 'en_attente';

    public const PAYE = 'paye';

    public const ECHOUE = 'echoue';

    public const A_VERIFIER = 'a_verifier';

    protected $table = 'paiements_en_ligne';

    protected $fillable = ['uuid', 'client_id', 'facture_id', 'avis_echeance_id', 'prestataire', 'reference_prestataire', 'montant', 'frais',
        'statut', 'moyen', 'message', 'reglement_id', 'paye_le', 'initie_par', 'ip'];

    protected $attributes = ['statut' => self::EN_ATTENTE, 'frais' => 0];

    protected function casts(): array
    {
        return [
            'montant' => MoneyCast::class,
            'frais' => MoneyCast::class,
            'paye_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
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
     * @return BelongsTo<AvisEcheance, $this>
     */
    public function avis(): BelongsTo
    {
        return $this->belongsTo(AvisEcheance::class, 'avis_echeance_id');
    }

    /**
     * @return BelongsTo<Reglement, $this>
     */
    public function reglement(): BelongsTo
    {
        return $this->belongsTo(Reglement::class);
    }

    public function estPaye(): bool
    {
        return $this->statut === self::PAYE;
    }

    public function estEnAttente(): bool
    {
        return $this->statut === self::EN_ATTENTE;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('paiements')->logOnly(['statut', 'montant', 'reglement_id', 'reference_prestataire'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
