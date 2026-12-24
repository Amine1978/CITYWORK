<?php

namespace App\Livewire\Services;

use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Facture;
use App\Models\Service;
use App\Rules\MoneyAmount;
use App\Services\Consommations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Services facturables : consommations des clients (saisie par l'accueil, facturation
 * avec la pièce du mois ou « Facturer maintenant ») et catalogue des services.
 */
#[Title('Services')]
class ServiceIndex extends Component
{
    use Toasts, WithPagination;

    #[Url(except: 'consommations')]
    public string $onglet = 'consommations';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'a_facturer')]
    public string $etat = 'a_facturer';

    #[Url(as: 'client', except: '')]
    public string $clientFiltre = '';

    // Consommation (tiroir)
    public bool $showConso = false;

    public ?int $consoId = null;

    public string $client_id = '';

    public string $service_id = '';

    public string $date = '';

    public string $quantite = '1';

    public string $prix = '';

    public string $note = '';

    // Service du catalogue (tiroir)
    public bool $showService = false;

    public ?int $serviceId = null;

    public string $nom = '';

    public string $unite = '';

    public string $prixService = '';

    public bool $actif = true;

    // Confirmations
    public ?int $suppressionId = null;

    public bool $showSuppression = false;

    public ?int $factureClientId = null;

    public bool $showFacturer = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Consommation::class);
        if (! in_array($this->onglet, ['consommations', 'catalogue'], true)) {
            $this->onglet = 'consommations';
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'etat', 'clientFiltre', 'onglet'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Consommation>
     */
    #[Computed]
    public function consommations(): LengthAwarePaginator
    {
        return Consommation::query()
            ->with(['client:id,raison_sociale', 'facture:id,numero,nature'])
            ->when($this->etat === 'a_facturer', fn ($q) => $q->whereNull('facture_id'))
            ->when($this->etat === 'facturees', fn ($q) => $q->whereNotNull('facture_id'))
            ->when($this->clientFiltre !== '', fn ($q) => $q->where('client_id', (int) $this->clientFiltre))
            ->when($this->search !== '', function ($q) {
                $terme = '%'.$this->search.'%';
                $q->where(fn ($w) => $w->where('designation', 'like', $terme)
                    ->orWhereHas('client', fn ($c) => $c->where('raison_sociale', 'like', $terme)));
            })
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(20);
    }

    /**
     * @return LengthAwarePaginator<int, Service>
     */
    #[Computed]
    public function services(): LengthAwarePaginator
    {
        return Service::query()->withCount('consommations')
            ->when($this->search !== '', fn ($q) => $q->where('nom', 'like', '%'.$this->search.'%'))
            ->orderByDesc('actif')->orderBy('nom')
            ->paginate(20);
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale']);
    }

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function catalogue(): Collection
    {
        return Service::query()
            ->where(fn ($q) => $q->where('actif', true)->when($this->service_id !== '', fn ($w) => $w->orWhere('id', (int) $this->service_id)))
            ->orderBy('nom')->get();
    }

    /**
     * À facturer, par client (montant HT décroissant).
     *
     * @return list<array{client: Client|null, client_id: int, nombre: int, total: Money, premiere: string, derniere: string}>
     */
    #[Computed]
    public function attente(): array
    {
        $lignes = app(Consommations::class)->attenteParClient();
        $clients = Client::query()->whereIn('id', array_column($lignes, 'client_id'))->get(['id', 'raison_sociale'])->keyBy('id');
        $res = array_map(fn (array $l) => $l + ['client' => $clients->get($l['client_id'])], $lignes);
        usort($res, fn (array $a, array $b) => $b['total']->millimes <=> $a['total']->millimes);

        return $res;
    }

    // --- Consommations ---------------------------------------------------------

    public function nouvelleConso(?int $clientId = null): void
    {
        $this->authorize('create', Consommation::class);
        $this->resetErrorBag();
        $this->consoId = null;
        $this->client_id = $clientId ? (string) $clientId : ($this->clientFiltre !== '' ? $this->clientFiltre : '');
        $this->service_id = '';
        $this->date = CarbonImmutable::today()->toDateString();
        $this->quantite = '1';
        $this->prix = '';
        $this->note = '';
        $this->showConso = true;
    }

    public function modifierConso(int $id): void
    {
        $c = Consommation::query()->findOrFail($id);
        $this->authorize('update', $c);
        $this->resetErrorBag();
        $this->consoId = $c->id;
        $this->client_id = (string) $c->client_id;
        $this->service_id = (string) $c->service_id;
        $this->date = $c->date->toDateString();
        $this->quantite = (string) $c->quantite;
        $this->prix = $c->prix_unitaire->toInput();
        $this->note = (string) $c->note;
        $this->showConso = true;
    }

    /** Choix d'un service : son prix du catalogue est proposé. */
    public function updatedServiceId(): void
    {
        $service = $this->service_id !== '' ? Service::query()->find((int) $this->service_id) : null;
        $this->prix = $service ? $service->prix_unitaire->toInput() : '';
    }

    public function enregistrerConso(Consommations $consommations): void
    {
        $data = $this->validate([
            'client_id' => ['required', Rule::exists('clients', 'id')],
            'service_id' => ['required', Rule::exists('services', 'id')],
            'date' => ['required', 'date', 'before_or_equal:'.CarbonImmutable::today()->addYear()->toDateString()],
            'quantite' => ['required', 'integer', 'min:1', 'max:100000'],
            'prix' => ['required', new MoneyAmount(0, 100_000_000)],
            'note' => ['nullable', 'string', 'max:255'],
        ], attributes: __('services.fields'));

        $existante = $this->consoId ? Consommation::query()->findOrFail($this->consoId) : null;
        $this->authorize($existante ? 'update' : 'create', $existante ?? Consommation::class);

        try {
            $consommations->enregistrer([
                'client_id' => (int) $data['client_id'],
                'service_id' => (int) $data['service_id'],
                'date' => $data['date'],
                'quantite' => (int) $data['quantite'],
                'prix_unitaire' => Money::parse($data['prix']),
                'note' => trim((string) $data['note']) ?: null,
            ], $existante);
        } catch (DomainException $e) {
            $this->addError('service_id', $e->getMessage());

            return;
        }

        $this->showConso = false;
        unset($this->consommations, $this->attente);
        $this->toast('success', $existante ? __('services.conso_updated') : __('services.conso_created'));
    }

    public function apercuMontant(): ?Money
    {
        $prix = Money::tryParse($this->prix);
        $q = filter_var($this->quantite, FILTER_VALIDATE_INT);

        return $prix && $q !== false && $q > 0 && ! $prix->isNegative() ? $prix->times($q) : null;
    }

    public function confirmerSuppression(int $id): void
    {
        $this->authorize('delete', Consommation::query()->findOrFail($id));
        $this->suppressionId = $id;
        $this->showSuppression = true;
    }

    public function supprimer(): void
    {
        $c = Consommation::query()->findOrFail($this->suppressionId);
        $this->authorize('delete', $c);
        $c->delete();
        $this->showSuppression = false;
        unset($this->consommations, $this->attente);
        $this->toast('success', __('services.conso_deleted'));
    }

    // --- Facturer maintenant -------------------------------------------------------

    public function confirmerFacturation(int $clientId): void
    {
        $this->authorize('facturer', Consommation::class);
        $this->factureClientId = $clientId;
        $this->showFacturer = true;
    }

    public function facturer(Consommations $consommations): void
    {
        $this->authorize('facturer', Consommation::class);
        $client = Client::query()->findOrFail($this->factureClientId);
        $this->authorize('create', Facture::class);

        try {
            $facture = $consommations->facturer($client);
        } catch (DomainException $e) {
            $this->showFacturer = false;
            $this->toast('error', $e->getMessage());

            return;
        }

        $this->showFacturer = false;
        unset($this->consommations, $this->attente);
        $this->toast('success', __('services.invoiced', ['numero' => $facture->numero, 'client' => $client->raison_sociale]));
    }

    /**
     * @return array{client: Client, nombre: int, total: Money}|null
     */
    #[Computed]
    public function aFacturerPour(): ?array
    {
        foreach ($this->attente() as $l) {
            if ($l['client_id'] === $this->factureClientId && $l['client']) {
                return ['client' => $l['client'], 'nombre' => $l['nombre'], 'total' => $l['total']];
            }
        }

        return null;
    }

    // --- Catalogue -------------------------------------------------------------------

    public function nouveauService(): void
    {
        $this->authorize('create', Service::class);
        $this->resetErrorBag();
        $this->serviceId = null;
        $this->nom = '';
        $this->unite = '';
        $this->prixService = '';
        $this->actif = true;
        $this->showService = true;
    }

    public function modifierService(int $id): void
    {
        $s = Service::query()->findOrFail($id);
        $this->authorize('update', $s);
        $this->resetErrorBag();
        $this->serviceId = $s->id;
        $this->nom = $s->nom;
        $this->unite = $s->unite;
        $this->prixService = $s->prix_unitaire->toInput();
        $this->actif = $s->actif;
        $this->showService = true;
    }

    public function enregistrerService(): void
    {
        $data = $this->validate([
            'nom' => ['required', 'string', 'max:80', Rule::unique('services', 'nom')->ignore($this->serviceId)],
            'unite' => ['required', 'string', 'max:12'],
            'prixService' => ['required', new MoneyAmount(0, 100_000_000)],
            'actif' => ['boolean'],
        ], attributes: __('services.catalogue_fields'));

        $valeurs = [
            'nom' => trim($data['nom']),
            'unite' => trim($data['unite']),
            'prix_unitaire' => Money::parse($data['prixService']),
            'actif' => (bool) $data['actif'],
        ];

        if ($this->serviceId) {
            $s = Service::query()->findOrFail($this->serviceId);
            $this->authorize('update', $s);
            $s->update($valeurs);
        } else {
            $this->authorize('create', Service::class);
            Service::query()->create($valeurs);
        }

        $this->showService = false;
        unset($this->services, $this->catalogue);
        $this->toast('success', __('services.service_saved', ['nom' => $valeurs['nom']]));
    }

    public function basculerActif(int $id): void
    {
        $s = Service::query()->findOrFail($id);
        $this->authorize('update', $s);
        $s->update(['actif' => ! $s->actif]);
        unset($this->services, $this->catalogue);
        $this->toast('success', $s->actif ? __('services.service_enabled', ['nom' => $s->nom]) : __('services.service_disabled', ['nom' => $s->nom]));
    }

    public function supprimerService(int $id): void
    {
        $s = Service::query()->findOrFail($id);
        if (auth()->user()->cannot('delete', $s)) {
            $this->toast('error', __('services.errors.service_used', ['nom' => $s->nom]));

            return;
        }
        $s->delete();
        unset($this->services, $this->catalogue);
        $this->toast('success', __('services.service_deleted', ['nom' => $s->nom]));
    }

    public function render(): View
    {
        $user = auth()->user();
        $attente = $this->attente();

        return view('livewire.services.service-index', [
            'canSaisir' => $user->can('create', Consommation::class),
            'canFacturer' => $user->can('facturer', Consommation::class),
            'canCatalogue' => $user->can('create', Service::class),
            'stats' => [
                'nombre' => array_sum(array_column($attente, 'nombre')),
                'clients' => count($attente),
                'total' => array_reduce($attente, fn (Money $t, array $l) => $t->plus($l['total']), Money::zero()),
                'services' => Service::query()->actifs()->count(),
            ],
        ])->title(__('services.title'));
    }
}
