<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Exceptions\FactureImmuable;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $facture_id
 * @property int $position
 * @property string $designation
 * @property int $quantite
 * @property string|null $unite
 * @property Money $prix_unitaire
 * @property Money $montant
 */
class FactureLigne extends Model
{
    public $timestamps = false;

    protected $fillable = ['facture_id', 'position', 'designation', 'quantite', 'unite', 'prix_unitaire', 'montant'];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'prix_unitaire' => MoneyCast::class,
            'montant' => MoneyCast::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (self $ligne) => throw FactureImmuable::pour((string) $ligne->facture?->numero));
        static::deleting(fn (self $ligne) => throw FactureImmuable::pour((string) $ligne->facture?->numero));
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }
}
