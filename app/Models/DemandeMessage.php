<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message du fil d'une demande : du client, du personnel, ou note interne (invisible au client).
 *
 * @property int $id
 * @property int $demande_id
 * @property int|null $user_id
 * @property bool $du_client
 * @property bool $interne
 * @property string $contenu
 * @property CarbonImmutable $created_at
 */
class DemandeMessage extends Model
{
    protected $fillable = ['demande_id', 'user_id', 'du_client', 'interne', 'contenu'];

    protected function casts(): array
    {
        return ['du_client' => 'boolean', 'interne' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Demande, $this>
     */
    public function demande(): BelongsTo
    {
        return $this->belongsTo(Demande::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
