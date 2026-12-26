<?php

namespace App\Models;

use App\Casts\DateChiffree;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $nom
 * @property string|null $matricule_fiscal Chiffré.
 * @property string $compte_comptable Série 401.
 * @property string|null $contact
 * @property string|null $telephone
 * @property string|null $email
 * @property string|null $adresse
 * @property int|null $categorie_id Catégorie habituelle.
 * @property bool $actif
 * @property string|null $personne PM (morale) ou PP (physique), pour TEJ.
 * @property CarbonImmutable|null $date_naissance Chiffrée ; exigée par TEJ avec une CIN.
 * @property int|null $rs_taux Retenue à la source habituelle, en centièmes de %.
 * @property string|null $rs_base
 * @property string|null $rs_code Nature de l'opération TEJ.
 */
class Fournisseur extends Model
{
    use LogsActivity;

    protected $fillable = ['nom', 'matricule_fiscal', 'compte_comptable', 'contact', 'telephone', 'email', 'adresse', 'categorie_id', 'actif',
        'personne', 'date_naissance', 'rs_taux', 'rs_base', 'rs_code'];

    protected $attributes = ['actif' => true];

    protected function casts(): array
    {
        return ['matricule_fiscal' => 'encrypted', 'actif' => 'boolean', 'rs_taux' => 'integer', 'date_naissance' => DateChiffree::class];
    }

    /** Prochain numéro libre de la série 401NNN. */
    public static function compteSuivant(): string
    {
        $prefixe = (string) config('citywork.compte_fournisseur_prefixe');
        $max = self::query()->where('compte_comptable', 'like', $prefixe.'%')->pluck('compte_comptable')
            ->map(fn (string $c) => substr($c, strlen($prefixe)))->filter(fn (string $s) => ctype_digit($s))
            ->map(fn (string $s) => (int) $s)->max();

        return $prefixe.str_pad((string) (((int) $max) + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActifs(Builder $query): void
    {
        $query->where('actif', true)->orderBy('nom');
    }

    /**
     * @return BelongsTo<DepenseCategorie, $this>
     */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(DepenseCategorie::class, 'categorie_id');
    }

    /**
     * @return HasMany<Depense, $this>
     */
    public function depenses(): HasMany
    {
        return $this->hasMany(Depense::class);
    }

    /**
     * @return HasMany<DepenseRecurrente, $this>
     */
    public function recurrentes(): HasMany
    {
        return $this->hasMany(DepenseRecurrente::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Le matricule n'est pas recopié en clair dans le journal.
        return LogOptions::defaults()->useLogName('depenses')->logOnly(['nom', 'compte_comptable', 'contact', 'telephone', 'email', 'adresse', 'actif'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
