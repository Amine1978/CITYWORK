<?php

namespace App\Livewire\Factures;

use App\Actions\Facturation\AnnulerMemoire;
use App\Actions\Facturation\EditerFacture;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\SupprimerPiece;
use App\Actions\Facturation\SupprimerReglement;
use App\Enums\ModeleFacture;
use App\Enums\Permission;
use App\Enums\StatutFacture;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\WithElFatoora;
use App\Livewire\Forms\ReglementForm;
use App\Models\Avoir;
use App\Models\Facture;
use App\Models\Reglement;
use App\Services\PaiementsEnLigne;
use App\Support\Documents;
use App\Support\Fmt;
use App\Support\RetenueSource;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Aperçu d'une pièce (trois modèles), règlements, annulation (avoir pour une facture,
 * sans avoir pour un mémoire) et édition de la facture d'un mémoire de règlement.
 */
class FactureShow extends Component
{
    use Toasts, WithElFatoora, WithFileUploads;

    public Facture $facture;

    public ReglementForm $reglement;

    /** Modèle d'aperçu ; vide = modèle enregistré sur la facture. */
    #[Url(except: '')]
    public string $modele = '';

    /** Pièce affichée : la facture ou son avoir. */
    #[Url(as: 'piece', except: 'facture')]
    public string $piece = 'facture';

    public bool $showPaymentDrawer = false;

    public ?int $deletingId = null;

    public bool $showDeletePaymentModal = false;

    public bool $showCancelModal = false;

    public bool $showEditerModal = false;

    public string $motif = '';

    public bool $showSupprimerModal = false;

    public string $suppressionMotDePasse = '';

    public string $suppressionConfirmation = '';

    public function mount(Facture $facture): void
    {
        $this->authorize('view', $facture);
        $this->facture = $facture;

        if (request()->boolean('regler') && auth()->user()->can('pay', $facture)) {
            $this->openPayment();
        }
    }

    private function recharger(): void
    {
        $this->facture->refresh()->load(['reglements.saisiPar:id,name', 'avoir', 'lignes', 'devis:id,numero', 'client:id,raison_sociale,compte_comptable']);
    }

    // --- Règlements ---------------------------------------------------------

    public function openPayment(): void
    {
        $this->authorize('pay', $this->facture);
        $this->reglement->pour($this->facture);
        $this->showPaymentDrawer = true;
    }

    public function updatedReglementRetenue(): void
    {
        $this->reglement->appliquerRetenue($this->facture);
    }

    public function updatedReglementMode(): void
    {
        if ($this->reglement->modeEnum()->estRetenue() && $this->reglement->retenue === '') {
            $options = array_keys(RetenueSource::options());
            $this->reglement->retenue = $options[0] ?? '';
            $this->reglement->appliquerRetenue($this->facture);
        } elseif (! $this->reglement->modeEnum()->estRetenue() && $this->reglement->retenue !== '') {
            $this->reglement->retenue = '';
            $this->solder();
        }
    }

    public function solder(): void
    {
        $this->reglement->montant = $this->facture->reste()->toInput();
    }

    public function savePayment(EnregistrerReglement $action): void
    {
        $this->authorize('pay', $this->facture);
        $this->reglement->reste = $this->facture->fresh()?->reste()->millimes ?? 0;
        $this->reglement->validate();

        try {
            $r = $action->handle($this->facture, $this->reglement->payload());
        } catch (DomainException $e) {
            $this->addError('reglement.montant', $e->getMessage());

            return;
        }

        $this->showPaymentDrawer = false;
        $this->recharger();
        $this->toast('success', $this->facture->statut === StatutFacture::Payee
            ? __('factures.payment.saved_paid', ['numero' => $this->facture->numero])
            : __('factures.payment.saved', ['montant' => $r->montant->format()]));
    }

    public function confirmDeletePayment(int $id): void
    {
        $this->authorize('managePayments', $this->facture);
        $this->deletingId = $this->facture->reglements()->findOrFail($id)->id;
        $this->showDeletePaymentModal = true;
    }

