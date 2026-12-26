<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Mouvement de la caisse hors règlements et dépenses : versement en banque, retrait de la
 * banque, ou comptage (le montant compté devient le solde de fin de journée).
 *
 * @property int $id
 * @property string $type
 * @property CarbonImmutable $date
 * @property Money $montant
 * @property string|null $note
 * @property int|null $saisi_par
 */
class CaisseMouvement extends Model
{
    use LogsActivity;

    public const VERSEMENT = 'versement';

    public const RETRAIT = 'retrait';

    public const COMPTAGE = 'comptage';

    public const TYPES = [self::VERSEMENT, self::RETRAIT, self::COMPTAGE];

    protected $fillable = ['type', 'date', 'montant', 'note', 'saisi_par'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'montant' => MoneyCast::class];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('depenses')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
