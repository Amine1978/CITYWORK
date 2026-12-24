<?php

namespace App\Livewire\Dossiers;

use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\DossierPiece;
use App\Models\PieceType;
use App\Services\Dossiers;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Dossier de domiciliation d'un client : état des pièces, dépôt, validation, refus, relance.
 * Sur le portail (compte client), seulement le dépôt et le retrait de ses pièces en attente.
 *
 * @property-read array<string, mixed> $etat
 * @property-read bool $concerne
 */
class DossierClient extends Component
{
    use Toasts, WithFileUploads;

    #[Locked]
    public int $clientId;

    public bool $showDeposer = false;

    public bool $showValider = false;

    public bool $showRefuser = false;

    public ?int $typeId = null;

    /** @var TemporaryUploadedFile|null */
    public $fichier = null;

    public string $delivreLe = '';

    public string $expireLe = '';

    public ?int $pieceId = null;

    public string $motif = '';

    public function mount(Client $client): void
    {
        $user = auth()->user();
        if ($user?->estCompteClient()) {
            abort_unless($user->client_id === $client->id, 403);
        } else {
            $this->authorize('view', $client);
        }
        $this->clientId = $client->id;
    }

    public function client(): Client
    {
        return Client::query()->findOrFail($this->clientId);
    }

    public function portail(): bool
    {
        return (bool) auth()->user()?->estCompteClient();
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function etat(): array
    {
        $client = $this->client()->load(['piecesDossier' => fn ($q) => $q->orderByDesc('id')]);

        return app(Dossiers::class)->etat($client);
    }

    #[Computed]
    public function concerne(): bool
    {
        return app(Dossiers::class)->concerne($this->client());
    }

    public function peutDeposer(): bool
    {
        return $this->portail() ? auth()->user()?->client_id === $this->clientId : (bool) auth()->user()?->can('create', DossierPiece::class);
    }

    public function openDeposer(?int $typeId = null): void
    {
        abort_unless($this->peutDeposer(), 403);
        $this->reset(['fichier', 'delivreLe', 'expireLe']);
        $this->typeId = $typeId ?? ($this->etat['lignes'][0]['type']->id ?? null);
        $this->resetValidation();
        $this->showDeposer = true;
    }

    public function updatedDelivreLe(): void
    {
        $type = $this->typeId ? PieceType::query()->find($this->typeId) : null;
        if ($type?->validite_mois && $this->delivreLe !== '') {
            try {
                $this->expireLe = CarbonImmutable::parse($this->delivreLe)->addMonthsNoOverflow($type->validite_mois)->toDateString();
            } catch (\Throwable) {
            }
        }
    }

    public function deposer(Dossiers $dossiers): void
    {
        abort_unless($this->peutDeposer(), 403);
        $max = (int) config('citywork.dossier.taille_max_ko');
        $this->validate([
            'typeId' => ['required', 'integer', 'exists:pieces_types,id'],
            'fichier' => ['required', 'file', 'max:'.$max, 'mimes:'.implode(',', Dossiers::TYPES_FICHIERS)],
            'delivreLe' => ['nullable', 'date', 'before_or_equal:today'],
            'expireLe' => ['nullable', 'date', 'after_or_equal:delivreLe'],
        ], attributes: ['typeId' => __('dossiers.type'), 'fichier' => __('dossiers.file', ['max' => intdiv($max, 1024)]), 'delivreLe' => __('dossiers.delivre_le'), 'expireLe' => __('dossiers.expire_le')]);

        try {
            $dossiers->deposer(
                $this->client(), PieceType::query()->findOrFail($this->typeId), $this->fichier,
                $this->delivreLe !== '' ? CarbonImmutable::parse($this->delivreLe) : null,
                $this->expireLe !== '' ? CarbonImmutable::parse($this->expireLe) : null,
                $this->portail(),
            );
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['fichier' => $e->getMessage()]);
        }
        $this->showDeposer = false;
        $this->reset(['fichier', 'delivreLe', 'expireLe']);
        unset($this->etat);
        $this->portail()
            ? $this->toast('success', __('dossiers.portal.sent'), __('dossiers.portal.sent_text'))
            : $this->toast('success', __('dossiers.toast.deposited'));
    }

    public function openValider(int $id): void
    {
        abort_if($this->portail(), 403);
        $piece = $this->piece($id);
        $this->authorize('update', $piece);
        $this->pieceId = $id;
        $this->expireLe = (string) $piece->expire_le?->toDateString();
        $this->resetValidation();
        $this->showValider = true;
    }

    public function valider(Dossiers $dossiers): void
    {
        $piece = $this->piece((int) $this->pieceId);
        abort_if($this->portail(), 403);
        $this->authorize('update', $piece);
        $this->validate(['expireLe' => ['nullable', 'date']], attributes: ['expireLe' => __('dossiers.expire_le')]);
        try {
            $dossiers->valider($piece, $this->expireLe !== '' ? CarbonImmutable::parse($this->expireLe) : null);
        } catch (DomainException $e) {
            $this->toast('error', __('dossiers.validate'), $e->getMessage());

            return;
        }
        $this->showValider = false;
        unset($this->etat);
        $this->toast('success', __('dossiers.toast.validated'));
    }

    public function openRefuser(int $id): void
    {
        abort_if($this->portail(), 403);
        $this->authorize('update', $this->piece($id));
        $this->pieceId = $id;
        $this->motif = '';
        $this->resetValidation();
        $this->showRefuser = true;
    }

    public function refuser(Dossiers $dossiers): void
    {
        abort_if($this->portail(), 403);
        $piece = $this->piece((int) $this->pieceId);
        $this->authorize('update', $piece);
        $this->validate(['motif' => ['required', 'string', 'max:255']], attributes: ['motif' => __('dossiers.refuse_reason')]);
        try {
            $dossiers->refuser($piece, $this->motif);
        } catch (DomainException $e) {
            $this->toast('error', __('dossiers.refuse'), $e->getMessage());

            return;
        }
        $this->showRefuser = false;
        unset($this->etat);
        $this->toast('success', __('dossiers.toast.refused'));
    }

    public function supprimer(int $id, Dossiers $dossiers): void
    {
        $piece = $this->piece($id);
        $this->authorize('update', $piece);
        try {
            $dossiers->supprimer($piece);
        } catch (DomainException $e) {
            $this->toast('error', __('dossiers.delete'), $e->getMessage());

            return;
        }
        unset($this->etat);
        $this->toast('success', __('dossiers.toast.deleted'));
    }

    public function relancer(Dossiers $dossiers): void
    {
        abort_if($this->portail(), 403);
        $this->authorize('create', DossierPiece::class);
        $client = $this->client();
        try {
            $count = $dossiers->relancer($client);
        } catch (DomainException $e) {
            $this->toast('error', __('dossiers.remind'), $e->getMessage());

            return;
        }
        $this->toast('success', __('dossiers.toast.reminded'), __('dossiers.toast.reminded_text', ['count' => $count, 'email' => $client->email]));
    }

    public function render(): View
    {
        return view('livewire.dossiers.dossier-client', ['client' => $this->client()]);
    }

    private function piece(int $id): DossierPiece
    {
        return DossierPiece::query()->where('client_id', $this->clientId)->findOrFail($id);
    }
}
