<?php

namespace App\Livewire;

use App\Enums\Permission;
use App\Enums\StatutContrat;
use App\Enums\StatutCourrier;
use App\Models\Bureau;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Courrier;
use App\Models\Formule;
use App\Models\Occupation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tableau de bord : indicateurs disponibles (clients, occupation, courrier, échéances)
 * et mise en route. Les indicateurs de facturation arrivent avec les phases 3 et 6.
 */
#[Title('Tableau de bord')]
class Dashboard extends Component
{
    /**
     * @return array{clients: int, occupation: int|null, bureaux: int, occupes: int, courrier: int, renouveler: int}
     */
    private function indicateurs(): array
    {
        $today = today();
        $alerte = $today->addDays((int) config('citywork.alerte_renouvellement_jours'));
        $bureaux = Bureau::query()->count();
        $occupes = Occupation::query()->au($today)->distinct()->count('bureau_id');

        return [
            'clients' => Client::query()->whereHas('contrats', fn ($q) => $q->where('statut', StatutContrat::Actif->value)
                ->whereDate('date_debut', '<=', $today)->whereDate('date_fin', '>=', $today))->count(),
            'occupation' => $bureaux > 0 ? (int) round($occupes * 100 / $bureaux) : null,
            'bureaux' => $bureaux,
            'occupes' => $occupes,
            'courrier' => Courrier::query()->where('statut', StatutCourrier::Recu->value)->count(),
            'renouveler' => Contrat::query()->where('statut', StatutContrat::Actif->value)
                ->whereDate('date_fin', '>=', $today)->whereDate('date_fin', '<=', $alerte)->count(),
        ];
    }

    public function render(): View
    {
        $user = auth()->user();
        $centre = Centre::current();

        $steps = [
            [
                'done' => Formule::query()->exists(),
                'label' => __('dashboard.steps.formules'),
                'hint' => __('dashboard.steps.formules_hint'),
                'route' => $user->can(Permission::FormulesGerer->value) ? route('formules.index') : null,
            ],
            [
                'done' => Bureau::query()->exists(),
                'label' => __('dashboard.steps.bureaux'),
                'hint' => __('dashboard.steps.bureaux_hint'),
                'route' => $user->can(Permission::BureauxGerer->value) ? route('bureaux.index') : null,
            ],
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
            'kpi' => $this->indicateurs(),
            'user' => $user,
            'centre' => $centre,
            'steps' => $steps,
            'greeting' => now()->hour < 18 ? __('dashboard.hello') : __('dashboard.evening'),
        ]);
    }
}
