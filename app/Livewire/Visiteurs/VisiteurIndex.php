<?php

namespace App\Livewire\Visiteurs;

use App\Enums\Permission;
use App\Exports\VisiteursExport;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Visiteur;
use App\Services\Visiteurs;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Registre des visiteurs : arrivées, départs, visiteurs annoncés, badges, historique et export.
 */
#[Title('Registre des visiteurs')]
class VisiteurIndex extends Component
{
    use Toasts, WithPagination;

    #[Url(as: 'vue')]
    public string $vue = 'jour';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'du')]
    public string $du = '';

    #[Url(as: 'au')]
    public string $au = '';

    // Arrivée (non annoncée, ou complément d'un visiteur annoncé).
    public bool $showForm = false;

    public ?int $annonceId = null;

    public string $client_id = '';

    public string $nom = '';

    public string $societe = '';

    public string $telephone = '';

    public string $piece_type = 'cin';

    public string $piece_numero = '';

    public string $motif = '';

    public bool $notifier = true;

    public bool $imprimer = true;

    public function mount(): void
    {
        $this->authorize('gerer', Visiteur::class);
        if (! in_array($this->vue, ['jour', 'presents', 'attendus', 'historique'], true)) {
            $this->vue = 'jour';
        }
        $this->du = $this->dateValide($this->du) ?? CarbonImmutable::today()->startOfMonth()->toDateString();
        $this->au = $this->dateValide($this->au) ?? CarbonImmutable::today()->toDateString();
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['vue', 'search', 'du', 'au'], true)) {
            $this->resetPage();
        }
    }

    /** Avis proposé seulement si le client choisi a un canal actif. */
    public function updatedClientId(): void
    {
        $choisi = filled($this->client_id) ? $this->clients()->firstWhere('id', (int) $this->client_id) : null;
        $this->notifier = $choisi !== null && $choisi->canauxAvis() !== [];
    }

    public function nouvelleArrivee(): void
    {
        $this->authorize('gerer', Visiteur::class);
        $this->reset('annonceId', 'client_id', 'nom', 'societe', 'telephone', 'piece_numero', 'motif');
        $this->piece_type = 'cin';
        $this->notifier = false;
        $this->imprimer = true;
        $this->resetErrorBag();
        $this->showForm = true;
    }

    /** Arrivée d'un visiteur annoncé : l'accueil vérifie la pièce d'identité. */
    public function accueillir(int $id): void
    {
        $this->authorize('gerer', Visiteur::class);
        $v = Visiteur::query()->findOrFail($id);
        $this->annonceId = $v->id;
        $this->client_id = (string) ($v->client_id ?? '');
        $this->nom = $v->nom;
        $this->societe = (string) $v->societe;
        $this->telephone = (string) $v->telephone;
        $this->piece_type = $v->piece_type ?? 'cin';
        $this->piece_numero = '';
        $this->motif = (string) $v->motif;
        $this->updatedClientId();
        $this->imprimer = true;
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function enregistrer(Visiteurs $visiteurs): mixed
    {
        $this->authorize('gerer', Visiteur::class);
        $data = $this->validate([
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')],
            'nom' => ['required', 'string', 'max:120'],
            'societe' => ['nullable', 'string', 'max:120'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'piece_type' => ['nullable', Rule::in(Visiteur::PIECES)],
            'piece_numero' => ['nullable', 'string', 'max:30'],
            'motif' => ['nullable', 'string', 'max:200'],
        ], [], $this->attributs());
        $data['client_id'] = filled($data['client_id']) ? (int) $data['client_id'] : null;

        try {
            if ($this->annonceId !== null) {
                $visiteur = Visiteur::query()->findOrFail($this->annonceId);
                $visiteur->update(array_intersect_key($data, array_flip(['client_id', 'nom', 'societe', 'telephone', 'motif'])));
                $visiteurs->arrivee($visiteur, ['piece_type' => $data['piece_type'], 'piece_numero' => $data['piece_numero']], $this->notifier);
            } else {
                $visiteur = $visiteurs->enregistrerArrivee($data, $this->notifier);
            }
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return null;
        }

        $this->showForm = false;
        $visiteur->refresh();
        $canaux = $visiteur->notifie_le !== null ? $visiteur->client?->canauxAvis() ?? [] : [];
        $this->toast('success', __('visiteurs.toasts.arrive'), $canaux !== []
            ? __('visiteurs.toasts.arrive_notifie', ['badge' => $visiteur->badgeLibelle(), 'canaux' => $this->canauxTexte($canaux)])
            : __('visiteurs.toasts.arrive_sans', ['badge' => $visiteur->badgeLibelle()]));
        unset($this->visiteurs);
        if ($this->imprimer) {
            $this->js('window.open('.json_encode(route('visiteurs.badge', $visiteur)).', "_blank")');
        }

        return null;
    }

    public function depart(int $id, Visiteurs $visiteurs): void
    {
        $this->authorize('gerer', Visiteur::class);
        try {
            $visiteurs->depart(Visiteur::query()->findOrFail($id));
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->toast('success', __('visiteurs.toasts.depart'));
    }

    public function annuler(int $id, Visiteurs $visiteurs): void
    {
        $v = Visiteur::query()->findOrFail($id);
        $this->authorize('annuler', $v);
        try {
            $visiteurs->annuler($v);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->toast('success', __('visiteurs.toasts.annule'));
    }

    public function export(): ?BinaryFileResponse
    {
        $this->authorize('gerer', Visiteur::class);
        $du = $this->dateValide($this->du);
        $au = $this->dateValide($this->au);
        if ($du === null || $au === null || $du > $au) {
            $this->addError('au', __('validation.after_or_equal', ['attribute' => __('visiteurs.au'), 'date' => __('visiteurs.du')]));

            return null;
        }
        $export = new VisiteursExport(CarbonImmutable::parse($du), CarbonImmutable::parse($au));
        activity('exports')->causedBy(auth()->user())->withProperties(['du' => $du, 'au' => $au])->log('Registre des visiteurs exporté');

        return Excel::download($export, $export->nomFichier());
    }

    /**
     * @return LengthAwarePaginator<int, Visiteur>
     */
    #[Computed]
    public function visiteurs(): LengthAwarePaginator
    {
        $today = CarbonImmutable::today();
        $query = Visiteur::query()->with('client:id,raison_sociale')->search($this->search);

        match ($this->vue) {
            'presents' => $query->where('statut', 'present')->orderBy('arrive_le'),
            'attendus' => $query->where('statut', 'annonce')->orderBy('attendu_le'),
            'historique' => $query->where(fn (Builder $q) => $q
                ->whereBetween('arrive_le', [CarbonImmutable::parse($this->dateValide($this->du) ?? $today)->startOfDay(), CarbonImmutable::parse($this->dateValide($this->au) ?? $today)->endOfDay()])
                ->orWhere(fn (Builder $w) => $w->whereNull('arrive_le')->whereBetween('attendu_le', [CarbonImmutable::parse($this->dateValide($this->du) ?? $today)->startOfDay(), CarbonImmutable::parse($this->dateValide($this->au) ?? $today)->endOfDay()])))
                ->orderByRaw('COALESCE(arrive_le, attendu_le) DESC'),
            // Aujourd'hui : présents et attendus d'abord, puis partis.
            default => $query->where(fn (Builder $q) => $q->where('arrive_le', '>=', $today)
                ->orWhere(fn (Builder $w) => $w->where('statut', 'annonce')->whereBetween('attendu_le', [$today, $today->endOfDay()]))
                ->orWhere('statut', 'present'))
                ->orderByRaw("CASE statut WHEN 'present' THEN 0 WHEN 'annonce' THEN 1 ELSE 2 END")
                ->orderByRaw('COALESCE(arrive_le, attendu_le) DESC'),
        };

        return $query->paginate(25);
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale', 'email', 'mobile', 'notif_canaux', 'notif_consentement_le']);
    }

    /**
     * @param  list<string>  $canaux
     */
    public function canauxTexte(array $canaux): string
    {
        return collect($canaux)->map(fn (string $c) => __('courrier.avis.canal.'.$c))->join(', ', ' et ');
    }

    /**
     * @return array<string, string>
     */
    private function attributs(): array
    {
        $a = [];
        foreach (['client_id', 'nom', 'societe', 'telephone', 'piece_type', 'piece_numero', 'motif'] as $champ) {
            $a[$champ] = __('visiteurs.fields.'.$champ);
        }

        return $a;
    }

    private function dateValide(string $date): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)) ? $date : null;
    }

    public function render(Visiteurs $visiteurs): View
    {
        $choisi = filled($this->client_id) ? $this->clients()->firstWhere('id', (int) $this->client_id) : null;

        return view('livewire.visiteurs.visiteur-index', [
            'stats' => $visiteurs->indicateurs(),
            'choisi' => $choisi,
            'canauxChoisi' => $choisi?->canauxAvis() ?? [],
            'canExport' => auth()->user()?->can(Permission::VisiteursGerer->value) ?? false,
            'conservation' => (int) config('citywork.visiteurs.conservation_mois', 12),
        ]);
    }
}
