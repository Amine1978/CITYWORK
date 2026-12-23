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
 * @property bool|null $facturation_memoire mémoire de règlement avant la facture (null : réglage par défaut)
 */
class Centre extends Model
{
    use LogsActivity;

    protected $table = 'centre';

    protected $fillable = [
        'nom', 'representant_legal', 'matricule_fiscal', 'adresse', 'telephone', 'email',
        'horaires', 'modele_facture', 'facturation_memoire', 'cheque_retard_jours', 'infos', 'logo', 'logo_sombre', 'charte', 'comptabilite', 'signature_representant',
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
            'facturation_memoire' => 'boolean',
        ];
    }

    /**
     * Les pièces de vente commencent-elles par un mémoire de règlement ?
     */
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
