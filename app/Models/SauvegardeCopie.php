<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Copie d'une archive vers une destination.
 *
 * @property int $id
 * @property int $sauvegarde_id
 * @property int $destination_id
 * @property string $statut envoyee | echec | supprimee
 * @property string|null $id_distant chemin ou identifiant du fichier chez la destination
 * @property string|null $message
 * @property CarbonImmutable|null $envoyee_le
 */
class SauvegardeCopie extends Model
{
    protected $table = 'sauvegarde_copies';

    protected $fillable = ['sauvegarde_id', 'destination_id', 'statut', 'id_distant', 'message', 'envoyee_le'];

    protected function casts(): array
    {
        return ['envoyee_le' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Sauvegarde, $this>
     */
    public function sauvegarde(): BelongsTo
    {
        return $this->belongsTo(Sauvegarde::class);
    }

    /**
     * @return BelongsTo<SauvegardeDestination, $this>
     */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(SauvegardeDestination::class, 'destination_id');
    }
}
