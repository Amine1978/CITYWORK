<?php

namespace App\Livewire\Prospects;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Forms\ProspectForm;
use App\Models\Client;
use App\Models\Devis;
use App\Models\Formule;
use App\Models\Prospect;
use App\Models\ProspectActivite;
use App\Models\User;
use App\Models\Visite;
use App\Services\Prospects;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Fiche d'un prospect : coordonnées et besoin, historique (notes, appels, e-mails),
 * tâches de relance, visites (planifier, déplacer, compte rendu), devis, conversion
 * en client ou abandon avec un motif.
 *
 * @property-read Collection<int, User> $conseillers
 * @property-read Collection<int, Formule> $formules
 */
class ProspectShow extends Component
{
    use Toasts;

    #[Locked]
    public int $prospectId;

    public ProspectForm $form;

    public bool $showEdit = false;

    // Historique
    public string $noteType = 'note';

    public string $noteContenu = '';

    // Tâche de relance
    public string $tacheContenu = '';

    public string $tacheEcheance = '';

    // Visite (planifier ou déplacer)
    public bool $showVisite = false;

    #[Locked]
    public ?int $visiteId = null;

    public string $visiteDate = '';

    public string $visiteHeure = '10:00';

    public string $visiteDuree = '30';

    public string $visiteConseiller = '';

    public bool $visiteConfirmer = true;

    // Après la visite
    public bool $showCloture = false;

    public string $clotureStatut = 'faite';

    public string $compteRendu = '';

    // Perdu
    public bool $showPerte = false;

    public string $motifPerte = '';

    public string $commentairePerte = '';

    public bool $showSuppression = false;

    public function mount(Prospect $prospect): void
    {
        $this->authorize('view', $prospect);
        $this->prospectId = $prospect->id;
        $this->tacheEcheance = CarbonImmutable::now()->addDays(2)->setTime(10, 0)->format('Y-m-d\TH:i');
    }

    private function fiche(): Prospect
    {
        return Prospect::query()->findOrFail($this->prospectId);
    }

    public function editer(): void
    {
        $this->authorize('update', $this->fiche());
        $this->form->edit($this->fiche());
        $this->showEdit = true;
    }

    public function enregistrer(): void
    {
        $prospect = $this->fiche();
        $this->authorize('update', $prospect);
        $this->form->validate();
        $prospect->update($this->form->payload() + ['source' => $this->form->source]);
        $this->showEdit = false;
        $this->toast('success', __('prospects.updated'));
    }

    public function noter(Prospects $prospects): void
    {
        $prospect = $this->fiche();
        $this->authorize('update', $prospect);
        $this->validate([
            'noteType' => ['required', Rule::in(ProspectActivite::SAISIES)],
            'noteContenu' => ['required', 'string', 'max:2000'],
        ], [], ['noteContenu' => __('prospects.activites.contenu')]);
        $prospects->noter($prospect, $this->noteType, trim($this->noteContenu));
        $this->noteContenu = '';
        $this->toast('success', __('prospects.activites.ajoutee'));
    }

