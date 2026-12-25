<?php

namespace App\Livewire\Users;

use App\Actions\Users\InviteUser;
use App\Enums\Permission;
use App\Enums\Role;
use App\Livewire\Concerns\WithSorting;
use App\Livewire\Forms\UserForm;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\DroitsUtilisateurs;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Utilisateurs')]
class UserIndex extends Component
{
    use WithPagination, WithSorting;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    #[Url(except: '')]
    public string $status = '';

    public UserForm $form;

    public bool $showDrawer = false;

    public ?int $confirmingToggle = null;

    public bool $showToggleModal = false;

    /** Réinitialisation de la double authentification (téléphone et codes de secours perdus). */
    public ?int $reinitialiserId = null;

    public bool $showReinitialiser = false;

    public string $motDePasseAdmin = '';

    /** Droits : utilisateur ouvert dans la grille et droits cochés. */
    public ?int $droitsUserId = null;

    /** @var list<string> */
    public array $droitsCoches = [];

    public bool $showDroitsDrawer = false;

    /** @var list<string> */
    protected array $sortable = ['name', 'email', 'last_login_at', 'created_at'];

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
        $this->sortField = 'name';
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->with(['roles', 'permissions'])
            ->when($this->search !== '', function ($q) {
                $term = '%'.Str::lower($this->search).'%';
                $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(email) LIKE ?', [$term]));
            })
            ->when($this->role !== '', fn ($q) => $q->role($this->role))
            ->when($this->status === 'actif', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'inactif', fn ($q) => $q->where('is_active', false))
            ->when($this->status === 'invite', fn ($q) => $q->whereNull('email_verified_at'))
            ->orderBy($this->sortColumn(), $this->sortDir())
            ->paginate(15);
    }

    public function create(): void
    {
        $this->authorize('create', User::class);
        $this->form->blank();
        $this->showDrawer = true;
    }

    public function edit(int $id): void
    {
        $user = User::query()->findOrFail($id);
        $this->authorize('update', $user);
        $this->form->edit($user);
        $this->showDrawer = true;
    }

    public function save(InviteUser $invite, DroitsUtilisateurs $droits): void
    {
        $data = $this->form->validate();
        $role = Role::from($data['role']);

        if ($this->form->userId === null) {
            $this->authorize('create', User::class);
            $user = $invite->handle($data['name'], $data['email'], $role, auth()->user());
            $this->appliquerDeuxFacteurs($user, $role, (bool) $data['deux_facteurs_obligatoire']);
            $this->toast('success', __('users.invited_title'), __('users.invited_text', ['email' => $user->email]));
        } else {
            $user = User::query()->findOrFail($this->form->userId);
            $this->authorize('update', $user);

            if ($role !== Role::Admin && $user->is_active && $user->can(Permission::UtilisateursGerer->value) && UserPolicy::autresGestionnairesActifs($user) === 0) {
                $this->addError('form.role', __('users.errors.last_admin_role'));

                return;
            }

            DB::transaction(function () use ($user, $data, $role, $droits) {
                $oldRole = $user->primaryRole();
                $user->update(['name' => trim($data['name']), 'email' => Str::lower(trim($data['email']))]);
                $user->syncRoles([$role->value]);
                $this->appliquerDeuxFacteurs($user, $role, (bool) $data['deux_facteurs_obligatoire']);
                if ($oldRole !== $role) {
                    // Nouveau rôle : on repart de ses droits, sans les ajustements précédents.
                    $droits->retablir($user, auth()->user());
                    activity('utilisateurs')->performedOn($user)->causedBy(auth()->user())
                        ->withProperties(['ancien' => $oldRole?->value, 'nouveau' => $role->value])
                        ->log('Rôle modifié');
                }
            });
            $this->toast('success', __('users.updated_title'));
        }

        $this->showDrawer = false;
        unset($this->users);
    }

    /**
     * Case « Double authentification obligatoire » : cochée, le délai d'activation repart
     * à la prochaine connexion de la personne ; jamais pour un rôle à qui elle n'est pas proposée.
     */
    private function appliquerDeuxFacteurs(User $user, Role $role, bool $obligatoire): void
    {
        $obligatoire = $obligatoire && $role->offersTwoFactor();
        if ($obligatoire === $user->deux_facteurs_obligatoire) {
            return;
        }
        $user->forceFill(['deux_facteurs_obligatoire' => $obligatoire, 'deux_facteurs_exige_le' => null])->save();
        activity('securite')->performedOn($user)->causedBy(auth()->user())
            ->log($obligatoire ? 'Double authentification rendue obligatoire' : 'Double authentification rendue facultative');
    }

    // --- Droits de l'utilisateur ---------------------------------------------

    public function ouvrirDroits(int $id, DroitsUtilisateurs $droits): void
    {
        $user = User::query()->findOrFail($id);
        $this->authorize('update', $user);
        if (! $user->isStaff()) {
            return;
        }
        $this->droitsUserId = $user->id;
        $this->droitsCoches = $droits->effectifs($user);
        $this->resetErrorBag('droits');
        $this->showDroitsDrawer = true;
    }

    public function enregistrerDroits(DroitsUtilisateurs $droits): void
    {
        $user = User::query()->findOrFail((int) $this->droitsUserId);
        $this->authorize('update', $user);
        try {
            $droits->appliquer($user, array_map('strval', $this->droitsCoches), auth()->user());
        } catch (DomainException $e) {
            $this->addError('droits', $e->getMessage());

            return;
        }
        $this->showDroitsDrawer = false;
        unset($this->users);
        $this->toast('success', __('droits.saved', ['name' => $user->name]));
    }

    /** Recoche les droits du rôle (enregistrement à confirmer). */
    public function droitsDuRole(DroitsUtilisateurs $droits): void
    {
        $user = User::query()->findOrFail((int) $this->droitsUserId);
        $this->authorize('update', $user);
        $this->droitsCoches = $droits->duRole($user);
    }

    #[Computed]
    public function droitsUser(): ?User
    {
        return $this->droitsUserId ? User::query()->with('roles', 'permissions')->find($this->droitsUserId) : null;
    }

    public function resendInvitation(int $id, InviteUser $invite): void
    {
        $user = User::query()->findOrFail($id);
        $this->authorize('update', $user);
        $invite->send($user, auth()->user());
        $this->toast('success', __('users.invited_title'), __('users.invited_text', ['email' => $user->email]));
    }

    public function confirmToggle(int $id): void
    {
        $this->confirmingToggle = $id;
        $this->showToggleModal = true;
    }

    public function toggleActive(): void
    {
        $user = User::query()->findOrFail($this->confirmingToggle);

        if ($user->is_active) {
            if (auth()->user()->cannot('deactivate', $user)) {
                $this->showToggleModal = false;
                $this->toast('error', __('users.errors.cannot_deactivate'), auth()->user()->is($user) ? __('users.errors.self') : __('users.errors.last_admin'));

                return;
            }
        } else {
            $this->authorize('update', $user);
        }

        $user->update(['is_active' => ! $user->is_active]);
        $this->showToggleModal = false;
        $this->toast('success', $user->is_active ? __('users.activated') : __('users.deactivated'));
        unset($this->users);
    }

    public function confirmerReinitialisation(int $id): void
    {
        abort_unless(auth()->user()->hasRoleEnum(Role::Admin), 403);
        $user = User::query()->findOrFail($id);
        abort_if($user->is(auth()->user()) || $user->two_factor_secret === null, 403);
        $this->reinitialiserId = $user->id;
        $this->motDePasseAdmin = '';
        $this->resetErrorBag('motDePasseAdmin');
        $this->showReinitialiser = true;
    }

    public function reinitialiserDeuxFacteurs(DisableTwoFactorAuthentication $desactiver): void
    {
        abort_unless(auth()->user()->hasRoleEnum(Role::Admin), 403);
        $user = User::query()->findOrFail((int) $this->reinitialiserId);
        abort_if($user->is(auth()->user()), 403);

        $cle = 'reinit-2fa:'.auth()->id();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->addError('motDePasseAdmin', __('auth.throttle', ['seconds' => RateLimiter::availableIn($cle), 'minutes' => (int) ceil(RateLimiter::availableIn($cle) / 60)]));

            return;
        }
        RateLimiter::hit($cle, 60);
        $this->validate(['motDePasseAdmin' => ['required', 'current_password:web']], [], ['motDePasseAdmin' => __('securite.deux_facteurs.mot_de_passe')]);

        $desactiver($user);
        // Réactivation exigée dès la prochaine connexion, sans nouveau délai.
        if ($user->deuxFacteursObligatoire()) {
            $user->forceFill(['deux_facteurs_exige_le' => now()->subDays((int) config('citywork.securite.deux_facteurs_delai_jours', 7))])->saveQuietly();
        }
        activity('securite')->performedOn($user)->causedBy(auth()->user())->log('Double authentification réinitialisée par l’administrateur');

        $this->showReinitialiser = false;
        $this->motDePasseAdmin = '';
        $this->toast('success', __('securite.deux_facteurs.reinitialisee'), __('securite.deux_facteurs.reinitialisee_texte', ['name' => $user->name]));
        unset($this->users);
    }

    #[Computed]
    public function reinitialisant(): ?User
    {
        return $this->reinitialiserId ? User::query()->find($this->reinitialiserId) : null;
    }

    #[Computed]
    public function toggling(): ?User
    {
        return $this->confirmingToggle ? User::query()->find($this->confirmingToggle) : null;
    }

    private function toast(string $type, string $title, string $message = ''): void
    {
        $this->dispatch('toast', type: $type, title: $title, message: $message);
    }

    public function render(): View
    {
        $droits = app(DroitsUtilisateurs::class);
        $user = $this->droitsUser();
        $ecarts = [];
        foreach ($this->users()->items() as $u) {
            $ecarts[$u->id] = $droits->ecarts($u);
        }

        return view('livewire.users.user-index', [
            'roles' => Role::cases(),
            'grille' => DroitsUtilisateurs::grille(),
            'droitsRole' => $user ? $droits->duRole($user) : [],
            'ecarts' => $ecarts,
            'canReinitialiser' => auth()->user()->hasRoleEnum(Role::Admin),
        ]);
    }
}
