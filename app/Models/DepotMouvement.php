<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ModeReglement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mouvement d'un dépôt de garantie : encaissement (caisse ou banque), imputation sur une
 * facture (règlement « Dépôt de garantie ») ou remboursement au client.
 *
 * @property int $id
 * @property int $depot_id
 * @property string $type encaissement | imputation | remboursement | trop_percu
 * @property CarbonImmutable $date
 * @property Money $montant
 * @property ModeReglement|null $mode
 * @property string|null $numero
 * @property string|null $banque
 * @property string|null $reference
 * @property int|null $facture_id
 * @property int|null $reglement_id
 * @property int|null $saisi_par
 */
class DepotMouvement extends Model
{
    public const ENCAISSEMENT = 'encaissement';

    public const IMPUTATION = 'imputation';

    public const REMBOURSEMENT = 'remboursement';

    /** Remboursement d'un trop-perçu (avoir partiel sur une facture déjà réglée) : hors caution. */
    public const TROP_PERCU = 'trop_percu';

    protected $fillable = ['depot_id', 'type', 'date', 'montant', 'mode', 'numero', 'banque', 'reference', 'facture_id', 'reglement_id', 'saisi_par'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'montant' => MoneyCast::class,
            'mode' => ModeReglement::class,
        ];
    }

    /**
     * @return BelongsTo<DepotGarantie, $this>
     */
    public function depot(): BelongsTo
    {
        return $this->belongsTo(DepotGarantie::class, 'depot_id');
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }
}
