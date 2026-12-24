<?php

namespace App\Livewire\Courrier;

use App\Actions\Courrier\EnregistrerCourrier;
use App\Enums\StatutCourrier;
use App\Enums\TypeCourrier;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\Courrier;
use App\Services\Numerisation;
use App\Support\Fmt;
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
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * @property-read Collection<int, Client> $clients
 */
#[Title('Courrier')]
class CourrierIndex extends Component
{
    use Toasts, WithFileUploads, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** recu, remis, a_numeriser, tous */
    #[Url(except: 'recu')]
    public string $statut = 'recu';

    #[Url(except: '')]
    public string $type = '';

    // Saisie d'une réception.
    public string $client_id = '';

    public string $typeRecu = 'lettre';

    public string $recu_le = '';

    public string $expediteur = '';

    public bool $notifier = true;

    /** @var array<int, mixed> scans joints à la réception */
    public array $scans = [];

    // Joindre le scan d'un courrier existant.
    public bool $showScan = false;

    public ?int $scanId = null;

    /** @var array<int, mixed> */
    public array $scanFichiers = [];

    public bool $scanContenu = true;

    /** @var list<int> */
    public array $selection = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Courrier::class);
        $this->recu_le = today()->toDateString();
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'statut', 'type'], true)) {
            $this->resetPage();
            $this->selection = [];
        }
    }

    /**
     * @return LengthAwarePaginator<int, Courrier>
     */
    #[Computed]
    public function courriers(): LengthAwarePaginator
    {
        return Courrier::query()
            ->with(['client:id,raison_sociale,email', 'fichiers:id,courrier_id,nom_original,position'])
            ->withCount('fichiers')
            ->when(in_array($this->statut, ['recu', 'remis'], true), fn (Builder $q) => $q->where('statut', $this->statut))
            ->when($this->statut === 'a_numeriser', fn (Builder $q) => $q->where('scan_statut', Courrier::SCAN_DEMANDE))
            ->when(TypeCourrier::tryFrom($this->type), fn (Builder $q, TypeCourrier $t) => $q->where('type', $t->value))
            ->when($this->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('client', fn ($c) => $c->search($this->search))
                ->orWhere('expediteur', 'like', '%'.$this->search.'%')))
            ->orderByDesc('recu_le')->orderByDesc('id')
            ->paginate(20);
    }

    /**
     * @return array{a_remettre: int, aujourdhui: int, remis_mois: int, a_numeriser: int}
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'a_remettre' => Courrier::query()->where('statut', StatutCourrier::Recu->value)->count(),
            'aujourdhui' => Courrier::query()->whereDate('recu_le', today())->count(),
            'remis_mois' => Courrier::query()->where('statut', StatutCourrier::Remis->value)
                ->whereBetween('remis_le', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()])->count(),
            'a_numeriser' => Courrier::query()->where('scan_statut', Courrier::SCAN_DEMANDE)->count(),
        ];
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->orderBy('raison_sociale')->get(['id', 'raison_sociale', 'email', 'mobile', 'notif_canaux', 'notif_consentement_le', 'numerisation_auto']);
    }

    public function clientChoisi(): ?Client
    {
        return $this->client_id !== '' ? $this->clients->firstWhere('id', (int) $this->client_id) : null;
    }

    public function enregistrer(EnregistrerCourrier $action): void
    {
        $this->authorize('create', Courrier::class);
        $this->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'typeRecu' => ['required', Rule::enum(TypeCourrier::class)],
            'recu_le' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expediteur' => ['nullable', 'string', 'max:120'],
            'scans' => ['array', 'max:10'],
            'scans.*' => $this->regleFichier(),
        ], [], __('courrier.fields') + ['scans.*' => __('courrier.scan.files_at_reception')]);

        $client = Client::query()->findOrFail((int) $this->client_id);
        try {
            $courrier = $action->handle($client, TypeCourrier::from($this->typeRecu), $this->recu_le, $this->expediteur, $this->notifier, array_values($this->scans));
        } catch (DomainException $e) {
            $this->addError('scans', $e->getMessage());

            return;
        }

        $this->reset('client_id', 'expediteur', 'scans');
        $this->typeRecu = 'lettre';
        $this->recu_le = today()->toDateString();
        unset($this->courriers, $this->stats);
        $this->dispatch('courrier-enregistre');

        $this->toast('success', __('courrier.registered', ['type' => $courrier->type->label()]),
            $courrier->notifie_le ? __('courrier.notified', ['client' => $client->raison_sociale]) : $client->raison_sociale);
    }

    /**
     * @return list<string>
     */
    private function regleFichier(): array
    {
        return ['file', 'mimes:'.implode(',', Numerisation::TYPES_FICHIERS), 'max:'.(int) config('citywork.dossier.taille_max_ko', 10240)];
    }

    public function demanderScan(int $id, Numerisation $numerisation): void
    {
        $courrier = Courrier::query()->findOrFail($id);
        $this->authorize('update', $courrier);
        try {
            $numerisation->demander($courrier, false);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        unset($this->courriers, $this->stats);
        $this->toast('success', __('courrier.scan.requested'));
    }

    public function openScan(int $id): void
    {
        $courrier = Courrier::query()->findOrFail($id);
        $this->authorize('update', $courrier);
        $this->resetErrorBag();
        $this->scanId = $courrier->id;
        $this->scanFichiers = [];
        $this->scanContenu = $courrier->scan_contenu;
        $this->showScan = true;
    }

    public function joindreScan(Numerisation $numerisation): void
    {
        $courrier = Courrier::query()->with('client')->findOrFail((int) $this->scanId);
        $this->authorize('update', $courrier);
        $this->validate([
            'scanFichiers' => ['required', 'array', 'min:1', 'max:10'],
            'scanFichiers.*' => $this->regleFichier(),
        ], [], ['scanFichiers' => __('courrier.scan.files'), 'scanFichiers.*' => __('courrier.scan.files')]);

        try {
            $courrier = $numerisation->joindre($courrier, array_values($this->scanFichiers), $this->scanContenu, $this->notifier);
        } catch (DomainException $e) {
            $this->addError('scanFichiers', $e->getMessage());

            return;
        }
        $this->showScan = false;
        $this->reset('scanFichiers', 'scanId');
        unset($this->courriers, $this->stats);
        $prix = $courrier->consommation_id ? $numerisation->prix($courrier->client) : null;
        $this->toast('success', __('courrier.scan.attached'), $prix ? __('courrier.scan.attached_billed', ['montant' => $prix->format()]) : $courrier->client->raison_sociale);
    }

    public function retirerScan(int $id, Numerisation $numerisation): void
    {
        $courrier = Courrier::query()->findOrFail($id);
        $this->authorize('update', $courrier);
        try {
            $numerisation->retirer($courrier);
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return;
        }
        unset($this->courriers, $this->stats);
        $this->toast('info', __('courrier.scan.removed'));
    }

    public function remettre(int $id): void
    {
        $courrier = Courrier::query()->findOrFail($id);
        $this->authorize('update', $courrier);

        if ($courrier->estARemettre()) {
            $courrier->update(['statut' => StatutCourrier::Remis, 'remis_le' => today()]);
        }
        $this->selection = array_values(array_diff($this->selection, [$id]));
        unset($this->courriers, $this->stats);
        $this->toast('success', __('courrier.handed_over'), Fmt::date(today()));
    }

    public function remettreSelection(): void
    {
        $this->authorize('create', Courrier::class);
        $ids = array_map('intval', $this->selection);
        $n = Courrier::query()->whereKey($ids)->where('statut', StatutCourrier::Recu->value)
            ->update(['statut' => StatutCourrier::Remis->value, 'remis_le' => today()->toDateString()]);
        $this->selection = [];
        unset($this->courriers, $this->stats);
        $this->toast('success', trans_choice('courrier.handed_over_many', $n, ['count' => $n]));
    }

    public function annulerRemise(int $id): void
    {
        $courrier = Courrier::query()->findOrFail($id);
        $this->authorize('update', $courrier);
        $courrier->update(['statut' => StatutCourrier::Recu, 'remis_le' => null]);
        unset($this->courriers, $this->stats);
        $this->toast('info', __('courrier.undo_done'));
    }

    public function render(): View
    {
        return view('livewire.courrier.courrier-index', [
            'canManage' => auth()->user()->can('create', Courrier::class),
            'types' => TypeCourrier::cases(),
            'scanCourrier' => $this->showScan && $this->scanId ? Courrier::query()->with('client:id,raison_sociale')->find($this->scanId) : null,
        ]);
    }
}
