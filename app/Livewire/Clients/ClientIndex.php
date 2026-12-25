<?php

namespace App\Livewire\Clients;

use App\Actions\Clients\CreerClient;
use App\Actions\Facturation\FacturerAbonnements;
use App\Exceptions\BureauIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithSorting;
use App\Livewire\Forms\ClientForm;
use App\Livewire\Forms\ContratForm;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\Prospect;
use App\Services\ComptesClients;
use App\Services\Prospects;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read Collection<int, Formule> $formules
 * @property-read list<string> $moisContrat
 */
#[Title('Clients')]
class ClientIndex extends Component
{
    use Toasts, WithPagination, WithSorting;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $formule = '';

    /** en_cours, a_renouveler, expire */
    #[Url(except: '')]
    public string $etat = '';

    public ClientForm $form;

    public ContratForm $contrat;

    /** Facturer à la création : du premier mois du contrat jusqu'à ce mois. */
    public bool $facturerMaintenant = false;

    public string $facturerJusqua = '';

    public bool $showDrawer = false;

    /** Conversion d'un prospect : la fiche est préremplie et le prospect passe « Gagné ». */
    #[Locked]
    public ?int $prospectId = null;

    /** @var list<string> */
    protected array $sortable = ['raison_sociale', 'compte_comptable', 'created_at'];

    public function mount(): void
    {
        $this->authorize('viewAny', Client::class);
        $this->sortField = 'raison_sociale';

        // Depuis la fiche d'un prospect : /clients?prospect=ID ouvre la création préremplie.
        if (request()->filled('prospect') && auth()->user()->can('create', Client::class)) {
            $prospect = Prospect::query()->whereIn('etape', Prospect::OUVERTES)->whereNull('client_id')->find(request()->integer('prospect'));
            if ($prospect !== null) {
                $this->create(app(ComptesClients::class));
                $this->preremplir($prospect);
            }
        }
    }

