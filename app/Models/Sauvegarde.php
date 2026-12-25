<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Archive de sauvegarde (ZIP chiffré AES-256) : base de données et fichiers déposés.
 *
 * @property int $id
 * @property string|null $fichier nom du fichier dans storage/app/private/sauvegardes
 * @property int $taille octets
 * @property string|null $sha256
 * @property string $declenchement manuelle | automatique
 * @property string $statut en_cours | reussie | echec | supprimee
 * @property string|null $message
 * @property array<string, mixed>|null $contenu
 * @property bool $chiffree
 * @property CarbonImmutable|null $debut_le
 * @property CarbonImmutable|null $fin_le
 * @property int|null $cree_par
 * @property CarbonImmutable $created_at
 */
class Sauvegarde extends Model
{
    public const DOSSIER = 'sauvegardes';

    public const EN_COURS = 'en_cours';

    public const REUSSIE = 'reussie';

    public const ECHEC = 'echec';

    /** Archive locale supprimée (conservation) : la ligne reste pour l'historique. */
    public const SUPPRIMEE = 'supprimee';

    protected $fillable = ['fichier', 'taille', 'sha256', 'declenchement', 'statut', 'message', 'contenu', 'chiffree', 'debut_le', 'fin_le', 'cree_par'];

    protected function casts(): array
    {
        return [
            'taille' => 'integer',
            'contenu' => 'array',
            'chiffree' => 'boolean',
            'debut_le' => 'immutable_datetime',
            'fin_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<SauvegardeCopie, $this>
     */
    public function copies(): HasMany
    {
        return $this->hasMany(SauvegardeCopie::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    /** Chemin absolu de l'archive sur le serveur. */
    public function chemin(): string
    {
        return storage_path('app/private/'.self::DOSSIER.'/'.$this->fichier);
    }

    public function disponible(): bool
    {
        return $this->statut === self::REUSSIE && $this->fichier !== null && is_file($this->chemin());
    }

    public function statutColor(): string
    {
        return match ($this->statut) {
            self::REUSSIE => 'success',
            self::EN_COURS => 'info',
            self::ECHEC => 'danger',
            default => 'neutral',
        };
    }

    public function tailleLisible(): string
    {
        $o = $this->taille;
        foreach (['o', 'Ko', 'Mo', 'Go'] as $i => $u) {
            if ($o < 1024 || $i === 3) {
                return number_format($o, $i === 0 ? 0 : 1, ',', ' ').' '.$u;
            }
            $o /= 1024;
        }

        return '';
    }
}
