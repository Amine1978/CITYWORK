<?php

namespace App\Livewire;

use App\Enums\Permission;
use App\Enums\StatutContrat;
use App\Enums\StatutCourrier;
use App\Enums\StatutFacture;
use App\Models\Bureau;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Courrier;
use App\Models\Demande;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\Occupation;
use App\Models\PieceType;
use App\Models\User;
use App\Models\Visiteur;
use App\Services\Dossiers;
use App\Services\TableauDeBord;
use App\Services\Tresorerie;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tableau de bord : clients, occupation, courrier, échéances, facturation du mois,
 * impayés et factures à régler.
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
            'clients' => Client::query()->whereHas('contrats', fn ($q) => $q->whereIn('statut', [StatutContrat::Actif->value, StatutContrat::Resilie->value, StatutContrat::Modifie->value])
                ->whereDate('date_debut', '<=', $today)->whereDate('date_fin', '>=', $today))->count(),
            'occupation' => $bureaux > 0 ? (int) round($occupes * 100 / $bureaux) : null,
            'bureaux' => $bureaux,
            'occupes' => $occupes,
            'courrier' => Courrier::query()->where('statut', StatutCourrier::Recu->value)->count(),
            'renouveler' => Contrat::query()->where('statut', StatutContrat::Actif->value)
                ->whereDate('date_fin', '>=', $today)->whereDate('date_fin', '<=', $alerte)->count(),
        ];
    }

    /**
     * Dossiers de domiciliation : incomplets, pièces à valider, à renouveler.
     *
     * @return array{incomplets: int, attente: int, renouveler: int}
     */
    private function dossiers(): array
    {
        $service = app(Dossiers::class);
        $types = PieceType::query()->where('actif', true)->orderBy('ordre')->orderBy('id')->get();
        $r = ['incomplets' => 0, 'attente' => 0, 'renouveler' => 0];
        Client::query()->whereIn('id', $service->clientsConcernes() ?: [0])->with('piecesDossier')
            ->each(function (Client $c) use ($service, $types, &$r) {
                $e = $service->etat($c, $types);
                $r['incomplets'] += $e['complet'] ? 0 : 1;
                $r['attente'] += $e['attente'];
                $r['renouveler'] += $e['expirees'] + $e['bientot'];
            });

        return $r;
    }

    /**
     * @return array{facture: Money, nb: int, impayes: Money, ouvertes: int, retard: int}
     */
    private function facturation(): array
    {
        $mois = Facture::query()->whereBetween('date', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()])
            ->where('statut', '!=', StatutFacture::Annulee->value)
            ->selectRaw('count(*) as nb, coalesce(sum(total_ht + tva), 0) as ttc')->first();
        $ouvertes = Facture::query()->ouvertes()->selectRaw('count(*) as nb, coalesce(sum(net - montant_regle - montant_credite), 0) as reste')->first();

        return [
            'facture' => Money::ofMillimes((int) $mois?->getAttribute('ttc')),
            'nb' => (int) $mois?->getAttribute('nb'),
            'impayes' => Money::ofMillimes((int) $ouvertes?->getAttribute('reste')),
            'ouvertes' => (int) $ouvertes?->getAttribute('nb'),
            'retard' => Facture::query()->enRetard()->count(),
        ];
    }

    /**
     * Factures à régler, les plus anciennes échéances d'abord.
     *
     * @return Collection<int, Facture>
     */
    private function aRegler(): Collection
    {
        return Facture::query()->ouvertes()->with('client:id,raison_sociale')
            ->orderBy('echeance')->orderBy('id')->limit(6)->get();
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
                'route' => $user->can(Permission::ParametresGerer->value) ? route('parametres') : null,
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

        $voitFactures = $user->can('viewAny', Facture::class);
        $tdb = app(TableauDeBord::class);
        $occupation = $user->can('viewAny', Bureau::class) ? $tdb->occupation() : null;
        $facturationMois = $voitFactures ? $tdb->facturation() : null;

        return view('livewire.dashboard', [
            'kpi' => $this->indicateurs(),
            'facturation' => $voitFactures ? $this->facturation() : null,
            'aRegler' => $voitFactures ? $this->aRegler() : null,
            'graphes' => [
                'facturation' => $facturationMois,
                'modes' => $voitFactures ? $tdb->parMode(today()->subMonthsNoOverflow(11)->startOfMonth(), today()->endOfMonth()) : null,
                'occupation' => $occupation,
            ],
            'effets' => $user->can(Permission::JournauxVoir->value) ? app(Tresorerie::class)->indicateurs() : null,
            'retenues' => $user->can(Permission::JournauxVoir->value) ? app(Tresorerie::class)->certificatsARecevoir() : null,
            'dossiers' => $user->can(Permission::ClientsVoir->value) ? $this->dossiers() : null,
            'visiteurs' => $user->can(Permission::VisiteursGerer->value) ? [
                'presents' => Visiteur::query()->where('statut', 'present')->count(),
                'attendus' => Visiteur::query()->where('statut', 'annonce')->whereBetween('attendu_le', [today(), today()->endOfDay()])->count(),
            ] : null,
            'demandes' => $user->can(Permission::DemandesGerer->value) ? [
                'ouvertes' => Demande::query()->whereIn('statut', Demande::OUVERTS)->count(),
                'retard' => Demande::query()->enRetard()->count(),
            ] : null,
            'user' => $user,
            'centre' => $centre,
            'steps' => $steps,
            'greeting' => now()->hour < 18 ? __('dashboard.hello') : __('dashboard.evening'),
        ]);
    }
}
