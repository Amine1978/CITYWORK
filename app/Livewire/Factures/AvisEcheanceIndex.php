<?php

namespace App\Livewire\Factures;

use App\Enums\EnvoiAvis;
use App\Enums\StatutAvis;
use App\Livewire\Concerns\Toasts;
use App\Models\AvisEcheance;
use App\Models\Centre;
use App\Services\AvisEcheances;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Avis d'échéance : émission par mois (lot), envoi par e-mail, suivi (envoyé, facturé) et
 * annulation.
 *
 * @property-read LengthAwarePaginator<int, AvisEcheance> $avis
 */
class AvisEcheanceIndex extends Component
{
    use Toasts, WithPagination;

    /** Mois affiché (AAAA-MM) ; vide : tous les mois. */
    #[Url(except: '')]
    public string $mois = '';

    #[Url(except: '')]
    public string $etat = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $showEmettreModal = false;

    public string $moisEmission = '';

    public bool $envoyer = true;

    public ?int $annulantId = null;

    public bool $showCancelModal = false;

    public string $motif = '';

    public function mount(): void
    {
        $this->authorize('viewAny', AvisEcheance::class);
        if (! request()->has('mois')) {
            $this->mois = CarbonImmutable::today()->startOfMonth()->addMonthNoOverflow()->format('Y-m');
        }
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['mois', 'etat', 'search'], true)) {
            $this->resetPage();
        }
    }

    // --- Émission par lot ----------------------------------------------------

    public function ouvrirEmission(): void
    {
        $this->authorize('create', AvisEcheance::class);
        $this->moisEmission = $this->mois !== '' ? $this->mois : CarbonImmutable::today()->startOfMonth()->addMonthNoOverflow()->format('Y-m');
        $this->envoyer = true;
        $this->showEmettreModal = true;
    }

    public function emettre(AvisEcheances $service): void
    {
        $this->authorize('create', AvisEcheance::class);
        $this->validate(['moisEmission' => ['required', 'date_format:Y-m']], [], ['moisEmission' => __('avis.fields.month')]);
        $mois = CarbonImmutable::createFromFormat('!Y-m', $this->moisEmission);
        if (! $mois) {
            return;
        }

        $r = $service->emettreMois($mois, $this->envoyer);
        $this->showEmettreModal = false;
        $this->mois = $this->moisEmission;
        unset($this->avis);

        $n = $r['creees']->count();
        $this->toast($n > 0 ? 'success' : 'info',
            trans_choice('avis.issued', $n, ['count' => $n, 'mois' => Fmt::mois($this->moisEmission)]),
            $this->envoyer && $n > 0 ? __('avis.issued_sent_hint') : '');
    }

    // --- Envoi et annulation -------------------------------------------------

    public function envoyerAvis(int $id, AvisEcheances $service): void
    {
        $avis = AvisEcheance::query()->findOrFail($id);
        $this->authorize('send', $avis);
        $service->envoyer($avis);
        $this->toast($avis->envoi === EnvoiAvis::SansEmail ? 'warning' : 'success',
            $avis->envoi === EnvoiAvis::SansEmail ? __('avis.no_email', ['client' => $avis->client_snapshot['raison_sociale'] ?? '']) : __('avis.sending', ['numero' => $avis->numero, 'email' => $avis->destinataire]));
    }

    public function confirmerAnnulation(int $id): void
    {
        $avis = AvisEcheance::query()->findOrFail($id);
        $this->authorize('cancel', $avis);
        $this->annulantId = $avis->id;
        $this->motif = '';
        $this->resetErrorBag('motif');
        $this->showCancelModal = true;
    }

    public function annuler(AvisEcheances $service): void
    {
        $avis = AvisEcheance::query()->findOrFail((int) $this->annulantId);
        $this->authorize('cancel', $avis);
        $this->validate(['motif' => ['required', 'string', 'min:3', 'max:255']], [], ['motif' => __('avis.fields.motif')]);
        try {
            $service->annuler($avis, trim($this->motif));
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        $this->showCancelModal = false;
        $this->annulantId = null;
        $this->toast('success', __('avis.cancelled', ['numero' => $avis->numero]));
    }

    // --- Données ---------------------------------------------------------------

    /**
     * @return LengthAwarePaginator<int, AvisEcheance>
     */
    #[Computed]
    public function avis(): LengthAwarePaginator
    {
        $q = trim($this->search);

        return AvisEcheance::query()
            ->with('client:id,raison_sociale,compte_comptable,email')
            ->when($this->mois !== '', fn ($b) => $b->where('mois', $this->mois))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('numero', 'like', "%{$q}%")
                ->orWhereHas('client', fn ($c) => $c->where('raison_sociale', 'like', "%{$q}%")->orWhere('compte_comptable', 'like', "%{$q}%"))))
            ->when($this->etat === 'annule', fn ($b) => $b->where('statut', StatutAvis::Annule))
            ->when($this->etat === 'a_envoyer', fn ($b) => $b->enCours()->where(fn ($w) => $w->whereNull('envoi')->orWhereIn('envoi', [EnvoiAvis::Echec, EnvoiAvis::SansEmail])))
            ->when($this->etat === 'envoye', fn ($b) => $b->enCours()->whereIn('envoi', [EnvoiAvis::Envoye, EnvoiAvis::EnCours]))
            ->orderByDesc('mois')->orderByDesc('id')
            ->paginate(20);
    }

    public function render(AvisEcheances $service): View
    {
        $mois = $this->mois !== '' ? CarbonImmutable::createFromFormat('!Y-m', $this->mois) : null;
        $centre = Centre::current();
        $prochain = CarbonImmutable::today()->startOfMonth()->addMonthNoOverflow();

        $stats = null;
        if ($mois) {
            $du = AvisEcheance::query()->where('mois', $this->mois);
            $stats = [
                'a_emettre' => $service->aEmettre($mois)->count(),
                'emis' => (clone $du)->enCours()->count(),
                'envoyes' => (clone $du)->enCours()->where('envoi', EnvoiAvis::Envoye)->count(),
                'net' => Fmt::money((int) (clone $du)->enCours()->sum('net')),
            ];
        }

        return view('livewire.factures.avis-echeance-index', [
            'stats' => $stats,
            'pieces' => $service->pieces($this->avis->items()),
            'moisOptions' => $this->moisOptions(),
            'canCreate' => auth()->user()->can('create', AvisEcheance::class),
            'auto' => [
                'actif' => $centre->avisAutomatique(),
                'jours' => $centre->avisJoursAvant(),
                'mois' => Fmt::mois($prochain->format('Y-m')),
                'date' => Fmt::date($prochain->subDays($centre->avisJoursAvant())),
            ],
            'annulant' => $this->annulantId ? AvisEcheance::query()->find($this->annulantId) : null,
        ])->title(__('avis.title'));
    }

    /**
     * Du mois précédent aux six prochains mois.
     *
     * @return array<string, string>
     */
    private function moisOptions(): array
    {
        $options = [];
        $debut = CarbonImmutable::today()->startOfMonth()->subMonthNoOverflow();
        for ($i = 0; $i < 8; $i++) {
            $m = $debut->addMonthsNoOverflow($i)->format('Y-m');
            $options[$m] = Fmt::mois($m);
        }
        if ($this->mois !== '' && ! isset($options[$this->mois])) {
            $options = [$this->mois => Fmt::mois($this->mois)] + $options;
        }

        return $options;
    }
}
