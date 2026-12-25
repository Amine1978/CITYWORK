<?php

namespace App\Models;

use App\Enums\Role;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Contracts\Permission;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property bool $deux_facteurs_obligatoire double authentification exigée par l'administrateur
 * @property CarbonImmutable|null $deux_facteurs_exige_le début du délai d'activation de la double authentification
 * @property list<string>|null $permissions_retirees droits du rôle retirés à cet utilisateur
 */
#[Fillable(['name', 'email', 'password', 'is_active', 'client_id', 'permissions_retirees'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, LogsActivity, Notifiable, TwoFactorAuthenticatable;

    use HasRoles {
        hasPermissionTo as protected hasPermissionToSpatie;
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'deux_facteurs_obligatoire' => 'boolean',
            'deux_facteurs_exige_le' => 'immutable_datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'permissions_retirees' => 'array',
        ];
    }

    /**
     * Droit retiré à cet utilisateur (ajustement par rapport à son rôle) : refusé partout
     * (policies, middleware « permission: », @can), même si le rôle l'accorde.
     *
     * @param  string|int|\BackedEnum|Permission  $permission
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        $nom = match (true) {
            $permission instanceof \BackedEnum => (string) $permission->value,
            $permission instanceof Permission => $permission->name,
            default => is_string($permission) ? $permission : null,
        };
        if ($nom !== null && in_array($nom, $this->permissions_retirees ?? [], true)) {
            return false;
        }

        return $this->hasPermissionToSpatie($permission, $guardName);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('utilisateurs')
            ->logOnly(['name', 'email', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function primaryRole(): ?Role
    {
        $name = $this->getRoleNames()->first();

        return $name ? Role::tryFrom($name) : null;
    }

    /**
     * Double authentification obligatoire : case cochée par l'administrateur, pour un
     * rôle à qui elle est proposée (administrateur, comptable).
     */
    public function deuxFacteursObligatoire(): bool
    {
        return $this->deux_facteurs_obligatoire && (bool) $this->primaryRole()?->offersTwoFactor();
    }

    /** Double authentification exigée mais pas encore activée (confirmée). */
    public function doitActiverDeuxFacteurs(): bool
    {
        return $this->deuxFacteursObligatoire() && $this->two_factor_confirmed_at === null;
    }

    /** Date limite d'activation, à partir du moment où elle a été exigée. */
    public function deuxFacteursEcheance(): ?CarbonImmutable
    {
        return $this->deux_facteurs_exige_le?->addDays(max(0, (int) config('citywork.securite.deux_facteurs_delai_jours', 7)));
    }

    /** Délai dépassé : seule la page d'activation reste accessible. */
    public function deuxFacteursBloque(): bool
    {
        $echeance = $this->deuxFacteursEcheance();

        return $this->doitActiverDeuxFacteurs() && $echeance !== null && ! $echeance->isFuture();
    }

    public function roleLabel(): string
    {
        return $this->primaryRole()?->label() ?? '—';
    }

    public function hasRoleEnum(Role $role): bool
    {
        return $this->hasRole($role->value);
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(array_map(fn (Role $r) => $r->value, Role::staff()));
    }

    /**
     * Client dont ce compte du portail consulte les données.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    private ?bool $compteClient = null;

    /** Compte du portail (rôle client), mémorisé pour la durée de la requête. */
    public function estCompteClient(): bool
    {
        return $this->compteClient ??= $this->isClient();
    }

    public function isClient(): bool
    {
        return $this->hasRole(Role::Client->value);
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $part) => Str::upper(Str::substr($part, 0, 1)))
            ->implode('');
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Page d'accueil selon le rôle : back-office pour le personnel, portail pour les clients.
     */
    public function homeRoute(): string
    {
        return $this->isClient() ? 'portal.home' : 'dashboard';
    }
}
