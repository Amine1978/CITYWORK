<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catégorie de demande : priorité et délai cible de traitement, service à facturer proposé.
 *
 * @property int $id
 * @property string $nom
 * @property string $priorite basse | normale | haute | urgente
 * @property int $delai_heures
 * @property int|null $service_id
 * @property bool $actif
 * @property int $position
 */
class DemandeCategorie extends Model
{
    public const PRIORITES = ['basse', 'normale', 'haute', 'urgente'];

    protected $table = 'demande_categories';

    protected $fillable = ['nom', 'priorite', 'delai_heures', 'service_id', 'actif', 'position'];

    protected $attributes = ['priorite' => 'normale', 'delai_heures' => 24, 'actif' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['delai_heures' => 'integer', 'actif' => 'boolean', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return HasMany<Demande, $this>
     */
    public function demandes(): HasMany
    {
        return $this->hasMany(Demande::class, 'categorie_id');
    }

    /** « 4 h », « 2 jours ». */
    public function delaiLisible(): string
    {
        return $this->delai_heures % 24 === 0
            ? trans_choice('demandes.delai.jours', intdiv($this->delai_heures, 24), ['count' => intdiv($this->delai_heures, 24)])
            : trans_choice('demandes.delai.heures', $this->delai_heures, ['count' => $this->delai_heures]);
    }
}
