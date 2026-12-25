<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Réglages des sauvegardes (une seule ligne).
 *
 * @property int $id
 * @property string $frequence desactivee | quotidienne | hebdomadaire
 * @property string $heure HH:MM (Africa/Tunis)
 * @property int $jour_semaine 1 = lundi … 7 = dimanche
 * @property int $conservation_locale
 * @property int $conservation_distante_jours
 * @property bool $inclure_cle
 * @property string|null $mot_de_passe
 */
class SauvegardeReglage extends Model
{
    public const FREQUENCES = ['desactivee', 'quotidienne', 'hebdomadaire'];

    protected $table = 'sauvegarde_reglages';

    protected $fillable = ['frequence', 'heure', 'jour_semaine', 'conservation_locale', 'conservation_distante_jours', 'inclure_cle', 'mot_de_passe'];

    protected $hidden = ['mot_de_passe'];

    protected function casts(): array
    {
        return [
            'jour_semaine' => 'integer',
            'conservation_locale' => 'integer',
            'conservation_distante_jours' => 'integer',
            'inclure_cle' => 'boolean',
            'mot_de_passe' => 'encrypted',
        ];
    }

    public static function courant(): self
    {
        return self::query()->orderBy('id')->first() ?? self::query()->create([]);
    }

    /**
     * Dernière échéance de la sauvegarde automatique passée à l'instant donné (null si
     * désactivée).
     */
    public function derniereEcheance(CarbonImmutable $maintenant): ?CarbonImmutable
    {
        if ($this->frequence === 'desactivee') {
            return null;
        }
        $local = $maintenant->setTimezone('Africa/Tunis');
        [$h, $m] = array_map('intval', explode(':', $this->heure) + [1 => '0']);
        $echeance = $local->setTime($h, $m);
        if ($this->frequence === 'hebdomadaire') {
            $echeance = $echeance->subDays(($local->dayOfWeekIso - $this->jour_semaine + 7) % 7);
        }
        if ($echeance->greaterThan($local)) {
            $echeance = $this->frequence === 'hebdomadaire' ? $echeance->subWeek() : $echeance->subDay();
        }

        return $echeance->setTimezone(config('app.timezone'));
    }

    /** Prochaine sauvegarde automatique. */
    public function prochaineEcheance(CarbonImmutable $maintenant): ?CarbonImmutable
    {
        $derniere = $this->derniereEcheance($maintenant);

        return $derniere?->add($this->frequence === 'hebdomadaire' ? '1 week' : '1 day');
    }
}
