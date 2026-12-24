<?php

namespace App\Models;

use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal des avis envoyés aux clients (e-mail, SMS, WhatsApp), avec le résultat.
 *
 * @property int $id
 * @property int|null $client_id
 * @property int|null $courrier_id
 * @property string $canal email | sms | whatsapp
 * @property string $fournisseur
 * @property string $destinataire
 * @property string $message
 * @property string $statut envoye | simule | echec
 * @property string|null $reference
 * @property string|null $erreur
 * @property CarbonImmutable $created_at
 */
class EnvoiNotification extends Model
{
    use RestreintAuPortail;

    protected $table = 'envois_notifications';

    protected $fillable = ['client_id', 'courrier_id', 'canal', 'fournisseur', 'destinataire', 'message', 'statut', 'reference', 'erreur'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
