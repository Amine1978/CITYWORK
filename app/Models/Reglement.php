<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ModeReglement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property int $facture_id
 * @property CarbonImmutable $date
 * @property ModeReglement $mode
 * @property string|null $reference
 * @property Money $montant
 * @property string|null $numero N° du chèque ou de la traite.
 * @property string|null $banque
 * @property CarbonImmutable|null $echeance Échéance de la traite.
 * @property CarbonImmutable|null $rapproche_le
 * @property string $source manuel ou releve.
 * @property int|null $saisi_par
 */
class Reglement extends Model
{
    use LogsActivity;

    protected $fillable = [
        'facture_id', 'date', 'mode', 'reference', 'montant', 'numero', 'banque',
        'echeance', 'rapproche_le', 'source', 'saisi_par',
    ];

    protected $attributes = [
        'source' => 'manuel',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'echeance' => 'immutable_date',
            'rapproche_le' => 'immutable_date',
            'mode' => ModeReglement::class,
            'montant' => MoneyCast::class,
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
    public function saisiPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }

    /**
     * Référence lisible : n° de chèque ou de traite, banque, référence libre.
     */
    public function referenceComplete(): string
    {
        return collect([
            $this->numero ? __('factures.payment.numero_short', ['numero' => $this->numero]) : null,
            $this->banque,
            $this->reference,
        ])->filter()->implode(' · ');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('reglements')
            ->logOnly(['facture_id', 'date', 'mode', 'montant', 'numero', 'banque', 'rapproche_le'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
