<?php

namespace App\Livewire\Clients;

use App\Actions\Clients\SupprimerClient;
use App\Actions\Contrats\ModifierContrat;
use App\Actions\Facturation\FacturerAbonnements;
use App\Actions\Users\InviteUser;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StatutContrat;
use App\Enums\StatutCourrier;
use App\Exceptions\BureauIndisponible;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithFacturationAvance;
use App\Livewire\Concerns\WithRenouvellement;
use App\Livewire\Concerns\WithResiliation;
use App\Livewire\Concerns\WithSignatureContrat;
use App\Livewire\Forms\ClientForm;
use App\Livewire\Forms\ContratForm;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Courrier;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\Occupation;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * @property-read Collection<int, Contrat> $contrats
 * @property-read Contrat|null $renewing
 * @property-read Collection<int, Facture> $factures
 * @property-read array{reste: Money, ouvertes: int, retard: int} $situation
 * @property-read Contrat|null $aFacturer
 */
class ClientShow extends Component
{
    use Toasts, WithFacturationAvance, WithRenouvellement, WithResiliation, WithSignatureContrat;

    public Client $client;

    public ClientForm $form;

    public ContratForm $contrat;

    public bool $showEditDrawer = false;

    public bool $showContratDrawer = false;

    public bool $showDeleteModal = false;

    public bool $showBillModal = false;

    /** Le prix négocié vient d'être effacé par un changement de formule. */
    public bool $prixEfface = false;

    public function mount(Client $client): void
    {
        $this->authorize('view', $client);
        $this->client = $client;
    }

    /**
     * @return Collection<int, Contrat>
     */
    #[Computed]
    public function contrats(): Collection
    {
        return $this->client->contrats()->with(['formule', 'bureau:id,intitule', 'derniereSignature'])
            ->orderByDesc('date_debut')->orderByDesc('id')->get();
    }

    #[Computed]
    public function courant(): ?Contrat
    {
        return $this->contrats->first(fn (Contrat $c) => $c->statut !== StatutContrat::Annule) ?? $this->contrats->first();
    }

    /**
     * @return Collection<int, Courrier>
     */
    #[Computed]
    public function courriers(): Collection
    {
        return $this->client->courriers()->orderByRaw("statut = 'recu' desc")->orderByDesc('recu_le')->orderByDesc('id')->limit(8)->get();
    }

    #[Computed]
    public function courriersARemettre(): int
    {
        return $this->client->courriers()->where('statut', StatutCourrier::Recu->value)->count();
    }

