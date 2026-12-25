<?php

namespace App\Livewire\Flex;

use App\Livewire\Concerns\Toasts;
use App\Models\Carnet;
use App\Models\CarnetPassage;
use App\Models\CarnetType;
use App\Models\Client;
use App\Rules\MoneyAmount;
use App\Services\CarnetsFlex;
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
 * Coworking flex : journées du jour (pointage à l'accueil, réservations du portail),
 * carnets vendus avec leurs soldes, vente, prolongation et modèles de carnets.
 */
#[Title('Coworking flex')]
class FlexIndex extends Component
{
    use Toasts, WithPagination;

    #[Url(except: 'jour')]
    public string $onglet = 'jour';

    #[Url(as: 'date', except: '')]
    public string $jour = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'valables')]
    public string $etat = 'valables';

    // Pointage
    public string $pointageClient = '';

    public string $pointageDate = '';

    // Vente (tiroir)
    public bool $showVente = false;

    public string $venteClient = '';

    public string $venteType = '';

    public bool $activer = false;

    public bool $offert = false;

    // Détail d'un carnet (tiroir)
    public ?int $detailId = null;

    public bool $showDetail = false;

    // Prolongation
    public ?int $prolongationId = null;

    public bool $showProlongation = false;

    public string $jusquAu = '';

    // Modèle (tiroir)
    public bool $showType = false;

    public ?int $typeId = null;

    public string $nom = '';

    public string $journees = '10';

    public string $demiJourneesSalle = '0';

    public string $prix = '';

    public string $validiteMois = '3';

    public bool $actif = true;

    public function mount(): void
    {
        $this->authorize('viewAny', Carnet::class);
        if (! in_array($this->onglet, ['jour', 'carnets', 'modeles'], true)) {
            $this->onglet = 'jour';
        }
        $this->pointageDate = CarbonImmutable::today()->toDateString();
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'etat', 'onglet'], true)) {
            $this->resetPage();
        }
    }

    private function dateDuJour(): CarbonImmutable
    {
        try {
            return $this->jour !== '' ? CarbonImmutable::parse($this->jour)->startOfDay() : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }

    // --- Données -------------------------------------------------------------------------

    /**
     * @return Collection<int, CarnetPassage>
     */
    #[Computed]
    public function passages(): Collection
    {
        return CarnetPassage::query()->confirmes()->where('type', CarnetPassage::JOURNEE)
            ->whereDate('date', $this->dateDuJour()->toDateString())
            ->with(['client:id,raison_sociale', 'carnet:id,nom'])
            ->orderByRaw('arrive_a is null')->orderBy('arrive_a')->orderBy('id')->get();
    }

    /**
     * Clients avec un carnet valable à la date de pointage, et leur solde de journées.
     *
     * @return list<array{id: int, nom: string, journees: int}>
     */
    #[Computed]
    public function clientsAvecCarnet(): array
    {
        $date = $this->datePointage();
        $parClient = [];
        Carnet::query()->avecSoldes()->valablesLe($date)->with('client:id,raison_sociale')->get()
            ->each(function (Carnet $c) use (&$parClient) {
                $parClient[$c->client_id] ??= ['id' => $c->client_id, 'nom' => $c->client->raison_sociale, 'journees' => 0];
                $parClient[$c->client_id]['journees'] += $c->journeesRestantes();
            });
        $liste = array_values($parClient);
        usort($liste, fn (array $a, array $b) => strcmp($a['nom'], $b['nom']));

        return $liste;
    }

    private function datePointage(): CarbonImmutable
    {
        try {
            return $this->pointageDate !== '' ? CarbonImmutable::parse($this->pointageDate)->startOfDay() : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Carnet>
     */
    #[Computed]
    public function carnets(): LengthAwarePaginator
    {
        $today = CarbonImmutable::today()->toDateString();

        return Carnet::query()->avecSoldes()->with(['client:id,raison_sociale', 'facture:id,numero,statut'])
            ->when($this->etat === 'valables', fn ($q) => $q->whereNull('annule_le')->whereNotNull('active_le')->whereDate('expire_le', '>=', $today))
            ->when($this->etat === 'en_attente', fn ($q) => $q->whereNull('annule_le')->whereNull('active_le'))
            ->when($this->etat === 'expires', fn ($q) => $q->whereNull('annule_le')->whereDate('expire_le', '<', $today))
            ->when($this->etat === 'annules', fn ($q) => $q->whereNotNull('annule_le'))
            ->when($this->search !== '', function ($q) {
                $terme = '%'.$this->search.'%';
                $q->where(fn ($w) => $w->where('nom', 'like', $terme)->orWhereHas('client', fn ($c) => $c->where('raison_sociale', 'like', $terme)));
            })
            ->orderByDesc('id')->paginate(20);
    }

    /**
     * @return LengthAwarePaginator<int, CarnetType>
     */
    #[Computed]
    public function types(): LengthAwarePaginator
    {
        return CarnetType::query()->withCount('carnets')->orderByDesc('actif')->orderBy('prix')->paginate(20);
    }

    /**
     * @return Collection<int, CarnetType>
     */
    #[Computed]
    public function catalogue(): Collection
    {
        return CarnetType::query()->actifs()->orderBy('prix')->get();
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale']);
    }

    #[Computed]
    public function detail(): ?Carnet
    {
        return $this->detailId ? Carnet::query()->avecSoldes()->with(['client:id,raison_sociale', 'facture:id,numero', 'passages.reservation.salle:id,nom'])->find($this->detailId) : null;
    }

    // --- Pointage ----------------------------------------------------------------------

    public function pointer(CarnetsFlex $flex): void
    {
        $this->authorize('pointer', Carnet::class);
        $this->validate([
            'pointageClient' => ['required', Rule::exists('clients', 'id')],
            'pointageDate' => ['required', 'date', 'after_or_equal:today'],
        ], attributes: __('flex.fields'));
        $client = Client::query()->findOrFail((int) $this->pointageClient);
        $date = $this->datePointage();
        $aujourdhui = $date->isToday();

        try {
            $aujourdhui ? $flex->pointer($client) : $flex->reserverJournee($client, $date);
        } catch (DomainException $e) {
            $this->addError('pointageClient', $e->getMessage());

            return;
        }

        $solde = $flex->solde($client, $date)['journees'];
        $this->pointageClient = '';
        unset($this->passages, $this->clientsAvecCarnet, $this->carnets);
        $this->toast('success', $aujourdhui ? __('flex.checked_in', ['client' => $client->raison_sociale]) : __('flex.booked', ['client' => $client->raison_sociale, 'date' => $date->format('d/m/Y')]),
            trans_choice('flex.days_left', $solde, ['count' => $solde]));
    }

    /** Arrivée d'un client qui avait réservé sa journée. */
    public function marquerArrivee(int $id, CarnetsFlex $flex): void
    {
        $this->authorize('pointer', Carnet::class);
        $p = CarnetPassage::query()->with('client')->findOrFail($id);
        try {
            $flex->pointer($p->client);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        unset($this->passages);
        $this->toast('success', __('flex.checked_in', ['client' => $p->client->raison_sociale]));
    }

    public function annulerPassage(int $id, CarnetsFlex $flex): void
    {
        $this->authorize('pointer', Carnet::class);
        $p = CarnetPassage::query()->findOrFail($id);
        try {
            $flex->annulerPassage($p);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        unset($this->passages, $this->clientsAvecCarnet, $this->carnets, $this->detail);
        $this->toast('success', __('flex.passage_cancelled'));
    }

    // --- Vente -----------------------------------------------------------------------------

    public function nouvelleVente(?int $clientId = null): void
    {
        $this->authorize('create', Carnet::class);
        $this->resetErrorBag();
        $this->venteClient = $clientId ? (string) $clientId : '';
        $this->venteType = (string) ($this->catalogue()->first()->id ?? '');
        $this->activer = false;
        $this->offert = false;
        $this->showVente = true;
    }

    public function vendre(CarnetsFlex $flex): void
    {
        $this->authorize('create', Carnet::class);
        if ($this->offert) {
            $this->authorize('gerer', Carnet::class);
        }
        $this->validate([
            'venteClient' => ['required', Rule::exists('clients', 'id')],
            'venteType' => ['required', Rule::exists('carnets_types', 'id')->where('actif', true)],
        ], attributes: __('flex.fields'));

        try {
            $carnet = $flex->vendre(Client::query()->findOrFail((int) $this->venteClient), CarnetType::query()->findOrFail((int) $this->venteType), $this->activer, $this->offert);
        } catch (DomainException $e) {
            $this->addError('venteType', $e->getMessage());

            return;
        }

        $this->showVente = false;
        $this->onglet = 'carnets';
        unset($this->carnets, $this->clientsAvecCarnet);
        $carnet->load('facture:id,numero');
        $this->toast('success', __('flex.sold', ['carnet' => $carnet->nom]), $carnet->facture
            ? __('flex.sold_invoice', ['numero' => $carnet->facture->numero]).' '.($carnet->active_le ? __('flex.sold_active') : __('flex.sold_pending'))
            : __('flex.sold_free'));
    }

    public function activerMaintenant(int $id, CarnetsFlex $flex): void
    {
        $this->authorize('create', Carnet::class);
        $carnet = Carnet::query()->findOrFail($id);
        $flex->activer($carnet);
        unset($this->carnets, $this->clientsAvecCarnet, $this->detail);
        $this->toast('success', __('flex.activated', ['carnet' => $carnet->nom, 'date' => $carnet->expire_le?->format('d/m/Y')]));
    }

    // --- Détail et prolongation -----------------------------------------------------------------

    public function voir(int $id): void
    {
        $this->detailId = $id;
        unset($this->detail);
        $this->showDetail = true;
    }

    public function demanderProlongation(int $id): void
    {
        $carnet = Carnet::query()->findOrFail($id);
        $this->authorize('prolonger', $carnet);
        $this->resetErrorBag();
        $this->prolongationId = $id;
        $this->jusquAu = ($carnet->expire_le ?? CarbonImmutable::today())->addMonthNoOverflow()->toDateString();
        $this->showProlongation = true;
    }

    public function prolonger(CarnetsFlex $flex): void
    {
        $carnet = Carnet::query()->findOrFail($this->prolongationId);
        $this->authorize('prolonger', $carnet);
        $this->validate(['jusquAu' => ['required', 'date']], attributes: __('flex.fields'));
        try {
            $flex->prolonger($carnet, CarbonImmutable::parse($this->jusquAu));
        } catch (DomainException $e) {
            $this->addError('jusquAu', $e->getMessage());

            return;
        }
        $this->showProlongation = false;
        unset($this->carnets, $this->detail);
        $this->toast('success', __('flex.extended', ['carnet' => $carnet->nom, 'date' => CarbonImmutable::parse($this->jusquAu)->format('d/m/Y')]));
    }

    // --- Modèles -------------------------------------------------------------------------------

    public function nouveauType(): void
    {
        $this->authorize('gerer', Carnet::class);
        $this->resetErrorBag();
        $this->typeId = null;
        $this->nom = '';
        $this->journees = '10';
        $this->demiJourneesSalle = '0';
        $this->prix = '';
        $this->validiteMois = '3';
        $this->actif = true;
        $this->showType = true;
    }

    public function modifierType(int $id): void
    {
        $this->authorize('gerer', Carnet::class);
        $t = CarnetType::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->typeId = $t->id;
        $this->nom = $t->nom;
        $this->journees = (string) $t->journees;
        $this->demiJourneesSalle = (string) $t->demi_journees_salle;
        $this->prix = $t->prix->toInput();
        $this->validiteMois = (string) $t->validite_mois;
        $this->actif = $t->actif;
        $this->showType = true;
    }

    public function enregistrerType(): void
    {
        $this->authorize('gerer', Carnet::class);
        $data = $this->validate([
            'nom' => ['required', 'string', 'max:80', Rule::unique('carnets_types', 'nom')->ignore($this->typeId)],
            'journees' => ['required', 'integer', 'min:1', 'max:365'],
            'demiJourneesSalle' => ['required', 'integer', 'min:0', 'max:200'],
            'prix' => ['required', new MoneyAmount(1, 100_000_000)],
            'validiteMois' => ['required', 'integer', 'min:1', 'max:24'],
            'actif' => ['boolean'],
        ], attributes: __('flex.type_fields'));

        $valeurs = [
            'nom' => trim($data['nom']),
            'journees' => (int) $data['journees'],
            'demi_journees_salle' => (int) $data['demiJourneesSalle'],
            'prix' => Money::parse($data['prix']),
            'validite_mois' => (int) $data['validiteMois'],
            'actif' => (bool) $data['actif'],
        ];
        $this->typeId
            ? CarnetType::query()->findOrFail($this->typeId)->update($valeurs)
            : CarnetType::query()->create($valeurs);

        $this->showType = false;
        unset($this->types, $this->catalogue);
        $this->toast('success', __('flex.type_saved', ['nom' => $valeurs['nom']]));
    }

    public function supprimerType(int $id): void
    {
        $this->authorize('gerer', Carnet::class);
        $t = CarnetType::query()->withCount('carnets')->findOrFail($id);
        if ($t->carnets_count > 0) {
            $this->toast('error', __('flex.errors.type_used', ['nom' => $t->nom]));

            return;
        }
        $t->delete();
        unset($this->types, $this->catalogue);
        $this->toast('success', __('flex.type_deleted', ['nom' => $t->nom]));
    }

    public function apercuPrixType(): ?Money
    {
        return Money::tryParse($this->prix);
    }

    public function render(CarnetsFlex $flex): View
    {
        $user = auth()->user();
        $today = CarbonImmutable::today();
        $date = $this->dateDuJour();

        $passages = $this->passages();

        return view('livewire.flex.flex-index', [
            'date' => $date,
            'canPointer' => $user->can('pointer', Carnet::class),
            'canVendre' => $user->can('create', Carnet::class),
            'canGerer' => $user->can('gerer', Carnet::class),
            'stats' => [
                'presents' => $passages->whereNotNull('arrive_a')->count(),
                'reserves' => $passages->whereNull('arrive_a')->count(),
                'libres' => $flex->placesLibres($date),
                'actifs' => Carnet::query()->valablesLe($today)->count(),
            ],
            'typeVendu' => $this->catalogue()->firstWhere('id', (int) $this->venteType),
        ])->title(__('flex.title'));
    }
}
