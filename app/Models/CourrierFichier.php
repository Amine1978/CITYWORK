<?php

namespace App\Models;

use App\Models\Concerns\RestreintAuPortail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Page ou fichier scanné d'un courrier (disque privé).
 *
 * @property int $id
 * @property int $courrier_id
 * @property string $fichier
 * @property string $nom_original
 * @property string $mime
 * @property int $taille
 * @property int $position
 */
class CourrierFichier extends Model
{
    use RestreintAuPortail;

    protected $fillable = ['courrier_id', 'fichier', 'nom_original', 'mime', 'taille', 'position'];

    protected function casts(): array
    {
        return ['taille' => 'integer', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<Courrier, $this>
     */
    public function courrier(): BelongsTo
    {
        return $this->belongsTo(Courrier::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function restreindreAuClient(Builder $query, int $clientId): void
    {
        $query->whereHas('courrier', fn (Builder $q) => $q->where('client_id', $clientId));
    }
}
