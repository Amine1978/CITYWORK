<?php

namespace App\Livewire\Bureaux;

use App\Enums\Permission;
use App\Exceptions\BureauIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Forms\ReservationForm;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Facture;
use App\Models\FactureMois;
use App\Models\Occupation;
use App\Rules\MoneyAmount;
use App\Services\Annulation\DevisAnnulation;
use App\Services\Annulations;
use App\Services\Reservations;
use App\Support\Fmt;
use App\Support\Money;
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

/**
 * @property-read Collection<int, Bureau> $bureaux
 * @property-read array{total: int, occupes: int, vides: int, taux: int} $stats
 * @property-read LengthAwarePaginator<int, Occupation> $reservations
 * @property-read Occupation|null $annulationBureau
 * @property-read DevisAnnulation|null $devisAnnulationBureau
 */
#[Title('Bureaux')]
class BureauIndex extends Component
{
    use Toasts, WithPagination;

    public const VUES = ['plan', 'frise', 'reservations'];

    public const FILTRES = ['en_cours', 'a_venir', 'terminees', 'toutes'];

    /** Date de la situation (plan et indicateurs). */
    #[Url(as: 'au', except: '')]
    public string $date = '';

    #[Url(except: 'plan')]
    public string $vue = 'plan';

    /** Mois affiché sur la frise (AAAA-MM). */
    #[Url(except: '')]
    public string $mois = '';

    #[Url(as: 'resa', except: 'en_cours')]
    public string $filtre = 'en_cours';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ReservationForm $resa;

    public bool $showResaDrawer = false;

    public bool $showBureauxDrawer = false;

    public string $nouveauBureau = '';

    /** @var array<int, string> */
    public array $intitules = [];

    public ?int $liberatingId = null;

    public bool $showLiberateModal = false;

    /** Annulation d'une réservation à venir, avec ou sans frais. */
    public ?int $annulerBureauId = null;

    public bool $showAnnulerBureau = false;

    public bool $avecFrais = false;