    public function deletePayment(SupprimerReglement $action): void
    {
        $this->authorize('managePayments', $this->facture);
        $reglement = $this->facture->reglements()->findOrFail((int) $this->deletingId);

        try {
            $action->handle($reglement);
        } catch (DomainException $e) {
            $this->deletingId = null;
            $this->showDeletePaymentModal = false;
            $this->toast('error', $e->getMessage());

            return;
        }

        $this->deletingId = null;
        $this->showDeletePaymentModal = false;
        $this->recharger();
        $this->toast('success', __('factures.payment.deleted'));
    }

    // --- Édition de la facture d'un mémoire ---------------------------------

    public function confirmEditer(): void
    {
        $this->authorize('editer', $this->facture);
        $this->showEditerModal = true;
    }

    public function editer(EditerFacture $action): void
    {
        $this->authorize('editer', $this->facture);
        $memoire = $this->facture->numero;
        try {
            $facture = $action->handle($this->facture);
        } catch (DomainException $e) {
            $this->showEditerModal = false;
            $this->toast('error', $e->getMessage());

            return;
        }

        $this->showEditerModal = false;
        $this->recharger();
        $this->toast('success', __('factures.memoire.edited', ['numero' => $facture->numero]), __('factures.memoire.edited_text', ['memoire' => $memoire]));
    }

    // --- Annulation ---------------------------------------------------------

    public function confirmCancel(): void
    {
        $this->authorize('cancel', $this->facture);
        $this->motif = '';
        $this->resetErrorBag('motif');
        $this->showCancelModal = true;
    }

    public function cancel(EmettreAvoir $action, AnnulerMemoire $annulerMemoire): void
    {
        $this->authorize('cancel', $this->facture);
        $this->validate(['motif' => ['required', 'string', 'min:3', 'max:255']], [], ['motif' => __('factures.fields.motif')]);

        if ($this->facture->estMemoire()) {
            try {
                $annulerMemoire->handle($this->facture, trim($this->motif));
            } catch (DomainException $e) {
                $this->showCancelModal = false;
                $this->toast('error', $e->getMessage());

                return;
            }
            $this->showCancelModal = false;
            $this->recharger();
            $this->toast('success', __('factures.memoire.cancelled', ['numero' => $this->facture->numero]));

            return;
        }

        try {
            $avoir = $action->handle($this->facture, trim($this->motif));
        } catch (DomainException $e) {
            $this->showCancelModal = false;
            $this->toast('error', $e->getMessage());

            return;
        }

        $this->showCancelModal = false;
        $this->recharger();
        $this->toast('success', __('factures.cancelled', ['numero' => $avoir->numero]));
    }

    // --- Suppression d'une pièce émise par erreur (administrateur) ------------

    public function confirmSupprimer(): void
    {
        $this->authorize('supprimer', $this->facture);
        $this->reset('suppressionMotDePasse', 'suppressionConfirmation');
        $this->resetErrorBag();
        $this->showSupprimerModal = true;
    }

    public function supprimer(SupprimerPiece $action): void
    {
        $this->authorize('supprimer', $this->facture);

        $cle = 'supprimer-piece:'.auth()->id();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->addError('suppressionMotDePasse', __('factures.suppression.trop_essais', ['secondes' => RateLimiter::availableIn($cle)]));

            return;
        }
        RateLimiter::hit($cle, 60);

        $this->suppressionConfirmation = mb_strtolower(trim($this->suppressionConfirmation));
        $this->validate([
            'suppressionMotDePasse' => ['required', 'string', 'current_password:web'],
            'suppressionConfirmation' => ['required', 'in:erreur'],
        ], [
            'suppressionConfirmation.in' => __('factures.suppression.confirmation_invalide'),
        ], [
            'suppressionMotDePasse' => __('factures.suppression.password'),
            'suppressionConfirmation' => __('factures.suppression.confirmation'),
        ]);
        RateLimiter::clear($cle);

