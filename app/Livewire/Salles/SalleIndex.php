<?php

namespace App\Livewire\Salles;

use App\Enums\Creneau;
use App\Enums\Permission;
use App\Exceptions\SalleIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\ReservationSalle;
use App\Models\Salle;
use App\Services\ComptesClients;
use App\Services\SallesReunion;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Salles de réunion : planning de la semaine par demi-journée, réservations (accueil ou
 * portail), client passager, tarif avec forfait inclus, annulation et facturation.
 *
 * @property-read Collection<int, Salle> $salles
 * @property-read Collection<int, Client> $clients
 */
#[Title('Salles de réunion')]
class SalleIndex extends Component
{
    use Toasts, WithPagination;

    public const FILTRES = ['a_venir', 'a_facturer', 'passees', 'annulees', 'toutes'];

    /** Lundi de la semaine affichée (AAAA-MM-JJ). */
    #[Url(as: 'semaine', except: '')]
    public string $semaine = '';

    #[Url(as: 'resa', except: 'a_venir')]
    public string $filtre = 'a_venir';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    // Tiroir de réservation
    public bool $showDrawer = false;

    public string $salle_id = '';

    public string $date = '';

    public string $creneau = 'matin';

    public string $client_id = '';

    public bool $passager = false;

    /** @var array{raison_sociale: string, telephone: string, email: string, identifiant_fiscal: string} */
    public array $nouveau = ['raison_sociale' => '', 'telephone' => '', 'email' => '', 'identifiant_fiscal' => ''];

    public string $objet = '';

    public string $participants = '';

    // Gestion des salles
    public bool $showSalles = false;

    public ?int $editSalleId = null;

    /** @var array{nom: string, capacite: string, equipements: string, tarif_demi_journee: string, tarif_journee: string, active: bool} */
    public array $salleForm = ['nom' => '', 'capacite' => '6', 'equipements' => '', 'tarif_demi_journee' => '', 'tarif_journee' => '', 'active' => true];

    // Annulation
    public ?int $annulerId = null;

