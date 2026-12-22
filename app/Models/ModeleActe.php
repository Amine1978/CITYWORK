<?php

namespace App\Models;

use App\Enums\TypeActe;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une version d'un modèle de document. Les versions ne sont jamais modifiées : enregistrer
 * ou restaurer crée une nouvelle version.
 *
 * @property int $id
 * @property TypeActe $type
 * @property int $version
 * @property array{titre: string, articles?: list<array{titre: string, texte: string}>, texte?: string} $contenu
 * @property string|null $note
 * @property int|null $auteur_id
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $auteur
 */
class ModeleActe extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'modeles_actes';

    protected $fillable = ['type', 'version', 'contenu', 'note', 'auteur_id'];

    protected function casts(): array
    {
        return [
            'type' => TypeActe::class,
            'version' => 'integer',
            'contenu' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