        $avoir = $this->piece === 'avoir' ? $this->facture->avoir : null;
        try {
            if ($avoir !== null) {
                $action->supprimerAvoir($avoir);
            } else {
                $action->supprimerFacture($this->facture);
            }
        } catch (DomainException $e) {
            $this->showSupprimerModal = false;
            $this->toast('error', __('factures.suppression.impossible'), $e->getMessage());

            return;
        }

        if ($avoir !== null) {
            session()->flash('toast', ['type' => 'success', 'title' => __('factures.suppression.done_avoir', ['numero' => $avoir->numero]),
                'message' => __('factures.suppression.done_avoir_text', ['facture' => $this->facture->numero])]);
            $this->redirectRoute('factures.show', $this->facture);

            return;
        }

        session()->flash('toast', ['type' => 'success', 'title' => __('factures.suppression.done', ['numero' => $this->facture->numero]),
            'message' => __('factures.suppression.done_text', ['numero' => $this->facture->numero])]);
        $this->redirectRoute('factures.index');
    }

    /**
     * Raison du refus de suppression de la pièce affichée (null : supprimable).
     */
    private function refusSuppression(?Avoir $avoir): ?string
    {
        $action = app(SupprimerPiece::class);

        return $avoir !== null ? $action->refusAvoir($avoir) : $action->refusFacture($this->facture);
    }

    private function lienPaiement(): ?string
    {
        $paiements = app(PaiementsEnLigne::class);

        return auth()->user()->can(Permission::FacturesVoir->value) && $paiements->payable($this->facture) ? $paiements->lien($this->facture) : null;
    }

    public function render(): View
    {
        $this->facture->loadMissing(['reglements.saisiPar:id,name', 'avoir', 'lignes', 'devis:id,numero', 'client:id,raison_sociale,compte_comptable']);
        $modele = ModeleFacture::tryFrom($this->modele);
        $avoir = $this->piece === 'avoir' ? $this->facture->avoir : null;

        $deleting = $this->deletingId ? $this->facture->reglements->firstWhere('id', $this->deletingId) : null;

        return view('livewire.factures.facture-show', [
            'doc' => $avoir ? Documents::avoir($avoir, $modele) : Documents::facture($this->facture, $modele),
            'telechargements' => $this->telechargements($avoir, $modele),
            'modeleCourant' => $modele ?? $this->facture->modele,
            'deleting' => $deleting instanceof Reglement ? $deleting : null,
            'canPay' => auth()->user()->can('pay', $this->facture),
            'lienPaiement' => $this->lienPaiement(),
            'canManagePayments' => auth()->user()->can('managePayments', $this->facture),
            'canCancel' => auth()->user()->can('cancel', $this->facture),
            'canEditer' => auth()->user()->can('editer', $this->facture),
            'cancelBlocked' => auth()->user()->can('create', Facture::class) && $this->facture->statut->estOuverte() && ! $this->facture->montant_regle->isZero(),
            'echeanceLabel' => Fmt::date($this->facture->echeance),
            'electroniques' => collect([$this->facture->electronique()->first(), $this->facture->avoir?->electronique()->first()])->filter()->values(),
            'canTtn' => auth()->user()->can(Permission::ElFatooraEnvoyer->value),
            'canSupprimer' => $canSupprimer = auth()->user()->can('supprimer', $this->facture),
            'refusSuppression' => $canSupprimer && $this->showSupprimerModal ? $this->refusSuppression($avoir) : null,
        ])->title($this->facture->numero);
    }

    /**
     * Liens de téléchargement de la pièce affichée, dans le modèle choisi.
     *
     * @return array{pdf: string, docx: string}
     */
    private function telechargements(?Avoir $avoir, ?ModeleFacture $modele): array
    {
        $route = $avoir ? 'avoirs.download' : 'factures.download';
        $cle = $avoir ? ['avoir' => $avoir->id] : ['facture' => $this->facture->id];
        $query = $modele ? ['modele' => $modele->value] : [];

        return [
            'pdf' => route($route, $cle + ['format' => 'pdf'] + $query),
            'docx' => route($route, $cle + ['format' => 'docx'] + $query),
        ];
    }
}
