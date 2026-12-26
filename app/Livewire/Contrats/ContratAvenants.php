<?php

namespace App\Livewire\Contrats;

use App\Enums\StatutContrat;
use App\Livewire\Concerns\Toasts;
use App\Models\Avenant;
use App\Models\Bureau;
use App\Models\Contrat;
use App\Models\Formule;
use App\Models\Service;
use App\Models\SignatureContrat;
use App\Services\Avenants;
use App\Services\Reservations;
use App\Services\SignaturesContrats;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Avenants du client, sur sa fiche : préparation (tiroir), envoi pour signature électronique,
 * validation manuelle (avenant signé sur papier), annulation.
 */
class ContratAvenants extends Component
{
    use Toasts;

    #[Locked]
    public int $clientId;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $date_effet = '';

    public bool $change_prix = false;

    public string $prix = '';

    public ?int $formule_id = null;

    public bool $change_bureau = false;

    public ?int $bureau_id = null;

    public string $date_fin = '';

    public bool $change_services = false;

    /** @var list<array{service_id: int|null, designation: string, unite: string, quantite: int|string, prix: string}> */
    public array $services = [];

    public string $clause = '';

    public ?int $appliquerId = null;

    public bool $showAppliquer = false;

    public ?int $signatureAvenantId = null;

    public bool $showSignature = false;

    public string $signatureEmail = '';

    public function mount(int $clientId): void
    {
        $this->clientId = $clientId;
    }

    #[Computed]
    public function contrat(): ?Contrat
    {
        return Contrat::query()->with(['client', 'formule', 'bureau', 'services', 'occupation'])
            ->where('client_id', $this->clientId)->where('statut', StatutContrat::Actif->value)
            ->orderByDesc('date_debut')->first();
    }

    /**
     * @return Collection<int, Avenant>
     */
    #[Computed]
    public function avenants(): Collection
    {
        return Avenant::query()->with(['contrat:id,client_id,date_debut,date_fin', 'formule:id,nom', 'bureau:id,intitule', 'derniereSignature', 'contratResultant:id,date_debut,date_fin'])
            ->whereHas('contrat', fn ($q) => $q->where('client_id', $this->clientId))
            ->orderByDesc('id')->limit(30)->get();
    }

    /**
     * @return Collection<int, Formule>
     */
    #[Computed]
    public function formules(): Collection
    {
        return Formule::query()->orderBy('nom')->get(['id', 'nom', 'prix', 'periode', 'reserve_bureau']);
    }

