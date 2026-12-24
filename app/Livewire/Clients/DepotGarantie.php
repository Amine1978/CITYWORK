<?php

namespace App\Livewire\Clients;

use App\Enums\ModeReglement;
use App\Livewire\Concerns\Toasts;
use App\Models\Client;
use App\Models\DepotGarantie as Depot;
use App\Models\DepotMouvement;
use App\Models\Facture;
use App\Services\DepotsGarantie;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Carte « Dépôt de garantie » de la fiche client : montant demandé, encaissements, solde à la
 * sortie (imputation sur les impayés, frais de remise en état, remboursement) et reçu.
 *
 * @property-read Depot|null $depot
 * @property-read array<string, mixed> $apercu
 */
class DepotGarantie extends Component
{
    use Toasts;

    public Client $client;

    public bool $showMontantModal = false;

    public bool $showEncaisserModal = false;

    public bool $showSolderModal = false;

    public string $montant = '';

    public string $date = '';

    public string $mode = 'cheque';

    public string $numero = '';

    public string $banque = '';

    public string $reference = '';

    public string $frais = '';

    public string $fraisDesignation = '';

    #[On('depot-maj')]
    public function rafraichir(): void
    {
        unset($this->depot, $this->apercu);
    }

    #[Computed]
    public function depot(): ?Depot
    {
        return app(DepotsGarantie::class)->duClient($this->client);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function apercu(): array
    {
        $service = app(DepotsGarantie::class);

        return $service->apercuSolde($this->client, $this->depot) + ['soldable' => $service->soldable($this->client)];
    }

    public function editMontant(): void
    {
        $depot = $this->depot ?? app(DepotsGarantie::class)->duClient($this->client, creer: true);
        $this->authorize('update', $depot);
        unset($this->depot);
        $propose = $depot?->contrat ? app(DepotsGarantie::class)->montantPropose($depot->contrat) : Money::zero();
        $this->montant = ($depot->montant->isZero() ? $propose : $depot->montant)->toInput();
        $this->resetValidation();
        $this->showMontantModal = true;
    }

    public function saveMontant(DepotsGarantie $service): void
    {
        $depot = $this->depot;
        abort_if($depot === null, 404);
        $this->authorize('update', $depot);
        $this->validate(['montant' => ['required', 'string', 'regex:/^\d{1,9}([.,]\d{1,3})?$/']], attributes: ['montant' => __('depots.amount')]);
        try {
            $service->modifierMontant($depot, Money::parse($this->montant));
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['montant' => $e->getMessage()]);
        }
        $this->showMontantModal = false;
        $this->rafraichir();
        $this->toast('success', __('ui.saved'));
    }

    public function openEncaisser(): void
    {
        $depot = $this->depot;
        abort_if($depot === null, 404);
        $this->authorize('update', $depot);
        $this->fill(['date' => CarbonImmutable::today()->toDateString(), 'mode' => ModeReglement::Cheque->value, 'numero' => '', 'banque' => '', 'reference' => '',
            'montant' => $depot->resteAEncaisser()->toInput()]);
        $this->resetValidation();
        $this->showEncaisserModal = true;
    }

    public function encaisser(DepotsGarantie $service): void
    {
        $depot = $this->depot;
        abort_if($depot === null, 404);
        $this->authorize('update', $depot);
        $this->validate($this->reglesMode() + ['montant' => ['required', 'string', 'regex:/^\d{1,9}([.,]\d{1,3})?$/']], attributes: $this->attributs());
        try {
            $service->encaisser($depot, $this->donnees() + ['montant' => Money::parse($this->montant)]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['montant' => $e->getMessage()]);
        }
        $this->showEncaisserModal = false;
        $this->rafraichir();
        $this->toast('success', __('depots.cashed_toast'));
    }

    public function supprimerEncaissement(int $id, DepotsGarantie $service): void
    {
        $m = DepotMouvement::query()->whereKey($id)->whereHas('depot', fn ($q) => $q->where('client_id', $this->client->id))->firstOrFail();
        $this->authorize('update', $m->depot);
        try {
            $service->supprimerEncaissement($m);
        } catch (DomainException $e) {
            $this->toast('error', __('depots.title'), $e->getMessage());

            return;
        }
        $this->rafraichir();
        $this->toast('success', __('depots.deleted'));
    }

    public function openSolder(): void
    {
        $this->autoriserSolde();
        $this->fill(['date' => CarbonImmutable::today()->toDateString(), 'mode' => ModeReglement::Virement->value, 'numero' => '', 'banque' => '', 'reference' => '', 'frais' => '', 'fraisDesignation' => '']);
        $this->resetValidation();
        $this->showSolderModal = true;
    }

    public function solder(DepotsGarantie $service): void
    {
        $this->autoriserSolde();
        $this->validate($this->reglesMode() + [
            'frais' => ['nullable', 'string', 'regex:/^\d{1,9}([.,]\d{1,3})?$/'],
            'fraisDesignation' => ['nullable', 'string', 'max:80'],
        ], attributes: $this->attributs());
        try {
            $r = $service->solder($this->client, $this->donnees() + [
                'frais' => $this->frais !== '' ? Money::parse($this->frais) : null,
                'frais_designation' => $this->fraisDesignation,
            ]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['date' => $e->getMessage()]);
        }
        $this->showSolderModal = false;
        $this->rafraichir();
        $this->toast('success', __('depots.settled_toast'), __('depots.settled_text', ['impute' => $r['impute']->format(), 'rembourse' => $r['rembourse']->plus($r['trop_percu'])->format()]));
        $this->dispatch('$refresh')->to(ClientShow::class);
    }

    /**
     * Modes de remboursement et d'encaissement : ceux de la caisse et de la banque.
     *
     * @return list<ModeReglement>
     */
    public function modes(): array
    {
        return [ModeReglement::Especes, ModeReglement::Cheque, ModeReglement::Virement, ModeReglement::Carte];
    }

    public function render(): View
    {
        return view('livewire.clients.depot-garantie');
    }

    private function autoriserSolde(): void
    {
        $depot = $this->depot;
        if ($depot) {
            $this->authorize('solder', $depot);
        } else {
            $this->authorize('create', Facture::class);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglesMode(): array
    {
        return [
            'date' => ['required', 'date', 'before_or_equal:today'],
            'mode' => ['required', Rule::in(array_map(fn (ModeReglement $m) => $m->value, $this->modes()))],
            'numero' => [Rule::requiredIf($this->mode === ModeReglement::Cheque->value), 'nullable', 'string', 'max:40'],
            'banque' => ['nullable', 'string', 'max:80'],
            'reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function attributs(): array
    {
        return [
            'date' => __('factures.payment.date'), 'mode' => __('factures.payment.mode'), 'numero' => __('factures.payment.numero'),
            'banque' => __('factures.payment.banque'), 'reference' => __('factures.payment.reference'), 'montant' => __('factures.payment.montant'),
            'frais' => __('depots.repair'), 'fraisDesignation' => __('depots.repair_label'),
        ];
    }

    /**
     * @return array{date: CarbonImmutable, mode: ModeReglement, numero: string|null, banque: string|null, reference: string|null}
     */
    private function donnees(): array
    {
        return [
            'date' => CarbonImmutable::parse($this->date), 'mode' => ModeReglement::from($this->mode),
            'numero' => trim($this->numero) ?: null, 'banque' => trim($this->banque) ?: null, 'reference' => trim($this->reference) ?: null,
        ];
    }
}
