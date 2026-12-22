<?php

namespace App\Models;

use App\Enums\StatutCourrier;
use App\Enums\TypeCourrier;
use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Database\Factories\CourrierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $client_id
 * @property TypeCourrier $type
 * @property CarbonImmutable $recu_le
 * @property string|null $expediteur
 * @property StatutCourrier $statut
 * @property CarbonImmutable|null $remis_le
 * @property CarbonImmutable|null $notifie_le
 */
class Courrier extends Model
{
    /** @use HasFactory<CourrierFactory> */
    use HasFactory;

    use RestreintAuPortail;

    protected $fillable = ['client_id', 'type', 'recu_le', 'expediteur', 'statut', 'remis_le', 'notifie_le'];

    protected $attributes = [
        'statut' => 'recu',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeCourrier::class,
            'statut' => StatutCourrier::class,
            'recu_le' => 'immutable_date',
            'remis_le' => 'immutable_date',
            'notifie_le' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function estARemettre(): bool
    {
        return $this->statut === StatutCourrier::Recu;
    }
}
