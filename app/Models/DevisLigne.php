<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $devis_id
 * @property int $position
 * @property string $designation
 * @property int $quantite
 * @property string|null $unite
 * @property Money $prix_unitaire
 * @property Money $montant
 */
class DevisLigne extends Model
{
    public $timestamps = false;

    protected $fillable = ['devis_id', 'position', 'designation', 'quantite', 'unite', 'prix_unitaire', 'montant'];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'prix_unitaire' => MoneyCast::class,
            'montant' => MoneyCast::class,
        ];
    }

    /**
     * @return BelongsTo<Devis, $this>
     */
    public function devis(): BelongsTo
    {
        return $this->belongsTo(Devis::class);
    }
}