    /**
     * Bureaux libres de la date d'effet à la fin, plus le bureau actuel.
     *
     * @return Collection<int, Bureau>
     */
    #[Computed]
    public function bureaux(): Collection
    {
        $contrat = $this->contrat();
        if ($contrat === null) {
            return new Collection;
        }
        $du = $this->dateOu($this->date_effet, $contrat->date_debut)->max($contrat->date_debut);
        $au = $this->dateOu($this->date_fin, $contrat->date_fin);
        if ($au->lessThan($du)) {
            $au = $du;
        }

        return app(Reservations::class)->libres($du, $au, $contrat->occupation?->id);
    }

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function catalogue(): Collection
    {
        return Service::query()->actifs()->orderBy('nom')->get(['id', 'nom', 'unite', 'prix_unitaire']);
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function avertissements(): array
    {
        $avenant = $this->appliquerId ? Avenant::query()->find($this->appliquerId) : null;

        return $avenant ? app(Avenants::class)->avertissements($avenant) : [];
    }

    public function nouveau(): void
    {
        $contrat = $this->contrat();
        abort_if($contrat === null, 404);
        $this->authorize('create', [Avenant::class, $contrat]);
        $this->resetErrorBag();
        $this->editingId = null;
        $effet = CarbonImmutable::today()->addMonthNoOverflow()->startOfMonth()->max($contrat->date_debut)->min($contrat->date_fin);
        $this->date_effet = $effet->toDateString();
        $this->change_prix = false;
        $this->prix = $contrat->prixMensuelEffectif()->toInput();
        $this->formule_id = $contrat->formule_id;
        $this->change_bureau = false;
        $this->bureau_id = $contrat->bureau_id;
        $this->date_fin = $contrat->date_fin->toDateString();
        $this->change_services = false;
        $this->services = $contrat->services->map(fn ($s) => [
            'service_id' => $s->service_id, 'designation' => $s->designation, 'unite' => (string) $s->unite,
            'quantite' => $s->quantite, 'prix' => $s->prix_unitaire->toInput(),
        ])->values()->all();
        $this->clause = '';
        unset($this->bureaux);
        $this->showForm = true;
    }

    public function modifier(int $id): void
    {
        $avenant = Avenant::query()->with('contrat')->findOrFail($id);
        $this->authorize('update', $avenant);
        $this->resetErrorBag();
        $contrat = $avenant->contrat;
        $this->editingId = $avenant->id;
        $this->date_effet = $avenant->date_effet->toDateString();
        $this->change_prix = $avenant->change_prix;
        $this->prix = $avenant->prix_mensuel?->toInput() ?? '';
        $this->formule_id = $avenant->formule_id ?? $contrat->formule_id;
        $this->change_bureau = $avenant->change_bureau;
        $this->bureau_id = $avenant->change_bureau ? $avenant->bureau_id : $contrat->bureau_id;
        $this->date_fin = ($avenant->date_fin ?? $contrat->date_fin)->toDateString();
        $this->change_services = $avenant->services !== null;
        $this->services = array_map(fn (array $s) => [
            'service_id' => $s['service_id'], 'designation' => $s['designation'], 'unite' => (string) $s['unite'],
            'quantite' => $s['quantite'], 'prix' => Money::ofMillimes($s['prix_unitaire'])->toInput(),
        ], $avenant->services ?? $avenant->avant['services']);
        $this->clause = (string) $avenant->clause;
        unset($this->bureaux);
        $this->showForm = true;
    }

    public function updatedDateEffet(): void
    {
        unset($this->bureaux);
    }

    public function updatedDateFin(): void
    {
        unset($this->bureaux);
    }

    /** Nouvelle formule : la redevance proposée devient son équivalent mensuel. */
    public function updatedFormuleId(): void
    {
        $formule = $this->formule_id ? Formule::query()->find($this->formule_id) : null;
        $contrat = $this->contrat();
        if ($formule !== null && $contrat !== null && $formule->id !== $contrat->formule_id && ! $this->change_prix) {
            $this->prix = $formule->equivalentMensuel()->toInput();
        }
    }

    public function ajouterService(): void
    {
        $this->change_services = true;
        $this->services[] = ['service_id' => null, 'designation' => '', 'unite' => '', 'quantite' => 1, 'prix' => ''];
    }

    public function retirerService(int $index): void
    {
        unset($this->services[$index]);
        $this->services = array_values($this->services);
        $this->change_services = true;
    }

    /** Service du catalogue choisi : désignation, unité et prix repris. */
    public function updatedServices(mixed $valeur, string $cle): void
    {
        $this->change_services = true;
        [$index, $champ] = array_pad(explode('.', $cle), 2, null);
        if ($champ !== 'service_id' || ! isset($this->services[(int) $index])) {
            return;
        }
        $service = $valeur ? Service::query()->find((int) $valeur) : null;
        if ($service !== null) {
            $this->services[(int) $index]['designation'] = $service->nom;
            $this->services[(int) $index]['unite'] = $service->unite;
            $this->services[(int) $index]['prix'] = $service->prix_unitaire->toInput();
        }
    }

    public function enregistrer(Avenants $service): void
    {
        $contrat = $this->contrat();
        abort_if($contrat === null, 404);
        $avenant = $this->editingId ? Avenant::query()->findOrFail($this->editingId) : null;
        $avenant ? $this->authorize('update', $avenant) : $this->authorize('create', [Avenant::class, $contrat]);

        $this->validate([
            'date_effet' => ['required', 'date'],
            'prix' => [Rule::requiredIf($this->change_prix), 'nullable', 'string', 'max:20', function ($attr, $v, $fail) {
                if ($this->change_prix && $v !== '' && Money::tryParse((string) $v) === null) {
                    $fail(__('avenants.errors.prix'));
                }
            }],
            'formule_id' => ['required', 'integer', 'exists:formules,id'],
            'bureau_id' => ['nullable', 'integer', 'exists:bureaux,id'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_effet'],
            'services' => ['array', 'max:12'],
            'services.*.service_id' => ['nullable', 'integer', 'exists:services,id'],
            'services.*.designation' => ['required', 'string', 'max:150'],
            'services.*.unite' => ['nullable', 'string', 'max:30'],
            'services.*.quantite' => ['required', 'integer', 'min:1', 'max:999'],
            'services.*.prix' => ['required', 'string', 'max:20', function ($attr, $v, $fail) {
                $m = Money::tryParse((string) $v);
                if ($m === null || ! $m->isPositive()) {
                    $fail(__('avenants.errors.prix'));
                }
            }],
            'clause' => ['nullable', 'string', 'max:3000'],
        ], [], [
            'date_effet' => __('avenants.fields.date_effet'), 'prix' => __('avenants.fields.prix'), 'formule_id' => __('avenants.fields.formule'),
            'bureau_id' => __('avenants.fields.bureau'), 'date_fin' => __('avenants.fields.date_fin'), 'clause' => __('avenants.fields.clause'),
            'services.*.designation' => __('avenants.fields.service'), 'services.*.quantite' => __('avenants.fields.quantite'), 'services.*.prix' => __('avenants.fields.prix_service'),
        ]);

        $donnees = [
            'date_effet' => $this->date_effet,
            'change_prix' => $this->change_prix,
            'prix_mensuel' => $this->change_prix && $this->prix !== '' ? Money::parse($this->prix) : null,
            'formule_id' => $this->formule_id,
            'change_bureau' => $this->change_bureau,
            'bureau_id' => $this->change_bureau ? $this->bureau_id : null,
            'date_fin' => $this->date_fin,
            'services' => $this->change_services ? array_map(fn (array $s) => [
                'service_id' => $s['service_id'] ? (int) $s['service_id'] : null,
                'designation' => trim($s['designation']),
                'unite' => trim((string) $s['unite']) ?: null,
                'quantite' => (int) $s['quantite'],
                'prix_unitaire' => Money::parse($s['prix'])->millimes,
            ], $this->services) : null,
            'clause' => $this->clause,
        ];

        try {
            $avenant = $avenant ? $service->modifier($avenant, $donnees) : $service->creer($contrat, $donnees, auth()->user());
        } catch (DomainException $e) {
            $this->addError('date_effet', $e->getMessage());

            return;
        }

        $this->showForm = false;
        $this->toast('success', __('avenants.saved'), __('avenants.saved_text', ['libelle' => $avenant->libelle()]));
        unset($this->avenants);
    }

    public function confirmerAppliquer(int $id): void
    {
        $avenant = Avenant::query()->findOrFail($id);
        $this->authorize('appliquer', $avenant);
        $this->appliquerId = $avenant->id;
        unset($this->avertissements);
        $this->showAppliquer = true;
    }

    public function appliquer(Avenants $service): void
    {
        $avenant = Avenant::query()->findOrFail((int) $this->appliquerId);
        $this->authorize('appliquer', $avenant);
        try {
            $service->appliquer($avenant, auth()->user(), true);
        } catch (DomainException $e) {
            $this->toast('error', __('avenants.errors.title'), $e->getMessage());

            return;
        }
        $this->showAppliquer = false;
        $this->toast('success', __('avenants.applied'), __('avenants.applied_text', ['libelle' => $avenant->libelle()]));
        $this->rafraichir();
    }

    public function annuler(int $id, Avenants $service): void
    {
        $avenant = Avenant::query()->findOrFail($id);
        $this->authorize('annuler', $avenant);
        try {
            $avenant->statut === Avenant::BROUILLON && ! $avenant->signatures()->exists()
                ? $service->supprimer($avenant)
                : $service->annuler($avenant, auth()->user());
        } catch (DomainException $e) {
            $this->toast('error', __('avenants.errors.title'), $e->getMessage());

            return;
        }
        $this->toast('success', __('avenants.cancelled'));
        unset($this->avenants);
    }

    public function preparerSignature(int $id): void
    {
        $avenant = Avenant::query()->with('contrat.client')->findOrFail($id);
        $this->authorize('signer', $avenant);
        $this->signatureAvenantId = $avenant->id;
        $this->signatureEmail = (string) $avenant->contrat->client->email;
        $this->resetErrorBag('signatureEmail');
        $this->showSignature = true;
    }

    public function envoyerSignature(SignaturesContrats $service): void
    {
        $avenant = Avenant::query()->findOrFail((int) $this->signatureAvenantId);
        $this->authorize('signer', $avenant);
        $this->validate(['signatureEmail' => ['required', 'email', 'max:190']], [], ['signatureEmail' => __('signatures.send_email')]);
        try {
            $service->envoyerAvenant($avenant, $this->signatureEmail);
        } catch (DomainException $e) {
            $this->addError('signatureEmail', $e->getMessage());

            return;
        }
        $this->showSignature = false;
        $this->toast('success', __('signatures.sent'), __('signatures.sent_text', ['email' => $this->signatureEmail]));
        unset($this->avenants);
    }

    public function relancerSignature(int $signatureId, SignaturesContrats $service): void
    {
        $signature = SignatureContrat::query()->with('avenant')->findOrFail($signatureId);
        abort_if($signature->avenant === null, 404);
        $this->authorize('signer', $signature->avenant);
        try {
            $service->relancer($signature);
        } catch (DomainException $e) {
            $this->toast('error', __('signatures.errors.title'), $e->getMessage());

            return;
        }
        $this->toast('success', __('signatures.reminded'), __('signatures.sent_text', ['email' => $signature->email]));
    }

    private function rafraichir(): void
    {
        unset($this->avenants, $this->contrat, $this->bureaux);
        // La fiche client recharge le contrat courant et l'historique.
        $this->dispatch('contrat-modifie');
    }

    private function dateOu(string $valeur, CarbonImmutable $defaut): CarbonImmutable
    {
        try {
            return $valeur !== '' ? CarbonImmutable::parse($valeur)->startOfDay() : $defaut;
        } catch (\Throwable) {
            return $defaut;
        }
    }

    public function render(): View
    {
        return view('livewire.contrats.contrat-avenants');
    }
}
