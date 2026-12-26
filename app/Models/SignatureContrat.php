<?php

namespace App\Models;

use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande de signature électronique d'un contrat : lien envoyé au client, code de
 * confirmation, signature tracée ou saisie, PDF scellé et journal de preuve.
 *
 * @property int $id
 * @property int $contrat_id
 * @property int|null $avenant_id signature d’un avenant (sinon, du contrat)
 * @property string $statut envoyee, signee, annulee
 * @property string $token_hash
 * @property CarbonImmutable $expire_le
 * @property string $email
 * @property CarbonImmutable|null $envoyee_le
 * @property int $relances
 * @property array<string, mixed> $acte
 * @property string $document_html
 * @property string $document_hash
 * @property string|null $code_hash
 * @property CarbonImmutable|null $code_expire_le
 * @property CarbonImmutable|null $code_envoye_le
 * @property int $code_tentatives
 * @property CarbonImmutable|null $signee_le
 * @property string|null $signataire_nom
 * @property string|null $signataire_qualite
 * @property string|null $signature_mode
 * @property string|null $signature_chemin
 * @property string|null $ip
 * @property string|null $user_agent
 * @property string|null $pdf_chemin
 * @property string|null $pdf_hash
 * @property list<array{le: string, evenement: string, detail?: string|null, ip?: string|null}>|null $journal
 * @property int|null $cree_par
 * @property-read Contrat $contrat
 */
class SignatureContrat extends Model
{
    use RestreintAuPortail;

    public const ENVOYEE = 'envoyee';

    public const SIGNEE = 'signee';

    public const ANNULEE = 'annulee';

    protected $table = 'signatures_contrats';

    protected $fillable = [
        'contrat_id', 'avenant_id', 'statut', 'token_hash', 'expire_le', 'email', 'envoyee_le', 'relances', 'acte', 'document_html',
        'document_hash', 'code_hash', 'code_expire_le', 'code_envoye_le', 'code_tentatives', 'signee_le',
        'signataire_nom', 'signataire_qualite', 'signature_mode', 'signature_chemin', 'ip', 'user_agent',
        'pdf_chemin', 'pdf_hash', 'journal', 'cree_par',
    ];

    protected $hidden = ['token_hash', 'code_hash', 'document_html'];

    protected function casts(): array
    {
        return [
            'expire_le' => 'immutable_datetime',
            'envoyee_le' => 'immutable_datetime',
            'acte' => 'array',
            'code_expire_le' => 'immutable_datetime',
            'code_envoye_le' => 'immutable_datetime',
            'code_tentatives' => 'integer',
            'relances' => 'integer',
            'signee_le' => 'immutable_datetime',
            'journal' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Contrat, $this>
     */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }

    /**
     * @return BelongsTo<Avenant, $this>
     */
    public function avenant(): BelongsTo
    {
        return $this->belongsTo(Avenant::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function restreindreAuClient(Builder $query, int $clientId): void
    {
        $query->whereHas('contrat', fn (Builder $c) => $c->withoutGlobalScopes()->where('client_id', $clientId));
    }

    public function estSignee(): bool
    {
        return $this->statut === self::SIGNEE;
    }

    public function estExpiree(): bool
    {
        return $this->statut === self::ENVOYEE && $this->expire_le->isPast();
    }

    /**
     * En attente de signature et encore valable.
     */
    public function estOuverte(): bool
    {
        return $this->statut === self::ENVOYEE && ! $this->expire_le->isPast();
    }

    /**
     * État affiché : a_signer, expiree, signee, annulee.
     */
    public function etat(): string
    {
        return match (true) {
            $this->estSignee() => 'signee',
            $this->statut === self::ANNULEE => 'annulee',
            $this->estExpiree() => 'expiree',
            default => 'a_signer',
        };
    }

    public static function parJeton(string $jeton): ?self
    {
        return static::query()->withoutGlobalScopes()->where('token_hash', hash('sha256', $jeton))->first();
    }
}
