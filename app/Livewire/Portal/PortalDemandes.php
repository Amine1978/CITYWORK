<?php

namespace App\Livewire\Portal;

use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Demande;
use App\Models\DemandeCategorie;
use App\Services\Demandes;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Portail client : signaler un problème ou faire une demande, suivre ses demandes.
 */
#[Title('Mes demandes')]
class PortalDemandes extends Component
{
    use Toasts, WithPagination;

    public string $categorie_id = '';

    public string $titre = '';

    public string $lieu = '';

    public string $description = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Demande::class);
    }

    public function envoyer(Demandes $demandes): void
    {
        $this->authorize('create', Demande::class);
        $data = $this->validate([
            'categorie_id' => ['required', 'integer', Rule::exists('demande_categories', 'id')->where('actif', true)],
            'titre' => ['required', 'string', 'max:150'],
            'lieu' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:5000'],
        ], [], [
            'categorie_id' => __('demandes.fields.categorie_id'), 'titre' => __('demandes.fields.titre'),
            'lieu' => __('demandes.fields.lieu'), 'description' => __('demandes.fields.description'),
        ]);

        // Limite anti-abus : 10 demandes par heure et par compte.
        $cle = 'portail-demande:'.auth()->id();
        if (RateLimiter::tooManyAttempts($cle, 10)) {
            $this->addError('titre', __('auth.throttle', ['seconds' => RateLimiter::availableIn($cle), 'minutes' => (int) ceil(RateLimiter::availableIn($cle) / 60)]));

            return;
        }
        RateLimiter::hit($cle, 3600);

        $demande = $demandes->creer(
            Client::query()->findOrFail((int) auth()->user()?->client_id),
            DemandeCategorie::query()->findOrFail((int) $data['categorie_id']),
            trim($data['titre']), trim($data['description']), filled($data['lieu']) ? trim((string) $data['lieu']) : null,
            'portail',
        );
        $this->reset('categorie_id', 'titre', 'lieu', 'description');
        $this->toast('success', __('demandes.portal.envoyee'), __('demandes.portal.envoyee_text', ['reference' => $demande->reference()]));
    }

    public function render(): View
    {
        /** @var LengthAwarePaginator<int, Demande> $liste */
        $liste = Demande::query()->with('categorie:id,nom')->withCount(['messages' => fn ($q) => $q->where('interne', false)])
            ->orderByRaw("CASE WHEN statut IN ('nouvelle', 'en_cours', 'attente') THEN 0 WHEN statut = 'resolue' THEN 1 ELSE 2 END")
            ->orderByDesc('id')->paginate(15);

        return view('livewire.portal.portal-demandes', [
            'liste' => $liste,
            'categories' => DemandeCategorie::query()->where('actif', true)->orderBy('position')->orderBy('nom')->get(['id', 'nom']),
        ])->layout('components.layouts.portal');
    }
}
