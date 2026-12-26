<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Fichier TEJ d'un mois : préparé, puis marqué déposé sur la plateforme.
 *
 * @property int $id
 * @property string $mois AAAA-MM du paiement
 * @property int $acte 0 initiale, 1 rectificative
 * @property string $fichier
 * @property string $xml
 * @property int $nombre Certificats en vigueur après ce dépôt
 * @property Money $montant
 * @property array{ajouter: list<string>, modifier: list<string>, annuler: list<string>} $mouvements
 * @property array<string, string> $etat
 * @property CarbonImmutable|null $depose_le
 * @property int|null $cree_par
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class DeclarationTej extends Model
{
    use LogsActivity;

    protected $table = 'declarations_tej';

    protected $fillable = ['mois', 'acte', 'fichier', 'xml', 'nombre', 'montant', 'mouvements', 'etat', 'depose_le', 'cree_par'];

    protected $hidden = ['xml'];

    protected function casts(): array
    {
        return ['acte' => 'integer', 'nombre' => 'integer', 'xml' => 'encrypted', 'montant' => MoneyCast::class, 'mouvements' => 'array', 'etat' => 'array',
            'depose_le' => 'immutable_date', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('depenses')->logOnly(['mois', 'acte', 'fichier', 'nombre', 'montant', 'depose_le'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
