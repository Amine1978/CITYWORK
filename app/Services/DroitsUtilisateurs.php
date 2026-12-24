<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Policies\UserPolicy;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Droits de chaque utilisateur du personnel : ceux de son rôle, plus des droits ajoutés
 * (permissions directes) et moins des droits retirés (users.permissions_retirees).
 */
class DroitsUtilisateurs
{
    /**
     * Grille par rubrique.
     *
     * @return array<string, list<Permission>>
     */
    public static function grille(): array
    {
        $grille = [];
        foreach (Permission::personnel() as $p) {
            $grille[$p->rubrique()][] = $p;
        }

        return $grille;
    }

    /**
     * Droits accordés par le rôle de l'utilisateur.
     *
     * @return list<string>
     */
    public function duRole(User $user): array
    {
        $role = $user->primaryRole();

        return $role ? array_map(fn (Permission $p) => $p->value, $role->permissions()) : [];
    }

    /**
     * Droits effectifs (rôle + ajoutés − retirés), dans l'ordre de la grille.
     *
     * @return list<string>
     */
    public function effectifs(User $user): array
    {
        $base = array_unique([...$this->duRole($user), ...$this->ajoutes($user)]);
        $retires = $user->permissions_retirees ?? [];

        return array_values(array_filter(
            array_map(fn (Permission $p) => $p->value, Permission::personnel()),
            fn (string $p) => in_array($p, $base, true) && ! in_array($p, $retires, true),
        ));
    }

    /**
     * @return list<string>
     */
    public function ajoutes(User $user): array
    {
        return array_values($user->getDirectPermissions()->pluck('name')->all());
    }

    /**
     * @return array{ajoutes: int, retires: int}
     */
    public function ecarts(User $user): array
    {
        return ['ajoutes' => count($this->ajoutes($user)), 'retires' => count($user->permissions_retirees ?? [])];
    }

    /**
     * Enregistre les droits cochés : l'écart avec le rôle devient des ajouts et des retraits.
     *
     * @param  list<string>  $coches
     */
    public function appliquer(User $user, array $coches, User $par): void
    {
        if ($user->primaryRole() === Role::Client || $user->primaryRole() === null) {
            throw new DomainException(__('droits.errors.not_staff'));
        }
        $valides = array_map(fn (Permission $p) => $p->value, Permission::personnel());
        $coches = array_values(array_intersect($valides, $coches));
        $role = $this->duRole($user);
        $ajoutes = array_values(array_diff($coches, $role));
        $retires = array_values(array_diff($role, $coches));

        $gestion = Permission::UtilisateursGerer->value;
        if (! in_array($gestion, $coches, true)) {
            if ($user->is($par)) {
                throw new DomainException(__('droits.errors.self_users'));
            }
            if ($user->is_active && UserPolicy::autresGestionnairesActifs($user) === 0) {
                throw new DomainException(__('droits.errors.last_manager'));
            }
        }

        $avant = ['ajoutes' => $this->ajoutes($user), 'retires' => $user->permissions_retirees ?? []];
        DB::transaction(function () use ($user, $ajoutes, $retires) {
            $user->syncPermissions($ajoutes);
            $user->forceFill(['permissions_retirees' => $retires === [] ? null : $retires])->save();
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if ($avant !== ['ajoutes' => $ajoutes, 'retires' => $retires]) {
            activity('utilisateurs')->performedOn($user)->causedBy($par)
                ->withProperties(['role' => $user->primaryRole()?->value, 'ajoutes' => $ajoutes, 'retires' => $retires])
                ->log(__('droits.log.updated'));
        }
    }

    /**
     * Revient aux seuls droits du rôle.
     */
    public function retablir(User $user, ?User $par = null): void
    {
        $avait = $this->ecarts($user) !== ['ajoutes' => 0, 'retires' => 0];
        $user->syncPermissions([]);
        $user->forceFill(['permissions_retirees' => null])->save();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        if ($avait && $par) {
            activity('utilisateurs')->performedOn($user)->causedBy($par)->log(__('droits.log.reset'));
        }
    }
}
