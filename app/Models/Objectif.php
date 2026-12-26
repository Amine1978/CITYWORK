<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Objectifs d'un mois (AAAA-MM) ; une valeur vide n'est pas suivie.
 *
 * @property int $id
 * @property string $mois
 * @property Money|null $ca_ht
 * @property int|null $occupation taux d'occupation des bureaux, en %
 * @property int|null $nouveaux_clients
 */
class Objectif extends Model
{
    use LogsActivity;

    protected $fillable = ['mois', 'ca_ht', 'occupation', 'nouveaux_clients'];

    protected function casts(): array
    {
        return ['ca_ht' => MoneyCast::class, 'occupation' => 'integer', 'nouveaux_clients' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('direction')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
