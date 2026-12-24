<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Once;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Paramètres uniques du centre (singleton).
 *
 * @property list<array{cle: string, valeur: string}>|null $infos
 * @property string|null $logo chemin sur le disque local (fond clair)
 * @property string|null $logo_sombre chemin sur le disque local (fond sombre), facultatif
 * @property array<string, string>|null $charte primaire, secondaire, accent (hex)
 * @property array<string, mixed>|null $comptabilite comptes, journaux, comptes_attente
 * @property string|null $signature_representant chemin de l'image (disque privé)
 * @property bool|null $avis_automatique envoi automatique des avis d'échéance (null : réglage par défaut)
 * @property array<string, mixed>|null $parametres réglages qui remplacent config/citywork.php (voir Parametres)
 * @property array{ttc?: list<int>, tva?: list<int>}|null $retenues taux de retenue à la source proposés, en centièmes de %
 * @property array<string, int>|null $annulation règles d'annulation des réservations (null : réglage par défaut)
 * @property int|null $avis_jours_avant jours avant le mois où partent les avis (null : réglage par défaut)
 * @property bool|null $facturation_memoire mémoire de règlement avant la facture (null : réglage par défaut)
 */
class Centre extends Model
{
    use LogsActivity;

    protected $table = 'centre';

    protected $fillable = [
        'nom', 'representant_legal', 'matricule_fiscal', 'adresse', 'telephone', 'email',
        'horaires', 'modele_facture', 'facturation_memoire', 'cheque_retard_jours', 'avis_automatique', 'avis_jours_avant', 'annulation', 'retenues', 'infos', 'logo', 'logo_sombre', 'charte', 'comptabilite', 'signature_representant', 'parametres',
    ];

    protected $attributes = [
        'modele_facture' => 'classique',
        'cheque_retard_jours' => 10,
    ];

    protected function casts(): array
    {
        return [
            'infos' => 'array',
            'charte' => 'array',
            'comptabilite' => 'array',
            'cheque_retard_jours' => 'integer',
            'avis_automatique' => 'boolean',
            'avis_jours_avant' => 'integer',
            'annulation' => 'array',
            'retenues' => 'array',
            'parametres' => 'array',
            'facturation_memoire' => 'boolean',
        ];
    }

    /**
     * Les pièces de vente commencent-elles par un mémoire de règlement ?
     */
    /**
     * Taux de retenue à la source proposés à la saisie, en centièmes de %, par base.
     *
     * @return array{ttc: list<int>, tva: list<int>}
     */
    public function tauxRetenues(): array
    {
        $res = ['ttc' => [], 'tva' => []];
        foreach (['ttc', 'tva'] as $base) {
            $liste = $this->retenues[$base] ?? array_map(fn ($t) => (int) round((float) $t * 100), (array) config('citywork.retenues.'.$base, []));
            $liste = array_values(array_unique(array_filter(array_map('intval', $liste), fn (int $t) => $t > 0 && $t <= 10000)));
            sort($liste);
            $res[$base] = $liste;
        }

        return $res;
    }

    /**
     * Règles d'annulation des réservations : préavis (heures pour une salle, jours pour un
     * bureau) et taux des frais en % au-delà.
     *
     * @return array{salle_heures: int, salle_taux: int, bureau_jours: int, bureau_taux: int}
     */
    public function reglesAnnulation(): array
    {
        $defaut = (array) config('citywork.annulation');
        $regles = [];
        foreach (['salle_heures', 'salle_taux', 'bureau_jours', 'bureau_taux'] as $cle) {
            $regles[$cle] = max(0, (int) ($this->annulation[$cle] ?? $defaut[$cle] ?? 0));
        }
        $regles['salle_taux'] = min(100, $regles['salle_taux']);
        $regles['bureau_taux'] = min(100, $regles['bureau_taux']);

        return $regles;
    }

    /** Envoi automatique des avis d'échéance (null : réglage par défaut). */
    public function avisAutomatique(): bool
    {
        return $this->avis_automatique ?? (bool) config('citywork.avis.automatique');
    }

    /** Nombre de jours avant le mois d'abonnement où partent les avis d'échéance. */
    public function avisJoursAvant(): int
    {
        return max(1, $this->avis_jours_avant ?? (int) config('citywork.avis.jours_avant'));
    }

    public function facturationParMemoire(): bool
    {
        return $this->facturation_memoire ?? (bool) config('citywork.facturation.memoire');
    }

    protected static function booted(): void
    {
        // La fiche est mémorisée le temps d'une requête : on l'oublie dès qu'elle change.
        static::saved(fn () => Once::flush());
        static::deleted(fn () => Once::flush());
    }

    /**
     * Le centre courant, créé avec des valeurs par défaut s'il n'existe pas encore.
     */
    public static function current(): self
    {
        return once(fn () => self::query()->with('filiales')->first()
            ?? self::query()->create(['nom' => 'CITYWORK'])->load('filiales'));
    }

    /**
     * @return HasMany<Filiale, $this>
     */
    public function filiales(): HasMany
    {
        return $this->hasMany(Filiale::class)->orderBy('position');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('parametres')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
