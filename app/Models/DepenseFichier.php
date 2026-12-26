<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Justificatif d'une dépense (disque privé).
 *
 * @property int $id
 * @property int $depense_id
 * @property string $fichier
 * @property string $nom_original
 * @property string $mime
 * @property int $taille
 * @property int|null $depose_par
 */
class DepenseFichier extends Model
{
    protected $fillable = ['depense_id', 'fichier', 'nom_original', 'mime', 'taille', 'depose_par'];

    /**
     * @return BelongsTo<Depense, $this>
     */
    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class);
    }
}
