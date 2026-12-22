<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ModeReglement;
use App\Enums\StatutLigneReleve;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Crédit d'un relevé bancaire, à rapprocher d'une facture.
 *
 * @property int $id
 * @property int $releve_id
 * @property int $position N° de ligne dans le fichier.
 * @property CarbonImmutable $date_operation
 * @property string $libelle
 * @property string|null $reference Réf. valeur (n° de chèque ou de traite).
 * @property string|null $compte
 * @property Money $montant
 * @property ModeReglement $mode Mode déduit du libellé.
 * @property StatutLigneReleve $statut
 * @property string $empreinte
 * @property int|null $facture_id Facture proposée ou choisie.
 * @property int|null $score Score de la proposition ; null si la facture a été choisie à la main.
 * @property list<string>|null $raisons Raisons du score (numero, compte, montant, nom).
 * @property int|null $reglement_id Règlement créé ou rapproché.
 * @property CarbonImmutable|null $traite_le
 * @property int|null $traite_par
 */
class ReleveLigne extends Model
{
    protected $fillable = [
        'releve_id', 'position', 'date_operation', 'libelle', 'reference', 'compte', 'montant', 'mode',
        'statut', 'empreinte', 'facture_id', 'score', 'raisons', 'reglement_id', 'traite_le', 'traite_par',
    ];

    protected function casts(): array
    {
        return [
            'date_operation' => 'immutable_date',
            'montant' => MoneyCast::class,
            'mode' => ModeReglement::class,
            'statut' => StatutLigneReleve::class,
            'traite_le' => 'immutable_datetime',
            'score' => 'integer',
            'raisons' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ReleveImporte, $this>
     */
    public function releve(): BelongsTo
    {
        return $this->belongsTo(ReleveImporte::class, 'releve_id');
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * @return BelongsTo<Reglement, $this>
     */
    public function reglement(): BelongsTo
    {
        return $this->belongsTo(Reglement::class);
    }

    /**
     * Empreinte servant à repérer les doublons : date, montant et référence (ou, à défaut,
     * libellé), sans tenir compte de la casse, des espaces ni des zéros de tête.
     */
    public static function empreinte(CarbonImmutable $date, Money $montant, ?string $reference, string $libelle): string
    {
        $ref = trim((string) $reference) !== '' ? ltrim((string) preg_replace('/\s+/', '', (string) $reference), '0') : '';
        $cle = $ref !== '' ? 'R:'.mb_strtoupper($ref) : 'L:'.mb_strtoupper((string) preg_replace('/\s+/', ' ', trim($libelle)));

        return sha1($date->toDateString().'|'.$montant->millimes.'|'.$cle);
    }
}
