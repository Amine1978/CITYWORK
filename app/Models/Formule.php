<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\Activite;
use App\Enums\Periode;
use App\Support\Money;
use App\Support\Percent;
use Database\Factories\FormuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Formule d'abonnement. Le prix est saisi pour une période au choix ; la facturation
 * se fait toujours sur l'équivalent mensuel.
 *
 * @property int $id
 * @property string $nom
 * @property Money $prix
 * @property bool $numerisation_incluse Numérisation du courrier incluse (sinon facturée comme un service).
 * @property int $demi_journees_incluses Demi-journées de salle de réunion incluses par mois.
 * @property Periode $periode
 * @property int $majoration Majoration annuelle en centièmes de pour cent.
 * @property bool $reserve_bureau
 * @property int $caution_mois dépôt de garantie demandé, en mois de prix
 * @property string|null $description
 */
class Formule extends Model
{
    /** @use HasFactory<FormuleFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = ['nom', 'prix', 'periode', 'majoration', 'reserve_bureau', 'caution_mois', 'demi_journees_incluses', 'numerisation_incluse', 'description'];

    protected $attributes = [
        'periode' => 'mois',
        'majoration' => 0,
        'reserve_bureau' => false,
        'demi_journees_incluses' => 0,
    ];

    protected function casts(): array
    {
        return [
            'prix' => MoneyCast::class,
            'periode' => Periode::class,
            'majoration' => 'integer',
            'reserve_bureau' => 'boolean',
            'caution_mois' => 'integer',
            'numerisation_incluse' => 'boolean',
            'demi_journees_incluses' => 'integer',
        ];
    }

    /**
     * @return HasMany<Contrat, $this>
     */
    public function contrats(): HasMany
    {
        return $this->hasMany(Contrat::class);
    }

    /**
     * Équivalent mensuel = prix × périodes par an ÷ 12, arrondi au millime.
     */
    public function equivalentMensuel(): Money
    {
        return $this->prix->multiplyFraction($this->periode->parAn(), 12);
    }

    /**
     * Prix affiché pour une autre unité, à partir de l'équivalent mensuel.
     */
    public function prixPar(Periode $unite): Money
    {
        return $unite === $this->periode
            ? $this->prix
            : $this->equivalentMensuel()->multiplyFraction(12, $unite->parAn());
    }

    /**
     * Une formule de domiciliation se reconnaît à son nom (« Domiciliation », « Domiciliation Premium »…) :
     * elle détermine l'intitulé du contrat (domiciliation ou location d'espace de travail).
     */
    public function estDomiciliation(): bool
    {
        return ! $this->reserve_bureau && str_contains(mb_strtolower($this->nom), 'domicil');
    }

    /**
     * Activité du centre (analyse du chiffre d'affaires) : bureau réservé, domiciliation,
     * salle de réunion (d'après le nom), sinon coworking flex.
     */
    public function activite(): Activite
    {
        return match (true) {
            $this->reserve_bureau => Activite::Bureaux,
            $this->estDomiciliation() => Activite::Domiciliation,
            str_contains(mb_strtolower($this->nom), 'salle') => Activite::Salles,
            default => Activite::Flex,
        };
    }

    public function majorationLabel(): string
    {
        return Percent::format($this->majoration);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('referentiels')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