    public bool $showAnnuler = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Salle::class);
        $this->semaine = $this->lundi($this->semaine)->toDateString();
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['filtre', 'search'], true)) {
            $this->resetPage();
        }
    }

    private function lundi(string $date): CarbonImmutable
    {
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false ? CarbonImmutable::parse($date) : CarbonImmutable::today();

        return $d->startOfWeek(CarbonImmutable::MONDAY);
    }

    public function semaineSuivante(int $pas): void
    {
        $this->semaine = $pas === 0 ? $this->lundi('')->toDateString() : $this->lundi($this->semaine)->addWeeks($pas)->toDateString();
    }

    /**
     * @return Collection<int, Salle>
     */
    #[Computed]
    public function salles(): Collection
    {
        return Salle::query()->orderByDesc('active')->orderBy('nom')->get();
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale', 'passager']);
    }

    // ----- Réservation -----

    public function nouvelle(?int $salleId = null, ?string $date = null, ?string $creneau = null): void
    {
        $this->authorize('create', ReservationSalle::class);
        $this->resetValidation();
        $this->reset(['client_id', 'passager', 'nouveau', 'objet', 'participants']);
        $actives = $this->salles->where('active', true);
        $premiere = $actives->first();
        $this->salle_id = (string) ($salleId ?? ($premiere !== null ? $premiere->id : ''));
        $this->date = $date ?? CarbonImmutable::today()->addDay()->toDateString();
        $this->creneau = $creneau && Creneau::tryFrom($creneau) ? $creneau : Creneau::Matin->value;
        $this->showDrawer = true;
    }

    /**
     * Aperçu du tarif (prix, demi-journées incluses, montant) pour le tiroir.
     *
     * @return array{prix: Money, incluses: int, montant: Money, forfait: array{incluses: int, utilisees: int, restantes: int}}|null
     */
    public function apercu(): ?array
    {
        $salle = $this->salles->firstWhere('id', (int) $this->salle_id);
        $creneau = Creneau::tryFrom($this->creneau);
        if (! $salle || ! $creneau || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date)) {
            return null;
        }
        $date = CarbonImmutable::parse($this->date);
        $client = ! $this->passager && $this->client_id !== '' ? Client::query()->find((int) $this->client_id) : null;
        if (! $client) {
            return ['prix' => $salle->tarif($creneau), 'incluses' => 0, 'montant' => $salle->tarif($creneau), 'forfait' => ['incluses' => 0, 'utilisees' => 0, 'restantes' => 0]];
        }
        $service = app(SallesReunion::class);

        return $service->tarif($salle, $client, $date, $creneau) + ['forfait' => $service->forfait($client, $date)];
    }

    public function reserver(SallesReunion $service, ComptesClients $comptes): void
    {
        $this->authorize('create', ReservationSalle::class);
        $this->validate([
            'salle_id' => ['required', Rule::exists('salles', 'id')->where('active', true)],
            'date' => ['required', 'date_format:Y-m-d'],
            'creneau' => ['required', Rule::enum(Creneau::class)],
            'client_id' => [Rule::requiredIf(! $this->passager), 'nullable', 'exists:clients,id'],
            'nouveau.raison_sociale' => [Rule::requiredIf($this->passager), 'nullable', 'string', 'max:150'],
            'nouveau.telephone' => [Rule::requiredIf($this->passager), 'nullable', 'string', 'max:30'],
            'nouveau.email' => ['nullable', 'email', 'max:150'],
            'nouveau.identifiant_fiscal' => ['nullable', 'string', 'max:30'],
            'objet' => ['nullable', 'string', 'max:160'],
            'participants' => ['nullable', 'integer', 'min:1', 'max:500'],
        ], [], [
            'salle_id' => __('salles.fields.salle'), 'date' => __('salles.fields.date'), 'creneau' => __('salles.fields.creneau'),
            'client_id' => __('salles.fields.client'), 'nouveau.raison_sociale' => __('salles.fields.raison_sociale'),
            'nouveau.telephone' => __('salles.fields.telephone'), 'nouveau.email' => __('salles.fields.email'),
            'nouveau.identifiant_fiscal' => __('salles.fields.identifiant_fiscal'), 'objet' => __('salles.fields.objet'),
            'participants' => __('salles.fields.participants'),
        ]);

        $salle = Salle::query()->findOrFail((int) $this->salle_id);
        try {
            $resa = DB::transaction(function () use ($service, $comptes, $salle) {
                $client = $this->passager
                    ? Client::query()->create([
                        'raison_sociale' => trim($this->nouveau['raison_sociale']),
                        'telephone' => trim($this->nouveau['telephone']),
                        'email' => filled($this->nouveau['email']) ? trim($this->nouveau['email']) : null,
                        'identifiant_fiscal' => filled($this->nouveau['identifiant_fiscal']) ? trim($this->nouveau['identifiant_fiscal']) : null,
                        'compte_comptable' => $comptes->suivant(),
                        'passager' => true,
                    ])
                    : Client::query()->findOrFail((int) $this->client_id);

                return $service->reserver($salle, $client, CarbonImmutable::parse($this->date), Creneau::from($this->creneau), [
                    'objet' => filled($this->objet) ? trim($this->objet) : null,
                    'participants' => filled($this->participants) ? (int) $this->participants : null,
                ]);
            });
        } catch (SalleIndisponible|DomainException $e) {
            $this->addError('creneau', $e->getMessage());

            return;
        }

        $this->showDrawer = false;
        $this->semaine = $this->lundi($this->date)->toDateString();
        unset($this->clients);
        $this->toast('success', __('salles.booked'), __('salles.booked_text', [
            'salle' => $salle->nom, 'date' => Fmt::date($resa->date), 'creneau' => mb_strtolower($resa->creneau->label()),
            'montant' => $resa->montant_ht->isZero() ? __('salles.included') : $resa->montant_ht->format().' HT',
        ]));
    }

    // ----- Annulation et facturation -----

    public function confirmerAnnulation(int $id): void
    {
        $this->annulerId = $id;
        $this->showAnnuler = true;
    }

    #[Computed]
    public function aAnnuler(): ?ReservationSalle
    {
        return $this->annulerId ? ReservationSalle::query()->with(['salle', 'client'])->find($this->annulerId) : null;
    }

    public function annuler(SallesReunion $service): void
    {
        $r = ReservationSalle::query()->findOrFail((int) $this->annulerId);
        $this->authorize('annuler', $r);
        $service->annuler($r);
        $this->showAnnuler = false;
        $this->toast('success', __('salles.cancelled'));
    }

    public function facturer(int $id, SallesReunion $service): void
    {
        $r = ReservationSalle::query()->findOrFail($id);
        $this->authorize('facturer', $r);
        try {
            $facture = $service->facturer($r);
        } catch (DomainException $e) {
            $this->toast('error', __('salles.errors.title'), $e->getMessage());

            return;
        }
        $this->toast('success', __('salles.invoiced', ['numero' => $facture->numero]), $facture->net->format());
    }

    public function facturerTout(SallesReunion $service): void
    {
        $this->authorize(Permission::FacturesGerer->value);
        $factures = $service->facturerTout(CarbonImmutable::today());
        $factures->isEmpty()
            ? $this->toast('info', __('salles.nothing_to_invoice'))
            : $this->toast('success', trans_choice('salles.invoiced_all', $factures->count(), ['count' => $factures->count()]));
    }

    // ----- Salles -----

    public function editerSalle(?int $id = null): void
    {
        $this->authorize($id ? 'update' : 'create', $id ? Salle::query()->findOrFail($id) : Salle::class);
        $this->resetValidation();
        $this->editSalleId = $id;
        $s = $id ? Salle::query()->findOrFail($id) : null;
        $this->salleForm = [
            'nom' => $s->nom ?? '',
            'capacite' => (string) ($s->capacite ?? 6),
            'equipements' => $s->equipements ?? '',
            'tarif_demi_journee' => $s ? $s->tarif_demi_journee->toInput() : '',
            'tarif_journee' => $s ? $s->tarif_journee->toInput() : '',
            'active' => $s->active ?? true,
        ];
        $this->showSalles = true;
    }

    public function enregistrerSalle(): void
    {
        $salle = $this->editSalleId ? Salle::query()->findOrFail($this->editSalleId) : null;
        $this->authorize($salle ? 'update' : 'create', $salle ?? Salle::class);
        $montant = ['required', 'regex:/^\d{1,7}([.,]\d{1,3})?$/'];
        $this->validate([
            'salleForm.nom' => ['required', 'string', 'max:80', Rule::unique('salles', 'nom')->ignore($this->editSalleId)],
            'salleForm.capacite' => ['required', 'integer', 'min:1', 'max:500'],
            'salleForm.equipements' => ['nullable', 'string', 'max:255'],
            'salleForm.tarif_demi_journee' => $montant,
            'salleForm.tarif_journee' => $montant,
        ], [], [
            'salleForm.nom' => __('salles.fields.nom'), 'salleForm.capacite' => __('salles.fields.capacite'),
            'salleForm.equipements' => __('salles.fields.equipements'), 'salleForm.tarif_demi_journee' => __('salles.fields.tarif_demi_journee'),
            'salleForm.tarif_journee' => __('salles.fields.tarif_journee'),
        ]);

        $valeurs = [
            'nom' => trim($this->salleForm['nom']),
            'capacite' => (int) $this->salleForm['capacite'],
            'equipements' => filled($this->salleForm['equipements']) ? trim($this->salleForm['equipements']) : null,
            'tarif_demi_journee' => Money::parse($this->salleForm['tarif_demi_journee']),
            'tarif_journee' => Money::parse($this->salleForm['tarif_journee']),
            'active' => (bool) $this->salleForm['active'],
        ];
        $salle ? $salle->update($valeurs) : Salle::query()->create($valeurs);
        unset($this->salles);
        $this->showSalles = false;
        $this->toast('success', __('salles.room_saved', ['nom' => $valeurs['nom']]));
    }

    public function supprimerSalle(int $id): void
    {
        $salle = Salle::query()->findOrFail($id);
        if (! auth()->user()?->can('delete', $salle)) {
            $this->toast('error', __('salles.errors.title'), __('salles.errors.room_used', ['nom' => $salle->nom]));

            return;
        }
        $salle->delete();
        unset($this->salles);
        $this->showSalles = false;
        $this->toast('success', __('salles.room_deleted', ['nom' => $salle->nom]));
    }

    // ----- Rendu -----

    /**
     * @return LengthAwarePaginator<int, ReservationSalle>
     */
    #[Computed]
    public function reservations(): LengthAwarePaginator
    {
        $today = CarbonImmutable::today()->toDateString();

        return ReservationSalle::query()->with(['salle:id,nom', 'client:id,raison_sociale,passager', 'facture:id,numero'])
            ->when($this->search !== '', fn (Builder $q) => $q->whereHas('client', fn (Builder $c) => $c->search($this->search)))
            ->when($this->filtre === 'a_venir', fn (Builder $q) => $q->confirmees()->whereDate('date', '>=', $today)->orderBy('date')->orderBy('creneau'))
            ->when($this->filtre === 'a_facturer', fn (Builder $q) => $q->aFacturer()->orderBy('date'))
            ->when($this->filtre === 'passees', fn (Builder $q) => $q->confirmees()->whereDate('date', '<', $today)->orderByDesc('date'))
            ->when($this->filtre === 'annulees', fn (Builder $q) => $q->whereNotNull('annulee_le')->orderByDesc('date'))
            ->when($this->filtre === 'toutes', fn (Builder $q) => $q->orderByDesc('date'))
            ->paginate(15);
    }

    public function render(SallesReunion $service): View
    {
        $lundi = $this->lundi($this->semaine);
        $jours = collect(range(0, 5))->map(fn (int $i) => $lundi->addDays($i));
        $user = auth()->user();
        $aFacturer = ReservationSalle::query()->aFacturer();

        return view('livewire.salles.salle-index', [
            'jours' => $jours,
            'planning' => $service->planning($jours->first(), $jours->last()),
            'aujourdhui' => CarbonImmutable::today(),
            'maintenant' => CarbonImmutable::now(),
            'stats' => [
                'aujourdhui' => ReservationSalle::query()->confirmees()->whereDate('date', CarbonImmutable::today()->toDateString())->count(),
                'semaine' => ReservationSalle::query()->confirmees()->whereBetween('date', [$jours->first()->toDateString(), $jours->last()->toDateString()])->get(['creneau'])->sum(fn ($r) => $r->creneau->demiJournees()),
                'capacite' => max(1, $this->salles->where('active', true)->count() * 12),
                'a_facturer' => (clone $aFacturer)->count(),
                'a_facturer_montant' => Money::ofMillimes((int) (clone $aFacturer)->sum('montant_ht')),
            ],
            'apercu' => $this->showDrawer ? $this->apercu() : null,
            'peutReserver' => $user?->can('create', ReservationSalle::class) ?? false,
            'peutGererSalles' => $user?->can('create', Salle::class) ?? false,
            'peutFacturer' => $user?->can(Permission::FacturesGerer->value) ?? false,
        ]);
    }
}
