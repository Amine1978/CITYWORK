<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\EnvoiAvis;
use App\Enums\StatutAvis;
use App\Models\Concerns\RestreintAuPortail;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Avis d'échéance AE-AAAA-NNNN : montant d'un mois d'abonnement appelé avant la période.
 * Non comptable : la facture (ou le mémoire) du mois est émise ensuite et reçoit les règlements.
 *
 * @property int $id
 * @property string $numero
 * @property int $client_id
 * @property int|null $contrat_id
 * @property string $mois
 * @property string|null $cle_active
 * @property CarbonImmutable $date
 * @property CarbonImmutable $echeance
 * @property CarbonImmutable $periode_du
 * @property CarbonImmutable $periode_au
 * @property string $designation
 * @property list<array{designation: string, montant: int}>|null $lignes détail en millimes (mois partagé entre deux contrats)
 * @property int $taux_tva
 * @property Money $total_ht
 * @property Money $tva
 * @property Money $timbre
 * @property Money $net
 * @property array<string, string|null> $client_snapshot
 * @property array<string, string|null> $centre_snapshot
 * @property StatutAvis $statut
 * @property string|null $motif_annulation
 * @property EnvoiAvis|null $envoi
 * @property string|null $destinataire
 * @property CarbonImmutable|null $envoye_le
 * @property string|null $envoi_erreur
 * @property int|null $cree_par
 * @property-read Client $client
 * @property-read Contrat|null $contrat
 */
class AvisEcheance extends Model
{
    use LogsActivity, RestreintAuPortail;

    protected $table = 'avis_echeance';

    protected $fillable = [
        'numero', 'client_id', 'contrat_id', 'mois', 'cle_active', 'date', 'echeance', 'periode_du', 'periode_au',
        'designation', 'lignes', 'taux_tva', 'total_ht', 'tva', 'timbre', 'net', 'client_snapshot', 'centre_snapshot',
        'statut', 'motif_annulation', 'envoi', 'destinataire', 'envoye_le', 'envoi_erreur', 'cree_par',
    ];

    protected $attributes = ['statut' => 'emis'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'echeance' => 'immutable_date',
            'periode_du' => 'immutable_date',
            'periode_au' => 'immutable_date',
            'lignes' => 'array',
            'taux_tva' => 'integer',
            'total_ht' => MoneyCast::class,
            'tva' => MoneyCast::class,
            'timbre' => MoneyCast::class,
            'net' => MoneyCast::class,
            'client_snapshot' => 'encrypted:array',
            'centre_snapshot' => 'array',
            'statut' => StatutAvis::class,
            'envoi' => EnvoiAvis::class,
            'envoye_le' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Contrat, $this>
     */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeEnCours(Builder $query): void
    {
        $query->where('statut', StatutAvis::Emis);
    }

    public function estAnnule(): bool
    {
        return $this->statut === StatutAvis::Annule;
    }

    public function moisLabel(): string
    {
        return Fmt::mois($this->mois);
    }

    public static function cle(int $clientId, string $mois): string
    {
        return $clientId.':'.$mois;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('avis')
            ->logOnly(['numero', 'client_id', 'mois', 'net', 'statut', 'motif_annulation', 'envoi'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
