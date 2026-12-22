<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\NiveauRelance;
use App\Enums\StatutRelance;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relance d'une facture impayée (journal des envois).
 *
 * @property int $id
 * @property int $facture_id
 * @property NiveauRelance $niveau
 * @property string $canal
 * @property string $destinataire
 * @property string $objet
 * @property string $message
 * @property Money $montant Reste à payer cité.
 * @property StatutRelance $statut
 * @property string|null $erreur
 * @property bool $automatique
 * @property CarbonImmutable|null $envoyee_le
 * @property int|null $envoye_par
 * @property CarbonImmutable $created_at
 */
class Relance extends Model
{
    use RestreintAuPortail;

    protected $fillable = [
        'facture_id', 'niveau', 'canal', 'destinataire', 'objet', 'message', 'montant',
        'statut', 'erreur', 'automatique', 'envoyee_le', 'envoye_par',
    ];

    protected function casts(): array
    {
        return [
            'niveau' => NiveauRelance::class,
            'statut' => StatutRelance::class,
            'montant' => MoneyCast::class,
            'automatique' => 'boolean',
            'envoyee_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function envoyePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'envoye_par');
    }

    /**
     * Portail : rattaché au client par sa facture.
     *
     * @param  Builder<static>  $query
     */
    public function restreindreAuClient(Builder $query, int $clientId): void
    {
        $query->whereHas('facture', fn ($f) => $f->where('client_id', $clientId));
    }
}
