<?php

namespace App\Models;

use App\Enums\StatutContrat;
use App\Models\Concerns\RestreintAuPortail;
use Carbon\CarbonImmutable;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $raison_sociale
 * @property string|null $contact
 * @property string|null $identifiant_fiscal Matricule fiscal ou CIN (chiffré).
 * @property string $compte_comptable
 * @property bool $passager Visiteur externe créé pour louer une salle, sans contrat.
 * @property string|null $adresse
 * @property string|null $telephone
 * @property string|null $email
 * @property string|null $notes
 * @property string|null $mobile numéro mobile (E.164) pour les SMS et WhatsApp
 * @property list<string>|null $notif_canaux canaux d'avis : email, sms, whatsapp
 * @property CarbonImmutable|null $notif_consentement_le accord du client pour les SMS / WhatsApp
 * @property bool $numerisation_auto courrier numérisé d'office
 * @property string $personne morale | physique (pièces du dossier de domiciliation)
 * @property CarbonImmutable|null $dossier_relance_le dernière relance du dossier
 */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, LogsActivity, RestreintAuPortail;

    public const MORALE = 'morale';

    public const PHYSIQUE = 'physique';

    protected $attributes = ['personne' => self::MORALE, 'numerisation_auto' => false];

    protected $fillable = [
        'raison_sociale', 'contact', 'identifiant_fiscal', 'personne', 'compte_comptable', 'dossier_relance_le', 'mobile', 'notif_canaux', 'notif_consentement_le', 'numerisation_auto',
        'adresse', 'telephone', 'email', 'notes', 'passager',
    ];

    protected function casts(): array
    {
        return [
            'identifiant_fiscal' => 'encrypted',
            'dossier_relance_le' => 'immutable_date',
            'notif_canaux' => 'array',
            'notif_consentement_le' => 'immutable_datetime',
            'numerisation_auto' => 'boolean',
            'passager' => 'boolean',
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
     * Contrat le plus récent (en cours, à venir ou dernier expiré).
     *
     * @return HasOne<Contrat, $this>
     */
    public function contratCourant(): HasOne
    {
        // Un contrat annulé avant son début n'est jamais le contrat courant.
        return $this->hasOne(Contrat::class)->ofMany(['date_debut' => 'max', 'id' => 'max'],
            fn ($q) => $q->where('statut', '!=', StatutContrat::Annule->value));
    }

    /**
     * @return HasMany<ReservationSalle, $this>
     */
    public function reservationsSalles(): HasMany
    {
        return $this->hasMany(ReservationSalle::class);
    }

    /**
     * @return HasMany<Occupation, $this>
     */
    public function occupations(): HasMany
    {
        return $this->hasMany(Occupation::class);
    }

    /**
     * @return HasMany<Courrier, $this>
     */
    public function courriers(): HasMany
    {
        return $this->hasMany(Courrier::class);
    }

    /**
     * @return HasMany<Facture, $this>
     */
    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class);
    }

    /**
     * @return HasMany<Devis, $this>
     */
    public function devis(): HasMany
    {
        return $this->hasMany(Devis::class);
    }

    /**
     * Nombre de factures et devis liés : un client qui en a ne peut pas être supprimé.
     */
    public function documentsComptablesCount(): int
    {
        return $this->factures()->count() + $this->devis()->count();
    }

    public function canBeDeleted(): bool
    {
        return $this->documentsComptablesCount() === 0;
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/\b(SARL|SA|SUARL|SNC|SAS)\b/i', '', $this->raison_sociale) ?? '')) ?: [];
        $letters = array_map(fn (string $w) => Str::upper(Str::substr($w, 0, 1)), array_slice(array_filter($words), 0, 2));

        return implode('', $letters) ?: '?';
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);
        if ($term === '') {
            return;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
        $query->where(fn (Builder $w) => $w
            ->where('raison_sociale', 'like', $like)
            ->orWhere('contact', 'like', $like)
            ->orWhere('compte_comptable', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('telephone', 'like', $like));
    }

    /**
     * @return HasMany<DossierPiece, $this>
     */
    public function piecesDossier(): HasMany
    {
        return $this->hasMany(DossierPiece::class);
    }

    /**
     * Canaux d'avis retenus (e-mail par défaut). SMS et WhatsApp exigent un mobile et l'accord
     * du client.
     *
     * @return list<string>
     */
    public function canauxAvis(): array
    {
        $canaux = $this->notif_canaux ?? ['email'];
        $actifs = [];
        foreach ($canaux as $c) {
            $ok = match ($c) {
                'email' => filled($this->email),
                'sms', 'whatsapp' => filled($this->mobile) && $this->notif_consentement_le !== null,
                default => false,
            };
            if ($ok) {
                $actifs[] = $c;
            }
        }

        return $actifs;
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Le matricule/CIN n'est pas recopié en clair dans le journal.
        return LogOptions::defaults()->useLogName('clients')->logFillable()->logExcept(['identifiant_fiscal'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * Compte du portail client (un au plus).
     *
     * @return HasOne<User, $this>
     */
    public function compte(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * Portail : le client ne voit que sa propre fiche.
     *
     * @param  Builder<static>  $query
     */
    public function restreindreAuClient(Builder $query, int $clientId): void
    {
        $query->whereKey($clientId);
    }
}
