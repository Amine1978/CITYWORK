<?php

namespace App\Livewire\Forms;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Form;

class UserForm extends Form
{
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'accueil';

    /** Double authentification obligatoire (administrateur, comptable). */
    public bool $deux_facteurs_obligatoire = false;

    public function edit(User $user): void
    {
        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->primaryRole()->value ?? Role::Accueil->value;
        $this->deux_facteurs_obligatoire = $user->deux_facteurs_obligatoire;
        $this->resetErrorBag();
    }

    public function blank(): void
    {
        $this->reset();
        $this->resetErrorBag();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($this->userId)],
            // Les comptes clients seront créés depuis la fiche client (portail).
            'role' => ['required', Rule::in(array_map(fn (Role $r) => $r->value, Role::staff()))],
            'deux_facteurs_obligatoire' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['name' => 'nom', 'email' => 'adresse e-mail', 'role' => 'rôle'];
    }
}