    /**
     * @return Collection<int, Occupation>
     */
    #[Computed]
    public function occupations(): Collection
    {
        return $this->client->occupations()->with('bureau:id,intitule')->orderByDesc('du')->limit(10)->get();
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

    // --- Fiche client -------------------------------------------------------

    public function editClient(): void
    {
        $this->authorize('update', $this->client);
        $this->form->edit($this->client);
        $this->showEditDrawer = true;
    }

    public function saveClient(): void
    {
        $this->authorize('update', $this->client);
        $this->form->validate();
        $this->client->update($this->form->payload());
        $this->showEditDrawer = false;
        $this->toast('success', __('clients.updated'));
    }

    // --- Contrat en cours ---------------------------------------------------

    public function editContrat(int $id): void
    {
        $contrat = $this->client->contrats()->with('occupation')->findOrFail($id);
        $this->authorize('update', $contrat);
        $this->contrat->edit($contrat);
        $this->prixEfface = false;
        unset($this->bureauxLibres);
        $this->showContratDrawer = true;
    }

    public function updatedContratFormuleId(): void
    {
        // Changer de formule supprime le prix négocié.
        $original = $this->contrat->contratId ? Contrat::query()->find($this->contrat->contratId) : null;
        if ($original && (int) $this->contrat->formule_id !== $original->formule_id) {
            $this->prixEfface = $this->contrat->prix_mensuel !== '' || $original->prix_mensuel !== null;
            $this->contrat->prix_mensuel = '';
        } else {
            $this->prixEfface = false;
        }
    }

    public function updatedContratDateDebut(): void
    {
        unset($this->bureauxLibres);
    }

    public function updatedContratDateFin(): void
    {
        unset($this->bureauxLibres);
    }

    public function saveContrat(ModifierContrat $action): void
    {
        $contrat = $this->client->contrats()->findOrFail($this->contrat->contratId);
        $this->authorize('update', $contrat);
        $this->contrat->validerTout();

        try {
            $action->handle($contrat, $this->contrat->payload());
        } catch (BureauIndisponible $e) {
            unset($this->bureauxLibres);
            $this->addError('contrat.bureau_id', $e->getMessage());

            return;
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }

        $this->showContratDrawer = false;
        $this->refreshContrats();
        $this->toast('success', __('contrats.updated'));
    }

    protected function afterRenew(): void
    {
        $this->refreshContrats();
    }

    protected function afterResiliation(): void
    {
        $this->refreshContrats();
        unset($this->factures, $this->situation, $this->occupations);
        $this->dispatch('depot-maj');
    }

    protected function afterSignature(): void
    {
        $this->refreshContrats();
    }

    private function refreshContrats(): void
    {
        unset($this->contrats, $this->courant, $this->occupations);
    }

    // --- Courrier -----------------------------------------------------------

    public function remettre(int $id): void
    {
        $courrier = $this->client->courriers()->findOrFail($id);
        $this->authorize('update', $courrier);
        $courrier->update(['statut' => StatutCourrier::Remis, 'remis_le' => today()]);
        unset($this->courriers, $this->courriersARemettre);
        $this->toast('success', __('courrier.handed_over'));
    }

    public function remettreTout(): void
    {
        $this->authorize('create', Courrier::class);
        $n = $this->client->courriers()->where('statut', StatutCourrier::Recu->value)
            ->update(['statut' => StatutCourrier::Remis->value, 'remis_le' => today()->toDateString()]);
        unset($this->courriers, $this->courriersARemettre);
        $this->toast('success', trans_choice('courrier.handed_over_many', $n, ['count' => $n]));
    }

    // --- Facturation --------------------------------------------------------

    /**
     * @return Collection<int, Facture>
     */
    #[Computed]
    public function factures(): Collection
    {
        return $this->client->factures()->with('devis:id,numero')->orderByDesc('date')->orderByDesc('id')->limit(6)->get();
    }

    /**
     * @return array{reste: Money, ouvertes: int, retard: int}
     */
    #[Computed]
    public function situation(): array
    {
        $ouvertes = $this->client->factures()->ouvertes()->selectRaw('count(*) as nb, coalesce(sum(net - montant_regle - montant_credite), 0) as reste')->first();

        return [
            'reste' => Money::ofMillimes((int) $ouvertes?->getAttribute('reste')),
            'ouvertes' => (int) $ouvertes?->getAttribute('nb'),
            'retard' => $this->client->factures()->enRetard()->count(),
        ];
    }

    #[Computed]
    public function aFacturer(): ?Contrat
    {
        return app(FacturerAbonnements::class)->aFacturer(CarbonImmutable::today(), $this->client)->first();
    }

    public function confirmBill(): void
    {
        $this->authorize('create', Facture::class);
        unset($this->aFacturer);
        $mois = CarbonImmutable::today();

        if (! $this->aFacturer) {
            $existante = app(FacturerAbonnements::class)->pieceDuMois($this->client, $mois);
            $this->toast('info', $existante
                ? __('factures.bill_client_done', ['client' => $this->client->raison_sociale, 'mois' => $mois->translatedFormat('F Y'), 'numero' => $existante->numero])
                : __('factures.bill_client_none', ['client' => $this->client->raison_sociale, 'mois' => $mois->translatedFormat('F Y')]));

            return;
        }

        $this->showBillModal = true;
    }

    public function bill(FacturerAbonnements $action): void
    {
        $this->authorize('create', Facture::class);
        $resultat = $action->handle(CarbonImmutable::today(), $this->client);
        $this->showBillModal = false;

        $facture = $resultat['creees']->first();
        if (! $facture) {
            unset($this->aFacturer);
            $this->toast('info', __('factures.billed_none', ['mois' => today()->translatedFormat('F Y')]));

            return;
        }

        session()->flash('toast', ['type' => 'success', 'title' => trans_choice('factures.billed_ok', 1, ['count' => 1, 'mois' => today()->translatedFormat('F Y')]), 'message' => $facture->numero]);
        $this->redirectRoute('factures.show', $facture);
    }

    // --- Suppression --------------------------------------------------------

    public function confirmDelete(): void
    {
        $this->authorize('delete', $this->client);
        $this->showDeleteModal = true;
    }

    public function delete(SupprimerClient $action): void
    {
        $this->authorize('delete', $this->client);

        try {
            $action->handle($this->client);
        } catch (DomainException $e) {
            $this->showDeleteModal = false;
            $this->toast('error', __('clients.errors.cannot_delete'), $e->getMessage());

            return;
        }

        session()->flash('toast', ['type' => 'success', 'title' => __('clients.deleted', ['nom' => $this->client->raison_sociale])]);
        $this->redirectRoute('clients.index');
    }

    /**
     * @return array{courriers: int, occupations: int, contrats: int}
     */
    #[Computed]
    public function deleteImpact(): array
    {
        return [
            'courriers' => $this->client->courriers()->count(),
            'occupations' => $this->client->occupations()->count(),
            'contrats' => $this->client->contrats()->count(),
        ];
    }

    /**
     * Invite le client sur son portail (un compte par client, à son adresse e-mail), ou
     * renvoie l'invitation si le compte n'est pas encore activé.
     */
    public function inviterPortail(InviteUser $invite): void
    {
        $this->authorize(Permission::UtilisateursGerer->value);
        $client = $this->client->fresh(['compte']);

        if ($client->compte !== null) {
            if ($client->compte->email_verified_at === null) {
                $invite->send($client->compte, auth()->user());
                $this->toast('success', __('portal.invite.resent'), $client->compte->email);
            }

            return;
        }
        if (blank($client->email)) {
            $this->toast('error', __('portal.invite.no_email_title'), __('portal.invite.no_email'));

            return;
        }
        if (User::query()->where('email', mb_strtolower(trim($client->email)))->exists()) {
            $this->toast('error', __('portal.invite.taken_title'), __('portal.invite.taken', ['email' => $client->email]));

            return;
        }

        $user = $invite->handle($client->contact ?: $client->raison_sociale, $client->email, Role::Client, auth()->user(), $client);
        $this->toast('success', __('portal.invite.sent'), $user->email);
    }

    public function suspendrePortail(): void
    {
        $this->authorize(Permission::UtilisateursGerer->value);
        $compte = $this->client->compte()->first();
        if ($compte !== null) {
            $compte->update(['is_active' => ! $compte->is_active]);
            $this->toast('info', $compte->is_active ? __('portal.invite.reactivated') : __('portal.invite.suspended'));
        }
    }

    /** Avenant appliqué : contrat courant, historique et réservations rechargés. */
    #[On('contrat-modifie')]
    public function contratModifie(): void
    {
        unset($this->contrats, $this->courant, $this->occupations);
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.clients.client-show', [
            'canEdit' => $user->can('update', $this->client),
            'canDelete' => $user->can('delete', $this->client),
            'canManageCourrier' => $user->can('create', Courrier::class),
            'canSeeFactures' => $user->can('viewAny', Facture::class),
            'canBill' => $user->can('create', Facture::class),
            'canQuote' => $user->can('create', Devis::class),
            'canInvite' => $user->can(Permission::UtilisateursGerer->value),
            'compte' => $this->client->compte()->first(),
        ])->title($this->client->raison_sociale);
    }
}
