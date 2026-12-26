<?php

namespace App\Models;

use App\Enums\StatutLigneReleve;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $fichier Nom du fichier importé, ou « Lignes collées ».
 * @property string $format xlsx, xls, csv ou collage.
 * @property int $lignes_lues
 * @property int $ignorees_debit
 * @property int $ignorees_compte
 * @property CarbonImmutable|null $du
 * @property CarbonImmutable|null $au
 * @property int|null $importe_par
 * @property CarbonImmutable $created_at
 */
class ReleveImporte extends Model
{
    use LogsActivity;

    protected $table = 'releves_importes';

    protected $fillable = ['fichier', 'format', 'lignes_lues', 'ignorees_debit', 'ignorees_compte', 'du', 'au', 'importe_par'];

    protected function casts(): array
    {
        return [
            'du' => 'immutable_date',
            'au' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * Crédits du relevé, à rapprocher des factures.
     *
     * @return HasMany<ReleveLigne, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(ReleveLigne::class, 'releve_id')->where('sens', ReleveLigne::CREDIT)->orderBy('position');
    }

    /**
     * Débits du relevé, à rapprocher des dépenses.
     *
     * @return HasMany<ReleveLigne, $this>
     */
    public function debits(): HasMany
    {
        return $this->hasMany(ReleveLigne::class, 'releve_id')->where('sens', ReleveLigne::DEBIT)->orderBy('position');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function importePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'importe_par');
    }

    /**
     * Nombre de lignes par statut (toutes les valeurs, à zéro par défaut).
     *
     * @return array<string, int>
     */
    public function compteurs(): array
    {
        return $this->compter($this->lignes());
    }

    /**
     * @return array<string, int>
     */
    public function compteursDebits(): array
    {
        return $this->compter($this->debits());
    }

    /**
     * @param  HasMany<ReleveLigne, $this>  $lignes
     * @return array<string, int>
     */
    private function compter(HasMany $lignes): array
    {
        $parStatut = $lignes->reorder()->selectRaw('statut, count(*) as n')->groupBy('statut')->pluck('n', 'statut');

        return collect(StatutLigneReleve::cases())
            ->mapWithKeys(fn (StatutLigneReleve $s) => [$s->value => (int) ($parStatut[$s->value] ?? 0)])
            ->all();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('rapprochement')->logOnly(['fichier', 'format', 'lignes_lues'])->dontSubmitEmptyLogs();
    }
}