    public function ajouterTache(Prospects $prospects): void
    {
        $prospect = $this->fiche();
        $this->authorize('update', $prospect);
        $this->validate([
            'tacheContenu' => ['required', 'string', 'max:255'],
            'tacheEcheance' => ['required', 'date_format:Y-m-d\TH:i'],
        ], [], ['tacheContenu' => __('prospects.taches.contenu'), 'tacheEcheance' => __('prospects.taches.echeance')]);
        $prospects->tache($prospect, trim($this->tacheContenu), CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->tacheEcheance));
        $this->tacheContenu = '';
        $this->toast('success', __('prospects.taches.ajoutee'));
    }

    public function basculerTache(int $id, Prospects $prospects): void
    {
        $this->authorize('update', $this->fiche());
        $prospects->terminerTache(ProspectActivite::query()->where('prospect_id', $this->prospectId)->findOrFail($id));
    }

    // --- Visites --------------------------------------------------------------

    public function nouvelleVisite(): void
    {
        $prospect = $this->fiche();
        $this->authorize('update', $prospect);
        $this->resetErrorBag();
        $this->visiteId = null;
        $date = $prospect->date_souhaitee !== null && $prospect->date_souhaitee->isFuture() ? $prospect->date_souhaitee : CarbonImmutable::tomorrow();
        $this->visiteDate = $date->toDateString();
        $this->visiteHeure = '10:00';
        $this->visiteDuree = '30';
        $this->visiteConseiller = (string) ($prospect->conseiller_id ?? auth()->id());
        $this->visiteConfirmer = filled($prospect->email);
        $this->showVisite = true;
    }

    public function modifierVisite(int $id): void
    {
        $this->authorize('update', $this->fiche());
        $visite = Visite::query()->where('prospect_id', $this->prospectId)->findOrFail($id);
        $this->resetErrorBag();
        $this->visiteId = $visite->id;
        $local = $visite->debut->setTimezone('Africa/Tunis');
        $this->visiteDate = $local->toDateString();
        $this->visiteHeure = $local->format('H:i');
        $this->visiteDuree = (string) $visite->duree_minutes;
        $this->visiteConseiller = (string) ($visite->conseiller_id ?? '');
        $this->visiteConfirmer = filled($this->fiche()->email);
        $this->showVisite = true;
    }

    public function enregistrerVisite(Prospects $prospects): void
    {
        $prospect = $this->fiche();
        $this->authorize('update', $prospect);
        $this->validate([
            'visiteDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'visiteHeure' => ['required', 'date_format:H:i'],
            'visiteDuree' => ['required', Rule::in(['15', '30', '45', '60', '90'])],
            'visiteConseiller' => ['nullable', 'integer', 'exists:users,id'],
        ], [], __('prospects.visites.fields'));

        $debut = CarbonImmutable::createFromFormat('Y-m-d H:i', $this->visiteDate.' '.$this->visiteHeure, 'Africa/Tunis')->setTimezone(config('app.timezone'));
        if ($debut->isPast()) {
            $this->addError('visiteHeure', __('prospects.errors.visite_passee'));

            return;
        }
        $conseiller = $this->visiteConseiller !== '' ? (int) $this->visiteConseiller : null;
        $conflit = $conseiller !== null ? $this->conflit($debut, (int) $this->visiteDuree, $conseiller) : null;

        try {
            if ($this->visiteId !== null) {
                $prospects->deplacerVisite(Visite::query()->where('prospect_id', $this->prospectId)->findOrFail($this->visiteId), $debut, (int) $this->visiteDuree, $conseiller, $this->visiteConfirmer);
            } else {
                $prospects->planifierVisite($prospect, $debut, (int) $this->visiteDuree, $conseiller, $this->visiteConfirmer);
            }
        } catch (DomainException $e) {
            $this->toast('error', __('prospects.errors.title'), $e->getMessage());

            return;
        }
        $this->showVisite = false;
        $this->toast($conflit ? 'warning' : 'success', __('prospects.visites.enregistree'), $conflit
            ? __('prospects.visites.conflit', ['nom' => $conflit->prospect->libelle(), 'heure' => $conflit->debut->setTimezone('Africa/Tunis')->format('H:i')])
            : ($this->visiteConfirmer ? __('prospects.visites.confirmation_envoyee') : ''));
    }

    public function cloturer(int $id): void
    {
        $this->authorize('update', $this->fiche());
        $this->visiteId = Visite::query()->where('prospect_id', $this->prospectId)->where('statut', 'prevue')->findOrFail($id)->id;
        $this->clotureStatut = 'faite';
        $this->compteRendu = '';
        $this->resetErrorBag();
        $this->showCloture = true;
    }

    public function enregistrerCloture(Prospects $prospects): void
    {
        $this->authorize('update', $this->fiche());
        $this->validate([
            'clotureStatut' => ['required', Rule::in(['faite', 'absent'])],
            'compteRendu' => [$this->clotureStatut === 'faite' ? 'required' : 'nullable', 'string', 'max:4000'],
        ], [], ['compteRendu' => __('prospects.visites.compte_rendu')]);
        try {
            $prospects->cloreVisite(Visite::query()->where('prospect_id', $this->prospectId)->findOrFail((int) $this->visiteId), $this->clotureStatut, trim($this->compteRendu) ?: null);
        } catch (DomainException $e) {
            $this->toast('error', __('prospects.errors.title'), $e->getMessage());

            return;
        }
        $this->showCloture = false;
        $this->toast('success', __('prospects.visites.cloturee'));
    }

    public function annulerVisite(int $id, Prospects $prospects): void
    {
        $this->authorize('update', $this->fiche());
        try {
            $visite = Visite::query()->where('prospect_id', $this->prospectId)->findOrFail($id);
            $prospects->annulerVisite($visite, filled($this->fiche()->email));
        } catch (DomainException $e) {
            $this->toast('error', __('prospects.errors.title'), $e->getMessage());

            return;
        }
        $this->toast('success', __('prospects.visites.annulee'));
    }

    // --- Issue ----------------------------------------------------------------

    public function perdre(Prospects $prospects): void
    {
        $prospect = $this->fiche();
        $this->authorize('update', $prospect);
        $this->validate([
            'motifPerte' => ['required', Rule::in(Prospect::MOTIFS_PERTE)],
            'commentairePerte' => ['nullable', 'string', 'max:255'],
        ], [], ['motifPerte' => __('prospects.perte.motif'), 'commentairePerte' => __('prospects.perte.commentaire')]);
        try {
            $prospects->perdre($prospect, $this->motifPerte, trim($this->commentairePerte) ?: null);
        } catch (DomainException $e) {
            $this->toast('error', __('prospects.errors.title'), $e->getMessage());

            return;
        }
        $this->showPerte = false;
        $this->toast('success', __('prospects.perte.done'));
    }

    public function rouvrir(Prospects $prospects): void
    {
        $prospect = $this->fiche();
        $this->authorize('update', $prospect);
        try {
            $prospects->deplacer($prospect, 'contacte');
        } catch (DomainException $e) {
            $this->toast('error', __('prospects.errors.title'), $e->getMessage());

            return;
        }
        $this->toast('success', __('prospects.rouvert'));
    }

    public function supprimer(): void
    {
        $prospect = $this->fiche();
        $this->authorize('delete', $prospect);
        $prospect->delete();
        session()->flash('toast', ['type' => 'success', 'title' => __('prospects.deleted'), 'message' => $prospect->libelle()]);
        $this->redirectRoute('prospects.index', navigate: true);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function conseillers(): Collection
    {
        return User::query()->active()->permission(Permission::ProspectsGerer->value)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Formule>
     */
    #[Computed]
    public function formules(): Collection
    {
        return Formule::query()->orderBy('nom')->get(['id', 'nom']);
    }

    /** Visite déjà prévue du même conseiller sur ce créneau (avertissement, pas un refus). */
    private function conflit(CarbonImmutable $debut, int $duree, int $conseiller): ?Visite
    {
        return Visite::query()->with('prospect')->where('statut', 'prevue')->where('conseiller_id', $conseiller)
            ->when($this->visiteId !== null, fn ($q) => $q->whereKeyNot($this->visiteId))
            ->whereBetween('debut', [$debut->subHours(3), $debut->addMinutes($duree)])->get()
            ->first(fn (Visite $v) => $v->debut->lt($debut->addMinutes($duree)) && $v->fin()->gt($debut));
    }

    public function render(): View
    {
        $prospect = Prospect::query()->with([
            'formule:id,nom', 'conseiller:id,name', 'client:id,raison_sociale,compte_comptable',
            'activites.auteur:id,name', 'visites.conseiller:id,name', 'devis',
        ])->findOrFail($this->prospectId);
        $user = auth()->user();

        return view('livewire.prospects.prospect-show', [
            'prospect' => $prospect,
            'taches' => $prospect->activites->where('type', 'tache')->sortBy(fn (ProspectActivite $t) => [$t->faite_le !== null, $t->echeance?->timestamp])->values(),
            'historique' => $prospect->activites->where('type', '!=', 'tache')->values(),
            'canDevis' => $prospect->estOuvert() && $user->can('create', Devis::class),
            'canClient' => $prospect->estOuvert() && $prospect->client_id === null && $user->can('create', Client::class),
            'canDelete' => $user->can('delete', $prospect),
        ])->title($prospect->libelle());
    }
}
