<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mois d'abonnement couvert par une pièce (mémoire ou facture).
 *
 * @property int $id
 * @property int $facture_id
 * @property int $client_id
 * @property string $mois
 * @property string|null $mois_actif
 */
class FactureMois extends Model
{
    protected $table = 'facture_mois';

    public $timestamps = false;

    protected $fillable = ['facture_id', 'client_id', 'mois', 'mois_actif'];

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }
}
