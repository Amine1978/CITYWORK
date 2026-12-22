<?php

namespace App\Livewire;

use App\Enums\Permission;
use App\Models\Centre;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tableau de bord. Phase 1 : accueil et mise en route ; les indicateurs arrivent en phase 6.
 */
#[Title('Tableau de bord')]
class Dashboard extends Component
{
    public function render(): View
    {
        $user = auth()->user();
        $centre = Centre::current();

        $steps = [
            [
                'done' => filled($centre->adresse) && filled($centre->matricule_fiscal),
                'label' => __('dashboard.steps.centre'),
                'hint' => __('dashboard.steps.centre_hint'),
                'route' => $user->can(Permission::ParametresGerer->value) ? route('centre.edit') : null,
            ],
            [
                'done' => User::query()->count() > 1,
                'label' => __('dashboard.steps.users'),
                'hint' => __('dashboard.steps.users_hint'),
                'route' => $user->can(Permission::UtilisateursGerer->value) ? route('users.index') : null,
            ],
            [
                'done' => (bool) $user->two_factor_confirmed_at || ! $user->primaryRole()?->offersTwoFactor(),
                'label' => __('dashboard.steps.security'),
                'hint' => __('dashboard.steps.security_hint'),
                'route' => route('profile'),
            ],
        ];

        return view('livewire.dashboard', [
            'user' => $user,
            'centre' => $centre,
            'steps' => $steps,
            'greeting' => now()->hour < 18 ? __('dashboard.hello') : __('dashboard.evening'),
        ]);
    }
}