    private function preremplir(Prospect $prospect): void
    {
        $this->prospectId = $prospect->id;
        $this->form->raison_sociale = (string) ($prospect->societe ?: $prospect->nom);
        $this->form->contact = $prospect->societe ? $prospect->nom : '';
        $this->form->personne = $prospect->societe ? 'morale' : 'physique';
        $this->form->email = (string) $prospect->email;
        $this->form->telephone = (string) $prospect->telephone;
        $this->form->notes = (string) $prospect->besoin;
        // Formule et période : celles du dernier devis, sinon celles souhaitées par le prospect.
        $devis = $prospect->devis()->first();
        $formule = $devis !== null ? $devis->formule_id : $prospect->formule_id;
        if ($formule !== null) {
            $this->contrat->formule_id = (string) $formule;
        }
        $debut = $devis !== null ? $devis->periode_du : $prospect->date_souhaitee;
        if ($debut !== null && ! $debut->isPast()) {
            $this->contrat->date_debut = $debut->toDateString();
            $this->contrat->date_fin = $devis !== null ? $devis->periode_au->toDateString() : $debut->addMonthsNoOverflow(12)->subDay()->toDateString();
        }
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'formule', 'etat'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Client>
     */
    #[Computed]
    public function clients(): LengthAwarePaginator
    {
        $today = today()->toDateString();
        $alerte = today()->addDays((int) config('citywork.alerte_renouvellement_jours'))->toDateString();

        return Client::query()
            ->with(['contratCourant.formule', 'contratCourant.bureau:id,intitule'])
            ->withCount(['courriers as courriers_a_remettre_count' => fn ($q) => $q->where('statut', 'recu')])
            ->search($this->search)
            ->when($this->formule !== '', fn (Builder $q) => $q->whereHas('contratCourant', fn ($c) => $c->where('formule_id', (int) $this->formule)))
            ->when($this->etat === 'en_cours', fn (Builder $q) => $q->whereHas('contratCourant', fn ($c) => $c->whereDate('date_fin', '>=', $today)))
            ->when($this->etat === 'a_renouveler', fn (Builder $q) => $q->whereHas('contratCourant', fn ($c) => $c->whereDate('date_fin', '>=', $today)->whereDate('date_fin', '<=', $alerte)))
            ->when($this->etat === 'expire', fn (Builder $q) => $q->whereHas('contratCourant', fn ($c) => $c->whereDate('date_fin', '<', $today)))
            ->orderBy($this->sortColumn(), $this->sortDir())
            ->paginate(15);
    }

    /**
     * @return Collection<int, Formule>
     */
    #[Computed]
    public function formules(): Collection
    {
        return Formule::query()->orderBy('nom')->get();
    }

    /**
     * @return Collection<int, Bureau>
     */
    #[Computed]
    public function bureauxLibres(): Collection
    {
        return $this->contrat->bureauxLibres();
    }

    public function create(ComptesClients $comptes): void
    {
        $this->authorize('create', Client::class);
        $this->prospectId = null;
        $this->form->blank($comptes->suivant());
        $this->contrat->blank();
        $this->contrat->formule_id = (string) ($this->formules->first()->id ?? '');
        $this->facturerMaintenant = false;
        $this->facturerJusqua = '';
        $this->showDrawer = true;
    }

    public function updatedContratDateDebut(): void
    {
        unset($this->bureauxLibres);
    }

    /**
     * Un contrat avec bureau est facturé dès la création (case cochée d'office, décochable).
     */
    public function updatedContratBureauId(): void
    {
        $this->facturerMaintenant = $this->contrat->bureau_id !== '';
    }

    public function updatedContratDateFin(): void
    {
        unset($this->bureauxLibres);
    }

    /**
     * Mois du contrat saisi (pour « Facturer maintenant »).
     *
     * @return list<string>
     */
    #[Computed]
    public function moisContrat(): array
    {
        if (! $this->contrat->periodeValide()) {
            return [];
        }

        return FacturerAbonnements::moisEntre(CarbonImmutable::parse($this->contrat->date_debut), CarbonImmutable::parse($this->contrat->date_fin));
    }

    public function save(CreerClient $creer, FacturerAbonnements $facturation): void
    {
        $this->authorize('create', Client::class);
        $this->form->validate();
        $this->contrat->validerTout();

        $facturer = $this->facturerMaintenant && auth()->user()->can('create', Facture::class);
        $mois = $this->moisContrat;
        $jusqua = in_array($this->facturerJusqua, $mois, true) ? $this->facturerJusqua : ($mois[0] ?? '');
        $piece = null;

        try {
            $client = DB::transaction(function () use ($creer, $facturation, $facturer, $mois, $jusqua, &$piece) {
                $client = $creer->handle($this->form->payload(), $this->contrat->payload());
                if ($this->prospectId !== null) {
                    app(Prospects::class)->convertir(Prospect::query()->lockForUpdate()->findOrFail($this->prospectId), $client);
                }
                if ($facturer && $jusqua !== '') {
                    $contrat = $client->contrats()->with('formule')->latest('id')->firstOrFail();
                    $piece = $facturation->facturerPeriode($contrat, CarbonImmutable::parse($mois[0].'-01'), CarbonImmutable::parse($jusqua.'-01'));
                }

                return $client;
            });
        } catch (BureauIndisponible $e) {
            unset($this->bureauxLibres);
            $this->addError('contrat.bureau_id', $e->getMessage());

            return;
        } catch (DomainException $e) {
            $this->addError('facturerJusqua', $e->getMessage());

            return;
        }

        $this->showDrawer = false;
        $message = __('clients.created_text', ['compte' => $client->compte_comptable]);
        if ($piece) {
            $message .= ' '.__('factures.avance.billed_now', ['numero' => $piece->numero]);
        }
        session()->flash('toast', ['type' => 'success', 'title' => __('clients.created'), 'message' => $message]);
        $this->redirectRoute('clients.show', $client, navigate: false);
    }

    public function render(): View
    {
        return view('livewire.clients.client-index', [
            'canManage' => auth()->user()->can('create', Client::class),
            'canBill' => auth()->user()->can('create', Facture::class),
        ]);
    }
}
