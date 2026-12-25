<?php

namespace App\Livewire\Prospects;

use App\Models\Centre;
use App\Models\Formule;
use App\Services\Prospects;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Formulaire public « Demande d'information / Réserver une visite » (sans compte) :
 * crée un prospect de source « Formulaire » et une tâche de rappel pour l'accueil.
 * Anti-robots : champ piège invisible, délai minimal de saisie et 5 demandes par heure et par adresse IP.
 */
#[Title('Demande d’information')]
class DemandeVisite extends Component
{
    public string $nom = '';

    public string $societe = '';

    public string $email = '';

    public string $telephone = '';

    public string $formule_id = '';

    public string $postes = '';

    public string $date_visite = '';

    public string $creneau = '';

    public string $demande = '';

    public bool $consentement = false;

    /** Champ piège : invisible, un robot le remplit. */
    public string $site = '';

    #[Locked]
    public int $ouvertLe = 0;

    public bool $envoye = false;

    public function mount(): void
    {
        abort_unless((bool) config('citywork.prospects.formulaire'), 404);
        $this->ouvertLe = now()->getTimestamp();
    }

    public function envoyer(Prospects $prospects): void
    {
        $cle = 'demande-visite:'.request()->ip();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->addError('nom', __('prospects.public.errors.throttle', ['minutes' => (int) ceil(RateLimiter::availableIn($cle) / 60)]));

            return;
        }

        $this->validate([
            'nom' => ['required', 'string', 'max:120'],
            'societe' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:150'],
            'telephone' => ['required', 'string', 'max:30', 'regex:/^[0-9 +().-]{8,30}$/'],
            'formule_id' => ['nullable', 'integer', 'exists:formules,id'],
            'postes' => ['nullable', 'integer', 'min:1', 'max:500'],
            'date_visite' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'creneau' => ['nullable', 'in:matin,apres_midi'],
            'demande' => ['nullable', 'string', 'max:2000'],
            'consentement' => ['accepted'],
        ], [], __('prospects.public.fields'));

        RateLimiter::hit($cle, 3600);

        // Robot : on fait comme si la demande était partie, sans rien enregistrer.
        if ($this->site !== '' || now()->getTimestamp() - $this->ouvertLe < 3) {
            $this->envoye = true;

            return;
        }

        $texte = trim(implode("\n", array_filter([
            $this->date_visite !== '' ? __('prospects.public.visite_souhaitee', [
                'date' => Fmt::date(CarbonImmutable::parse($this->date_visite)),
                'creneau' => $this->creneau !== '' ? __('prospects.public.creneaux.'.$this->creneau) : __('prospects.public.creneaux.indifferent'),
            ]) : null,
            $this->demande !== '' ? $this->demande : null,
        ]))) ?: __('prospects.public.sans_message');

        $prospects->demandePublique([
            'nom' => trim($this->nom),
            'societe' => trim($this->societe) ?: null,
            'email' => mb_strtolower(trim($this->email)),
            'telephone' => trim($this->telephone),
            'formule_id' => $this->formule_id !== '' ? (int) $this->formule_id : null,
            'postes' => $this->postes !== '' ? (int) $this->postes : null,
            'date_souhaitee' => $this->date_visite !== '' ? $this->date_visite : null,
            'besoin' => $this->demande !== '' ? $this->demande : null,
            'consentement' => true,
            'ip' => request()->ip(),
        ], $texte);

        $this->envoye = true;
    }

    /**
     * @return Collection<int, Formule>
     */
    public function formules(): Collection
    {
        return Formule::query()->orderBy('nom')->get(['id', 'nom']);
    }

    public function render(): View
    {
        return view('livewire.prospects.demande-visite', [
            'centre' => Centre::current(),
        ])->layout('components.layouts.public', ['title' => __('prospects.public.title')]);
    }
}
