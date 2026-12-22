<?php

namespace App\Livewire\Users;

use App\Actions\Users\InviteUser;
use App\Enums\Role;
use App\Livewire\Concerns\WithSorting;
use App\Livewire\Forms\UserForm;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
            ->with('roles')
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

    public function save(InviteUser $invite): void
    {
        $data = $this->form->validate();
        $role = Role::from($data['role']);

        if ($this->form->userId === null) {
            $this->authorize('create', User::class);
            $user = $invite->handle($data['name'], $data['email'], $role, auth()->user());
            $this->toast('success', __('users.invited_title'), __('users.invited_text', ['email' => $user->email]));
        } else {
            $user = User::query()->findOrFail($this->form->userId);
            $this->authorize('update', $user);

            if ($user->hasRoleEnum(Role::Admin) && $role !== Role::Admin && $user->is_active && UserPolicy::activeAdminCount() <= 1) {
                $this->addError('form.role', __('users.errors.last_admin_role'));

                return;
            }

            DB::transaction(function () use ($user, $data, $role) {
                $oldRole = $user->primaryRole();
                $user->update(['name' => trim($data['name']), 'email' => Str::lower(trim($data['email']))]);
                $user->syncRoles([$role->value]);
                if ($oldRole !== $role) {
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
        return view('livewire.users.user-index', ['roles' => Role::cases()]);
    }
}
