<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ModeReglement;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Money;
use App\Support\RetenueSource;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property int $facture_id
 * @property CarbonImmutable $date
 * @property ModeReglement $mode
 * @property string|null $reference
 * @property Money $montant
 * @property string|null $numero N° du chèque, de la traite ou du certificat de retenue à la source.
 * @property string|null $banque
 * @property CarbonImmutable|null $echeance Échéance de la traite.
 * @property CarbonImmutable|null $rapproche_le
 * @property string $source manuel ou releve.
 * @property int|null $rs_taux Retenue à la source : taux en centièmes de %.
 * @property string|null $rs_base Retenue à la source : base « ttc » (hors timbre) ou « tva ».
 * @property CarbonImmutable|null $certificat_recu_le Retenue à la source : réception du certificat.
 * @property int|null $saisi_par
 */
class Reglement extends Model
{
    use LogsActivity, RestreintAuPortail;

    protected $fillable = [
        'facture_id', 'date', 'mode', 'reference', 'montant', 'numero', 'banque',
        'echeance', 'rapproche_le', 'source', 'saisi_par', 'rs_taux', 'rs_base', 'certificat_recu_le',
    ];

    protected $attributes = [
        'source' => 'manuel',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'echeance' => 'immutable_date',
            'rapproche_le' => 'immutable_date',
            'certificat_recu_le' => 'immutable_date',
            'rs_taux' => 'integer',
            'mode' => ModeReglement::class,
            'montant' => MoneyCast::class,
        ];
    }

    /**
     * Chèques et traites pas encore encaissés (non rapprochés).
     *
     * @param  Builder<Reglement>  $query
     */
    public function scopeAEncaisser(Builder $query): void
    {
        $query->whereIn('mode', [ModeReglement::Cheque->value, ModeReglement::Traite->value])->whereNull('rapproche_le');
    }

    /**
     * Retenues à la source dont le certificat n'est pas encore reçu.
     *
     * @param  Builder<Reglement>  $query
     */
    public function scopeCertificatsARecevoir(Builder $query): void
    {
        $query->where('mode', ModeReglement::RetenueSource->value)->whereNull('certificat_recu_le');
    }

    public function estRetenue(): bool
    {
        return $this->mode === ModeReglement::RetenueSource;
    }

    /** « 1,5 % du TTC », « 25 % de la TVA », ou null. */
    public function tauxRetenueLabel(): ?string
    {
        return $this->rs_taux === null ? null : RetenueSource::libelle($this->rs_taux, (string) $this->rs_base);
    }

    public function estEffet(): bool
    {
        return in_array($this->mode, [ModeReglement::Cheque, ModeReglement::Traite], true);
    }

    /**
     * Date à partir de laquelle l'encaissement est en retard : réception + N jours pour un
     * chèque (réglage du centre), échéance pour une traite.
     */
    public function limiteEncaissement(int $delaiCheque): CarbonImmutable
    {
        return $this->mode === ModeReglement::Traite
            ? ($this->echeance ?? $this->date)
            : $this->date->addDays($delaiCheque);
    }

    /**
     * Jours de retard d'encaissement (0 si à l'heure ou déjà encaissé).
     */
    public function joursRetardEncaissement(int $delaiCheque, ?CarbonInterface $today = null): int
    {
        if ($this->rapproche_le !== null || ! $this->estEffet()) {
            return 0;
        }
        $today = CarbonImmutable::instance($today ?? CarbonImmutable::today())->startOfDay();
        $limite = $this->limiteEncaissement($delaiCheque);

        return $limite->lessThan($today) ? (int) $limite->diffInDays($today) : 0;
    }

    /**
     * @return BelongsTo<Facture, $this>
     */
    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function saisiPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }

    /**
     * Référence lisible : n° de chèque ou de traite, banque, référence libre.
     */
    public function referenceComplete(): string
    {
        return collect([
            $this->numero ? __('factures.payment.numero_short', ['numero' => $this->numero]) : null,
            $this->banque,
            $this->reference,
        ])->filter()->implode(' · ');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('reglements')
            ->logOnly(['facture_id', 'date', 'mode', 'montant', 'numero', 'banque', 'rapproche_le', 'rs_taux', 'rs_base', 'certificat_recu_le'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * Portail : rattaché au client par sa facture.
     *
     * @param  Builder<static>  $query
     */
    public function restreindreAuClient(Builder $query, int $clientId): void
    {
        $query->whereHas('facture', fn ($f) => $f->where('client_id', $clientId));
    }
}
