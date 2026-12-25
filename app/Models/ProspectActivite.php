<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Historique d'un prospect (note, appel, e-mail, changement d'étape…) et tâches de
 * relance datées (type « tache », faite ou non).
 *
 * @property int $id
 * @property int $prospect_id
 * @property string $type note | appel | email | tache | etape | visite | devis | formulaire | import
 * @property string $contenu
 * @property CarbonImmutable|null $echeance
 * @property CarbonImmutable|null $faite_le
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 */
class ProspectActivite extends Model
{
    public const SAISIES = ['note', 'appel', 'email'];

    protected $table = 'prospect_activites';

    protected $fillable = ['prospect_id', 'type', 'contenu', 'echeance', 'faite_le', 'user_id'];

    protected function casts(): array
    {
        return [
            'echeance' => 'immutable_datetime',
            'faite_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Prospect, $this>
     */
    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function enRetard(): bool
    {
        return $this->type === 'tache' && $this->faite_le === null && $this->echeance !== null && $this->echeance->isPast();
    }
}
