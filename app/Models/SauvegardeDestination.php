<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Destination des copies : dossier du serveur ou réseau, SFTP, FTP/FTPS, stockage S3
 * compatible, Google Drive, Dropbox, OneDrive, ou PC (récupération par jeton).
 *
 * @property int $id
 * @property string $type
 * @property string $nom
 * @property bool $actif
 * @property array<string, mixed> $config identifiants chiffrés (APP_KEY)
 * @property string|null $jeton_hash
 * @property CarbonImmutable|null $derniere_copie_le
 * @property string|null $dernier_statut ok | echec
 * @property string|null $dernier_message
 */
class SauvegardeDestination extends Model
{
    use LogsActivity;

    public const TYPES = ['dossier', 'sftp', 'ftp', 's3', 'gdrive', 'dropbox', 'onedrive', 'pc'];

    /** Destinations reliées par autorisation OAuth (bouton « Connecter »). */
    public const OAUTH = ['gdrive', 'dropbox', 'onedrive'];

    protected $table = 'sauvegarde_destinations';

    protected $fillable = ['type', 'nom', 'actif', 'config', 'jeton_hash', 'derniere_copie_le', 'dernier_statut', 'dernier_message'];

    protected $hidden = ['config', 'jeton_hash'];

    protected $attributes = ['actif' => true];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'config' => 'encrypted:array',
            'derniere_copie_le' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<SauvegardeCopie, $this>
     */
    public function copies(): HasMany
    {
        return $this->hasMany(SauvegardeCopie::class, 'destination_id');
    }

    public function estPc(): bool
    {
        return $this->type === 'pc';
    }

    public function estOauth(): bool
    {
        return in_array($this->type, self::OAUTH, true);
    }

    /** Une destination OAuth n'envoie qu'une fois connectée (jeton de rafraîchissement). */
    public function estConnectee(): bool
    {
        return ! $this->estOauth() || filled($this->config['refresh_token'] ?? null);
    }

    public function typeLabel(): string
    {
        return __('sauvegardes.types.'.$this->type);
    }

    /** Valeur de configuration en texte. */
    public function cfg(string $cle, string $defaut = ''): string
    {
        $v = $this->config[$cle] ?? null;

        return is_scalar($v) ? (string) $v : $defaut;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('sauvegardes')->logOnly(['type', 'nom', 'actif'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
