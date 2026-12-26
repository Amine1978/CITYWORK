<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\StatutDepense;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Dépense du centre : facture fournisseur ou petit achat, payée en une ou plusieurs fois.
 *
 * @property int $id
 * @property int|null $fournisseur_id
 * @property int $categorie_id
 * @property int|null $recurrente_id
 * @property string|null $periode
 * @property string $libelle
 * @property string|null $numero_piece N° de la facture du fournisseur.
 * @property CarbonImmutable $date
 * @property CarbonImmutable $echeance
 * @property Money $total_ht
 * @property Money $tva
 * @property Money $timbre
 * @property Money $net
 * @property bool $tva_deductible
 * @property Money $cout HT, timbre et TVA non déductible.
 * @property Money $montant_regle
 * @property StatutDepense $statut
 * @property string|null $note
 * @property int|null $cree_par
 */
class Depense extends Model
{
    use LogsActivity;

    protected $fillable = ['fournisseur_id', 'categorie_id', 'recurrente_id', 'periode', 'libelle', 'numero_piece', 'date', 'echeance',
        'total_ht', 'tva', 'timbre', 'net', 'tva_deductible', 'cout', 'montant_regle', 'statut', 'note', 'cree_par'];

    protected $attributes = ['tva' => 0, 'timbre' => 0, 'montant_regle' => 0, 'tva_deductible' => true, 'statut' => 'a_payer'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date', 'echeance' => 'immutable_date', 'statut' => StatutDepense::class, 'tva_deductible' => 'boolean',
            'total_ht' => MoneyCast::class, 'tva' => MoneyCast::class, 'timbre' => MoneyCast::class, 'net' => MoneyCast::class,
            'cout' => MoneyCast::class, 'montant_regle' => MoneyCast::class,
        ];
    }

    /** Référence interne : DP-000012. */
    public function piece(): string
    {
        return 'DP-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function tiers(): string
    {
        return $this->fournisseur->nom ?? $this->libelle;
    }

    public function reste(): Money
    {
        return $this->net->minus($this->montant_regle);
    }

    public function estBrouillon(): bool
    {
        return $this->statut === StatutDepense::Brouillon;
    }

    public function estOuverte(): bool
    {
        return in_array($this->statut->value, StatutDepense::ouverts(), true);
    }

    public function joursRetard(): int
    {
        $aujourdhui = CarbonImmutable::today();

        return $this->estOuverte() && $this->echeance->lessThan($aujourdhui) ? (int) $this->echeance->diffInDays($aujourdhui) : 0;
    }

    /** Montant réglé et statut d'après les paiements. */
    public function recalculer(): void
    {
        $regle = (int) $this->paiements()->sum('montant');
        $this->update(['montant_regle' => Money::ofMillimes($regle), 'statut' => match (true) {
            $regle >= $this->net->millimes => StatutDepense::Payee,
            $regle > 0 => StatutDepense::Partiel,
            default => StatutDepense::APayer,
        }]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeConfirmees(Builder $query): void
    {
        $query->where('depenses.statut', '!=', StatutDepense::Brouillon->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOuvertes(Builder $query): void
    {
        $query->whereIn('depenses.statut', StatutDepense::ouverts());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $terme): void
    {
        $terme = trim($terme);
        if ($terme === '') {
            return;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $terme).'%';
        $id = preg_match('/^DP-?0*(\d+)$/i', $terme, $m) === 1 ? (int) $m[1] : null;
        $query->where(fn (Builder $q) => $q->where('libelle', 'like', $like)->orWhere('numero_piece', 'like', $like)
            ->orWhereHas('fournisseur', fn (Builder $f) => $f->where('nom', 'like', $like))
            ->when($id !== null, fn (Builder $w) => $w->orWhere('depenses.id', $id)));
    }

    /**
     * @return BelongsTo<Fournisseur, $this>
     */
    public function fournisseur(): BelongsTo
    {
        return $this->belongsTo(Fournisseur::class);
    }

    /**
     * @return BelongsTo<DepenseCategorie, $this>
     */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(DepenseCategorie::class, 'categorie_id');
    }

    /**
     * @return HasMany<DepensePaiement, $this>
     */
    public function paiements(): HasMany
    {
        return $this->hasMany(DepensePaiement::class)->orderBy('date')->orderBy('id');
    }

    /**
     * @return HasMany<DepenseFichier, $this>
     */
    public function fichiers(): HasMany
    {
        return $this->hasMany(DepenseFichier::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('depenses')
            ->logOnly(['fournisseur_id', 'categorie_id', 'libelle', 'numero_piece', 'date', 'echeance', 'total_ht', 'tva', 'timbre', 'net', 'statut'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
