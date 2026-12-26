<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Envoi par e-mail du rapport de direction d'un mois.
 *
 * @property int $id
 * @property string $mois
 * @property bool $automatique
 * @property list<string> $destinataires
 * @property string $statut en_attente | envoye | echec
 * @property string|null $erreur
 * @property CarbonImmutable|null $envoye_le
 * @property int|null $demande_par
 * @property CarbonImmutable $created_at
 */
class RapportEnvoi extends Model
{
    public const EN_ATTENTE = 'en_attente';

    public const ENVOYE = 'envoye';

    public const ECHEC = 'echec';

    protected $table = 'rapports_envois';

    protected $fillable = ['mois', 'automatique', 'destinataires', 'statut', 'erreur', 'envoye_le', 'demande_par'];

    protected $attributes = ['automatique' => false, 'statut' => self::EN_ATTENTE];

    protected function casts(): array
    {
        return [
            'automatique' => 'boolean',
            'destinataires' => 'encrypted:array',
            'envoye_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
