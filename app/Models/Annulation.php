<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Annulation d'une réservation (salle ou bureau), avec ou sans frais.
 *
 * @property int $id
 * @property int $client_id
 * @property string $type salle, bureau
 * @property string $libelle
 * @property CarbonImmutable $debut
 * @property CarbonImmutable $fin
 * @property Money $reference
 * @property Money $frais
 * @property string $regle gratuit, frais, offert
 * @property bool $par_le_client
 * @property int|null $consommation_id
 * @property list<string>|null $pieces_annulees
 * @property int|null $contrat_id
 * @property CarbonImmutable $created_at
 */
class Annulation extends Model
{
    public const GRATUIT = 'gratuit';

    public const FRAIS = 'frais';

    public const OFFERT = 'offert';

    protected $fillable = ['client_id', 'type', 'libelle', 'debut', 'fin', 'reference', 'frais', 'regle', 'par_le_client', 'consommation_id', 'pieces_annulees', 'contrat_id', 'cree_par'];

    protected function casts(): array
    {
        return [
            'debut' => 'immutable_date',
            'fin' => 'immutable_date',
            'reference' => MoneyCast::class,
            'frais' => MoneyCast::class,
            'par_le_client' => 'boolean',
            'pieces_annulees' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** Résumé pour la notification : frais et pièces annulées. */
    public function resume(): string
    {
        $texte = $this->frais->isZero() ? __('annulations.done_free') : __('annulations.done_fees', ['montant' => $this->frais->format()]);
        if ($this->pieces_annulees) {
            $texte .= ' '.__('annulations.done_pieces', ['pieces' => implode(', ', $this->pieces_annulees)]);
        }

        return $texte;
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Consommation, $this>
     */
    public function consommation(): BelongsTo
    {
        return $this->belongsTo(Consommation::class);
    }
}