    public string $fraisMontant = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Bureau::class);
        $this->normaliser();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['date', 'mois', 'vue', 'filtre'], true)) {
            $this->normaliser();
        }
        if (in_array($property, ['filtre', 'search'], true)) {
            $this->resetPage();
        }
    }

    private function normaliser(): void
    {
        if ($this->date !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date)) {
            $this->date = '';
        }
        if ($this->mois !== '' && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->mois)) {
            $this->mois = '';
        }
        if (! in_array($this->vue, self::VUES, true)) {
            $this->vue = 'plan';
        }
        if (! in_array($this->filtre, self::FILTRES, true)) {
            $this->filtre = 'en_cours';
        }
    }

    public function situation(): CarbonImmutable
    {
        try {
            return $this->date !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $this->date) ?: CarbonImmutable::today() : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }

    public function moisFrise(): CarbonImmutable
    {
        try {
            return $this->mois !== '' ? (CarbonImmutable::createFromFormat('!Y-m', $this->mois) ?: CarbonImmutable::today())->startOfMonth() : CarbonImmutable::today()->startOfMonth();
        } catch (\Throwable) {
            return CarbonImmutable::today()->startOfMonth();
        }
    }

    public function decalerMois(int $delta): void
    {
        $this->mois = $this->moisFrise()->addMonthsNoOverflow($delta)->format('Y-m');
    }

    /**
     * Bureaux avec leurs réservations en cours ou à venir à la date de situation.
     *
     * @return Collection<int, Bureau>
     */
    #[Computed]
    public function bureaux(): Collection
    {
        $date = $this->situation()->toDateString();

        return Bureau::query()
            ->withCount('occupations')
            ->with(['occupations' => fn ($q) => $q->whereDate('au', '>=', $date)->orderBy('du')->with('client:id,raison_sociale')])
            ->ordered()
            ->get();
    }

    /**
     * @return array{total: int, occupes: int, vides: int, taux: int}
     */
    #[Computed]
    public function stats(): array
    {
        $date = $this->situation();
        $total = $this->bureaux->count();
        $occupes = $this->bureaux->filter(fn (Bureau $b) => $b->occupations->contains(fn (Occupation $o) => $o->couvre($date)))->count();

        return [
            'total' => $total,
            'occupes' => $occupes,
            'vides' => $total - $occupes,
            'taux' => $total > 0 ? (int) round($occupes * 100 / $total) : 0,
        ];
    }

    /**
     * Bureaux et réservations du mois pour la frise.
     *
     * @return Collection<int, Bureau>
     */
    #[Computed]
    public function frise(): Collection
    {
        $debut = $this->moisFrise();
        $fin = $debut->endOfMonth();

        return Bureau::query()
            ->with(['occupations' => fn ($q) => $q->chevauche($debut, $fin)->orderBy('du')->with('client:id,raison_sociale')])
            ->ordered()
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, Occupation>
     */
    #[Computed]
    public function reservations(): LengthAwarePaginator
    {
        $today = today()->toDateString();

        return Occupation::query()
            ->with(['client:id,raison_sociale', 'bureau:id,intitule'])
            ->when($this->filtre === 'en_cours', fn (Builder $q) => $q->whereDate('du', '<=', $today)->whereDate('au', '>=', $today))
            ->when($this->filtre === 'a_venir', fn (Builder $q) => $q->whereDate('du', '>', $today))
            ->when($this->filtre === 'terminees', fn (Builder $q) => $q->whereDate('au', '<', $today))
            ->when($this->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('client', fn ($c) => $c->search($this->search))
                ->orWhereHas('bureau', fn ($b) => $b->where('intitule', 'like', '%'.$this->search.'%'))))
            ->orderBy($this->filtre === 'terminees' ? 'au' : 'du', $this->filtre === 'terminees' ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate(15);
    }

    /**
     * Facturation des réservations sous contrat en cours ou à venir : pièce d'abonnement du mois
     * de référence (mois courant, ou premier mois pour une réservation à venir), par réservation.
     *
     * @return array<int, array{mois: string, piece: Facture|null}>
     */
    #[Computed]
    public function facturationReservations(): array
    {
        $today = CarbonImmutable::today();
        $cibles = [];
        foreach ($this->reservations->items() as $o) {
            if ($o->isContrat() && $o->au->gte($today)) {
                $cibles[$o->id] = ['client' => $o->client_id, 'mois' => ($o->du->gt($today) ? $o->du : $today)->format('Y-m')];
            }
        }
        if ($cibles === []) {
            return [];
        }

        $pieces = FactureMois::query()->with('facture:id,numero,nature,statut')
            ->whereIn('client_id', array_unique(array_column($cibles, 'client')))
            ->whereIn('mois_actif', array_unique(array_column($cibles, 'mois')))
            ->get()->keyBy(fn (FactureMois $m) => $m->client_id.'|'.$m->mois_actif);

        return array_map(fn (array $c) => ['mois' => $c['mois'], 'piece' => $pieces->get($c['client'].'|'.$c['mois'])?->facture], $cibles);
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale']);
    }

    // --- Réservations -------------------------------------------------------

    public function nouvelleReservation(?int $bureauId = null): void
    {
        $this->authorize('create', Bureau::class);
        $this->resa->blank($bureauId, $this->situation()->isFuture() ? $this->situation()->toDateString() : null);
        $this->showResaDrawer = true;
    }

    public function reserver(Reservations $reservations): void
    {
        $this->authorize('create', Bureau::class);
        $this->resa->validate();

        try {
            $occupation = $reservations->reserver(
                Bureau::query()->findOrFail((int) $this->resa->bureau_id),
                Client::query()->findOrFail((int) $this->resa->client_id),
                CarbonImmutable::parse($this->resa->du),
                CarbonImmutable::parse($this->resa->au),
            );
        } catch (BureauIndisponible $e) {
            $this->addError('resa.bureau_id', $e->getMessage());

            return;
        }

        $this->showResaDrawer = false;
        $this->rafraichir();
        $occupation->load(['bureau', 'client']);
        $this->toast('success', __('bureaux.reserved'), __('bureaux.reserved_text', [
            'bureau' => $occupation->bureau->intitule,
            'client' => $occupation->client->raison_sociale,
            'du' => Fmt::date($occupation->du),
            'au' => Fmt::date($occupation->au),
        ]));
    }

    public function confirmLiberer(int $id): void
    {
        $this->authorize('create', Bureau::class);
        $this->liberatingId = $id;
        $this->showLiberateModal = true;
    }

    #[Computed]
    public function liberating(): ?Occupation
    {
        return $this->liberatingId ? Occupation::query()->with(['client:id,raison_sociale', 'bureau:id,intitule'])->find($this->liberatingId) : null;
    }

    public function liberer(Reservations $reservations): void
    {
        $this->authorize('create', Bureau::class);
        $occupation = Occupation::query()->findOrFail($this->liberatingId);
        $resultat = $reservations->liberer($occupation);
        $this->showLiberateModal = false;
        $this->liberatingId = null;
        $this->rafraichir();
        $this->toast('success', __('bureaux.released'), $resultat ? __('bureaux.released_ended', ['date' => Fmt::date($resultat->au)]) : __('bureaux.released_deleted'));
    }

    // --- Annulation (réservation à venir) ------------------------------------

    public function confirmAnnulerBureau(int $id): void
    {
        $this->authorize('create', Bureau::class);
        $this->annulerBureauId = $id;
        unset($this->annulationBureau, $this->devisAnnulationBureau);
        $devis = $this->devisAnnulationBureau;
        $this->avecFrais = $devis !== null && ! $devis->frais->isZero();
        $this->fraisMontant = $devis !== null ? $devis->frais->toInput() : '';
        $this->resetErrorBag('fraisMontant');
        $this->showAnnulerBureau = true;
    }

    #[Computed]
    public function annulationBureau(): ?Occupation
    {
        return $this->annulerBureauId ? Occupation::query()->with(['client:id,raison_sociale', 'bureau:id,intitule', 'contrat.formule'])->find($this->annulerBureauId) : null;
    }

    #[Computed]
    public function devisAnnulationBureau(): ?DevisAnnulation
    {
        $o = $this->annulationBureau;

        return $o ? app(Annulations::class)->devisBureau($o) : null;
    }

    public function annulerBureau(Annulations $annulations): void
    {
        $this->authorize('create', Bureau::class);
        $o = Occupation::query()->findOrFail((int) $this->annulerBureauId);
        $devis = $annulations->devisBureau($o);
        if ($devis->pieces->isNotEmpty() && ! auth()->user()->can(Permission::FacturesAnnuler->value)) {
            $this->toast('error', __('annulations.title'), __('annulations.need_cancel_right'));

            return;
        }
        $frais = Money::zero();
        if ($this->avecFrais) {
            $this->validate(['fraisMontant' => ['required', new MoneyAmount(0, 100_000_000)]], [], ['fraisMontant' => __('annulations.fees_amount')]);
            $frais = Money::parse($this->fraisMontant);
        }
        try {
            $annulation = $annulations->annulerBureau($o, $frais);
        } catch (DomainException $e) {
            $this->toast('error', __('annulations.title'), $e->getMessage());

            return;
        }
        $this->showAnnulerBureau = false;
        $this->annulerBureauId = null;
        $this->rafraichir();
        $this->toast('success', __('annulations.done'), $annulation->resume());
    }

    // --- Gestion des bureaux ------------------------------------------------

    public function gererBureaux(): void
    {
        $this->authorize('create', Bureau::class);
        $this->intitules = Bureau::query()->ordered()->pluck('intitule', 'id')->all();
        $this->nouveauBureau = '';
        $this->resetErrorBag();
        $this->showBureauxDrawer = true;
    }

    public function ajouterBureau(): void
    {
        $this->authorize('create', Bureau::class);
        $this->nouveauBureau = trim($this->nouveauBureau);
        $this->validate(
            ['nouveauBureau' => ['required', 'string', 'max:60', Rule::unique('bureaux', 'intitule')]],
            [],
            ['nouveauBureau' => __('bureaux.fields.intitule')],
        );

        $bureau = Bureau::query()->create(['intitule' => $this->nouveauBureau]);
        $this->intitules[$bureau->id] = $bureau->intitule;
        $this->nouveauBureau = '';
        $this->rafraichir();
        $this->toast('success', __('bureaux.added', ['bureau' => $bureau->intitule]));
    }

    public function renommerBureau(int $id): void
    {
        $bureau = Bureau::query()->findOrFail($id);
        $this->authorize('update', $bureau);
        $this->intitules[$id] = trim((string) ($this->intitules[$id] ?? ''));
        $this->validate(
            ["intitules.{$id}" => ['required', 'string', 'max:60', Rule::unique('bureaux', 'intitule')->ignore($id)]],
            [],
            ["intitules.{$id}" => __('bureaux.fields.intitule')],
        );

        if ($bureau->intitule !== $this->intitules[$id]) {
            $bureau->update(['intitule' => $this->intitules[$id]]);
            $this->rafraichir();
            $this->toast('success', __('bureaux.renamed'));
        }
    }

    public function supprimerBureau(int $id): void
    {
        $bureau = Bureau::query()->withCount('occupations')->findOrFail($id);
        $this->authorize('delete', $bureau);

        if ($bureau->occupations_count > 0) {
            $this->toast('error', __('bureaux.errors.delete_title'), __('bureaux.errors.has_reservations'));

            return;
        }

        $bureau->delete();
        unset($this->intitules[$id]);
        $this->rafraichir();
        $this->toast('success', __('bureaux.deleted', ['bureau' => $bureau->intitule]));
    }

    private function rafraichir(): void
    {
        unset($this->bureaux, $this->stats, $this->frise, $this->reservations);
    }

    public function render(): View
    {
        return view('livewire.bureaux.bureau-index', [
            'canManage' => auth()->user()->can('create', Bureau::class),
            'situation' => $this->situation(),
        ]);
    }
}
