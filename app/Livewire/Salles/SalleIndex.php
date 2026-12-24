<?php

namespace App\Livewire\Salles;

use App\Enums\Creneau;
use App\Enums\Permission;
use App\Exceptions\PeriodeIndisponible;
use App\Exceptions\SalleIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\ReservationSalle;
use App\Models\Salle;
use App\Rules\MoneyAmount;
use App\Services\Annulation\DevisAnnulation;
use App\Services\Annulations;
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
 * @property-read ReservationSalle|null $aAnnuler
 * @property-read DevisAnnulation|null $devisAnnulation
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

    /** Réservation du … au … (sinon un seul jour). */
    public bool $periode = false;

    public string $date_fin = '';

    public bool $weekEnd = false;

    /** Émettre la pièce dès la réservation (réservation future comprise) ; cochée par défaut. */
    public bool $facturerMaintenant = true;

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

    /** Période : « periode » (tous les jours non facturés) ou l'id d'un seul jour. */
    public string $annulerQuoi = 'periode';

    /** Annulation : frais retenus (sinon offerts) et leur montant HT. */
    public bool $avecFrais = false;

    public string $fraisMontant = '';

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
        $this->reset(['client_id', 'passager', 'nouveau', 'objet', 'participants', 'periode', 'weekEnd', 'facturerMaintenant']);
        $actives = $this->salles->where('active', true);
        $premiere = $actives->first();
        $this->salle_id = (string) ($salleId ?? ($premiere !== null ? $premiere->id : ''));
        $this->date = $date ?? CarbonImmutable::today()->addDay()->toDateString();
        $this->creneau = $creneau && Creneau::tryFrom($creneau) ? $creneau : Creneau::Matin->value;
        $this->date_fin = $this->date;
        $this->showDrawer = true;
    }

    public function updatedDate(): void
    {
        // La fin suit le début tant qu'elle lui serait antérieure.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) && ($this->date_fin === '' || $this->date_fin < $this->date)) {
            $this->date_fin = $this->date;
        }
    }

    /**
     * Jours de la période saisie dans le tiroir (null si les dates sont invalides).
     *
     * @return list<CarbonImmutable>|null
     */
    private function joursSaisis(): ?array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) || strtotime($this->date) === false) {
            return null;
        }
        $du = CarbonImmutable::parse($this->date);
        if (! $this->periode) {
            return [$du];
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date_fin) || strtotime($this->date_fin) === false) {
            return null;
        }
        $au = CarbonImmutable::parse($this->date_fin);
        if ($au->lessThan($du) || $du->diffInDays($au) + 1 > (int) config('citywork.salles.periode_max_jours')) {
            return null;
        }

        return app(SallesReunion::class)->joursPeriode($du, $au, $this->weekEnd);
    }

    /**
     * Aperçu du tarif (prix, demi-journées incluses, montant) et, pour une période, nombre
     * de jours et jours déjà pris.
     *
     * @return array{prix: Money, incluses: int, montant: Money, forfait: array{incluses: int, utilisees: int, restantes: int}, jours: int, conflits: list<ReservationSalle>}|null
     */
    public function apercu(): ?array
    {
        $salle = $this->salles->firstWhere('id', (int) $this->salle_id);
        $creneau = Creneau::tryFrom($this->creneau);
        $jours = $this->joursSaisis();
        if (! $salle || ! $creneau || $jours === null || $jours === []) {
            return null;
        }
        $service = app(SallesReunion::class);
        $client = ! $this->passager && $this->client_id !== '' ? Client::query()->find((int) $this->client_id) : null;
        $conflits = $this->periode ? $service->conflitsPeriode($salle->id, $jours, $creneau) : [];
        if (! $client) {
            $prix = Money::ofMillimes($salle->tarif($creneau)->millimes * count($jours));

            return ['prix' => $prix, 'incluses' => 0, 'montant' => $prix, 'forfait' => ['incluses' => 0, 'utilisees' => 0, 'restantes' => 0], 'jours' => count($jours), 'conflits' => $conflits];
        }
        $tarif = $service->tarifPeriode($salle, $client, $jours, $creneau);

        return [
            'prix' => $tarif['prix'], 'incluses' => $tarif['incluses'], 'montant' => $tarif['montant'],
            'forfait' => $service->forfait($client, $jours[0]), 'jours' => count($jours), 'conflits' => $conflits,
        ];
    }

    public function reserver(SallesReunion $service, ComptesClients $comptes): void
    {
        $this->authorize('create', ReservationSalle::class);
        $this->validate([
            'salle_id' => ['required', Rule::exists('salles', 'id')->where('active', true)],
            'date' => ['required', 'date_format:Y-m-d'],
            'creneau' => ['required', Rule::enum(Creneau::class)],
            'date_fin' => [Rule::requiredIf($this->periode), 'nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'client_id' => [Rule::requiredIf(! $this->passager), 'nullable', 'exists:clients,id'],
            'nouveau.raison_sociale' => [Rule::requiredIf($this->passager), 'nullable', 'string', 'max:150'],
            'nouveau.telephone' => [Rule::requiredIf($this->passager), 'nullable', 'string', 'max:30'],
            'nouveau.email' => ['nullable', 'email', 'max:150'],
            'nouveau.identifiant_fiscal' => ['nullable', 'string', 'max:30'],
            'objet' => ['nullable', 'string', 'max:160'],
            'participants' => ['nullable', 'integer', 'min:1', 'max:500'],
        ], [], [
            'salle_id' => __('salles.fields.salle'), 'date' => $this->periode ? __('salles.date_from') : __('salles.fields.date'),
            'date_fin' => __('salles.date_to'), 'creneau' => __('salles.fields.creneau'),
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

                $details = [
                    'objet' => filled($this->objet) ? trim($this->objet) : null,
                    'participants' => filled($this->participants) ? (int) $this->participants : null,
                ];

                return $this->periode
                    ? $service->reserverPeriode($salle, $client, CarbonImmutable::parse($this->date), CarbonImmutable::parse($this->date_fin), Creneau::from($this->creneau), $this->weekEnd, $details)
                    : collect([$service->reserver($salle, $client, CarbonImmutable::parse($this->date), Creneau::from($this->creneau), $details)]);
            });
        } catch (PeriodeIndisponible $e) {
            $this->addError('date_fin', $e->getMessage());

            return;
        } catch (SalleIndisponible|DomainException $e) {
            $this->addError($this->periode ? 'date_fin' : 'creneau', $e->getMessage());

            return;
        }

        $piece = null;
        // Le premier jour payant porte la facturation de toute la période.
        $premiere = $resa->first(fn (ReservationSalle $r) => $r->estAFacturer());
        if ($this->facturerMaintenant && $premiere && auth()->user()->can('facturer', $premiere)) {
            try {
                $piece = $service->facturer($premiere);
            } catch (DomainException $e) {
                $this->toast('error', __('salles.invoice'), $e->getMessage());
            }
        }

        $this->showDrawer = false;
        $this->semaine = $this->lundi($this->date)->toDateString();
        unset($this->clients);
        $premier = $resa->first();
        $total = Money::ofMillimes((int) $resa->sum(fn (ReservationSalle $r) => $r->montant_ht->millimes));
        $montant = $total->isZero() ? __('salles.included') : $total->format().' HT';
        $texte = $resa->count() > 1
            ? __('salles.booked_period_text', [
                'salle' => $salle->nom, 'du' => Fmt::date($premier->date), 'au' => Fmt::date($resa->last()->date),
                'creneau' => mb_strtolower($premier->creneau->label()), 'jours' => trans_choice('salles.days', $resa->count(), ['count' => $resa->count()]), 'montant' => $montant,
            ])
            : __('salles.booked_text', ['salle' => $salle->nom, 'date' => Fmt::date($premier->date), 'creneau' => mb_strtolower($premier->creneau->label()), 'montant' => $montant]);
        if ($piece) {
            $texte .= ' '.__('salles.invoiced', ['titre' => $piece->titre()]);
        }
        $this->toast('success', __('salles.booked'), $texte);
    }

    // ----- Annulation et facturation -----

    public function confirmerAnnulation(int $id): void
    {
        $this->annulerId = $id;
        $this->annulerQuoi = 'periode';
        unset($this->aAnnuler, $this->devisAnnulation);
        $this->proposerFrais();
        $this->showAnnuler = true;
    }

    public function updatedAnnulerQuoi(): void
    {
        unset($this->devisAnnulation);
        $this->proposerFrais();
    }

    /** Frais proposés par la règle (préavis), modifiables par l'accueil. */
    private function proposerFrais(): void
    {
        $devis = $this->devisAnnulation;
        $this->avecFrais = $devis !== null && ! $devis->frais->isZero();
        $this->fraisMontant = $devis !== null ? $devis->frais->toInput() : '';
        $this->resetErrorBag('fraisMontant');
    }

    #[Computed]
    public function aAnnuler(): ?ReservationSalle
    {
        return $this->annulerId ? ReservationSalle::query()->with(['salle', 'client', 'jours'])->find($this->annulerId) : null;
    }

    /**
     * Jours visés par l'annulation : toute la période (jours encore annulables) ou un seul jour.
     *
     * @return \Illuminate\Support\Collection<int, ReservationSalle>
     */
    private function joursAAnnuler(ReservationSalle $r): \Illuminate\Support\Collection
    {
        if (! $r->estPeriode()) {
            return collect([$r]);
        }
        if ($this->annulerQuoi === 'periode') {
            return $r->jours->filter(fn (ReservationSalle $j) => auth()->user()?->can('annuler', $j))->values()->toBase();
        }

        return $r->jours->where('id', (int) $this->annulerQuoi)->values()->toBase();
    }

    #[Computed]
    public function devisAnnulation(): ?DevisAnnulation
    {
        $r = $this->aAnnuler;

        return $r ? app(Annulations::class)->devisSalle($this->joursAAnnuler($r)) : null;
    }

    public function annuler(Annulations $annulations): void
    {
        $r = ReservationSalle::query()->with('jours')->findOrFail((int) $this->annulerId);
        $jours = $this->joursAAnnuler($r);
        abort_if($jours->isEmpty(), 404);
        $jours->each(fn (ReservationSalle $j) => $this->authorize('annuler', $j));

        $devis = $annulations->devisSalle($jours);
        if ($devis->pieces->isNotEmpty() && ! auth()->user()->can(Permission::FacturesAnnuler->value)) {
            $this->toast('error', __('salles.errors.title'), __('annulations.need_cancel_right'));

            return;
        }
        $frais = Money::zero();
        if ($this->avecFrais) {
            $this->validate(['fraisMontant' => ['required', new MoneyAmount(0, 100_000_000)]], [], ['fraisMontant' => __('annulations.fees_amount')]);
            $frais = Money::parse($this->fraisMontant);
        }

        try {
            $annulation = $annulations->annulerSalle($jours, $frais);
        } catch (DomainException $e) {
            $this->toast('error', __('salles.errors.title'), $e->getMessage());

            return;
        }

        $this->showAnnuler = false;
        unset($this->aAnnuler, $this->devisAnnulation);
        $this->toast('success', __('annulations.done'), $annulation->resume());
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
        $this->toast('success', __('salles.invoiced', ['titre' => $facture->titre()]), $facture->net->format());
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
     * Une ligne par réservation : un jour isolé, ou le premier jour (selon le filtre) d'une
     * période, avec tous ses jours chargés.
     *
     * @return LengthAwarePaginator<int, ReservationSalle>
     */
    #[Computed]
    public function reservations(): LengthAwarePaginator
    {
        $today = CarbonImmutable::today()->toDateString();
        $filtrees = ReservationSalle::query()
            ->when($this->search !== '', fn (Builder $q) => $q->whereHas('client', fn (Builder $c) => $c->search($this->search)))
            ->when($this->filtre === 'a_venir', fn (Builder $q) => $q->confirmees()->whereDate('date', '>=', $today))
            ->when($this->filtre === 'a_facturer', fn (Builder $q) => $q->aFacturer())
            ->when($this->filtre === 'passees', fn (Builder $q) => $q->confirmees()->whereDate('date', '<', $today))
            ->when($this->filtre === 'annulees', fn (Builder $q) => $q->whereNotNull('annulee_le'))
            ->selectRaw('MIN(id)')->groupByRaw('COALESCE(groupe, CAST(id AS CHAR))');

        return ReservationSalle::query()
            ->with(['salle:id,nom', 'client:id,raison_sociale,passager', 'facture:id,numero,nature,statut', 'jours.facture:id,numero,nature,statut'])
            ->whereIn('id', $filtrees)
            ->when(in_array($this->filtre, ['a_venir', 'a_facturer'], true), fn (Builder $q) => $q->orderBy('date')->orderBy('creneau'))
            ->when(! in_array($this->filtre, ['a_venir', 'a_facturer'], true), fn (Builder $q) => $q->orderByDesc('date'))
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
                // Une période compte pour une réservation.
                'a_facturer' => (int) (clone $aFacturer)->selectRaw('COUNT(DISTINCT COALESCE(groupe, CAST(id AS CHAR))) as n')->value('n'),
                'a_facturer_montant' => Money::ofMillimes((int) (clone $aFacturer)->sum('montant_ht')),
            ],
            'apercu' => $this->showDrawer ? $this->apercu() : null,
            'peutReserver' => $user?->can('create', ReservationSalle::class) ?? false,
            'peutGererSalles' => $user?->can('create', Salle::class) ?? false,
            'peutFacturer' => $user?->can(Permission::FacturesGerer->value) ?? false,
        ]);
    }
}
