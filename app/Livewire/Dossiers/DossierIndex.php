<?php

namespace App\Livewire\Dossiers;

use App\Models\Client;
use App\Models\DossierPiece;
use App\Models\PieceType;
use App\Services\Dossiers;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Dossiers de domiciliation : pièces à valider, dossiers incomplets, pièces à renouveler.
 * L'état se calcule par client (catalogue et pièces chargés en une fois).
 *
 * @phpstan-import-type Etat from Dossiers
 *
 * @property-read Collection<int, array{client: Client, etat: Etat}> $lignes
 * @property-read array<string, int> $compteurs
 */
#[Title('Dossiers de domiciliation')]
class DossierIndex extends Component
{
    use WithPagination;

    public const VUES = ['a_valider', 'incomplets', 'a_renouveler', 'complets', 'tous'];

    #[Url(except: 'incomplets')]
    public string $vue = 'incomplets';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', DossierPiece::class);
        if (! in_array($this->vue, self::VUES, true)) {
            $this->vue = 'incomplets';
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['vue', 'search'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Tous les clients domiciliés (et ceux qui ont des pièces en attente), avec leur état.
     *
     * @return Collection<int, array{client: Client, etat: Etat}>
     */
    #[Computed]
    public function lignes(): Collection
    {
        $service = app(Dossiers::class);
        $types = PieceType::query()->where('actif', true)->orderBy('ordre')->orderBy('id')->get();
        $ids = array_unique([...$service->clientsConcernes(),
            ...DossierPiece::query()->where('statut', DossierPiece::EN_ATTENTE)->distinct()->pluck('client_id')->map(fn ($id) => (int) $id)->all()]);

        return Client::query()->whereIn('id', $ids ?: [0])
            ->select(['id', 'raison_sociale', 'compte_comptable', 'personne', 'email', 'dossier_relance_le'])
            ->with('piecesDossier')->orderBy('raison_sociale')->get()
            ->map(fn (Client $c) => ['client' => $c, 'etat' => $service->etat($c, $types)]);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function compteurs(): array
    {
        $out = [];
        foreach (self::VUES as $vue) {
            $out[$vue] = $this->filtrer($this->lignes, $vue)->count();
        }

        return $out;
    }

    /**
     * @param  Collection<int, array{client: Client, etat: Etat}>  $lignes
     * @return Collection<int, array{client: Client, etat: Etat}>
     */
    private function filtrer(Collection $lignes, string $vue): Collection
    {
        return $lignes->filter(fn (array $l) => match ($vue) {
            'a_valider' => $l['etat']['attente'] > 0,
            'incomplets' => ! $l['etat']['complet'],
            'a_renouveler' => $l['etat']['expirees'] + $l['etat']['bientot'] > 0,
            'complets' => $l['etat']['complet'],
            default => true,
        })->values();
    }

    /**
     * @return LengthAwarePaginator<int, array{client: Client, etat: Etat}>
     */
    public function page(): LengthAwarePaginator
    {
        $recherche = mb_strtolower(trim($this->search));
        $lignes = $this->filtrer($this->lignes, $this->vue)
            ->when($recherche !== '', fn (Collection $c) => $c->filter(fn (array $l) => str_contains(mb_strtolower($l['client']->raison_sociale), $recherche)
                || str_starts_with($l['client']->compte_comptable, $recherche))->values());
        $page = $this->getPage();

        return new LengthAwarePaginator($lignes->forPage($page, 20)->values(), $lignes->count(), 20, $page, ['path' => route('dossiers.index')]);
    }

    public function render(): View
    {
        return view('livewire.dossiers.dossier-index', ['page' => $this->page()]);
    }
}
