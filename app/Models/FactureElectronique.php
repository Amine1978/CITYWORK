<?php

namespace App\Models;

use App\Enums\StatutElFatoora;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce (facture ou avoir) transmise à El Fatoora (TTN).
 *
 * @property int $id
 * @property int|null $facture_id
 * @property int|null $avoir_id
 * @property string $numero
 * @property StatutElFatoora $statut
 * @property string $mode
 * @property string|null $xml
 * @property string|null $id_depot
 * @property string|null $reponse
 * @property string|null $reference_ttn
 * @property CarbonImmutable|null $reference_date
 * @property string|null $qr_code
 * @property string|null $xml_ttn
 * @property list<string>|null $erreurs
 * @property int $tentatives
 * @property CarbonImmutable|null $envoyee_le
 * @property CarbonImmutable|null $validee_le
 * @property CarbonImmutable|null $consultee_le
 * @property-read Facture|null $facture
 * @property-read Avoir|null $avoir
 */
class FactureElectronique extends Model
{
    protected $table = 'factures_electroniques';

    protected $fillable = [
        'facture_id', 'avoir_id', 'numero', 'statut', 'mode', 'xml', 'id_depot', 'reponse', 'reference_ttn',
        'reference_date', 'qr_code', 'xml_ttn', 'erreurs', 'tentatives', 'envoyee_le', 'validee_le', 'consultee_le',
    ];

    protected $attributes = ['tentatives' => 0];

    protected function casts(): array
    {
        return [
            'statut' => StatutElFatoora::class,
            'erreurs' => 'array',
            'reference_date' => 'immutable_datetime',
            'envoyee_le' => 'immutable_datetime',
            'validee_le' => 'immutable_datetime',
            'consultee_le' => 'immutable_datetime',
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
     * @return BelongsTo<Avoir, $this>
     */
    public function avoir(): BelongsTo
    {
        return $this->belongsTo(Avoir::class);
    }

    public function estAvoir(): bool
    {
        return $this->avoir_id !== null;
    }

    /** Client de la pièce (facture, ou facture de l'avoir). */
    public function client(): ?Client
    {
        return $this->estAvoir() ? $this->avoir?->facture->client : $this->facture?->client;
    }

    public function qrDataUri(): ?string
    {
        return $this->qr_code ? 'data:image/png;base64,'.$this->qr_code : null;
    }
}
