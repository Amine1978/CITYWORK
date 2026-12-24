<?php

namespace App\Livewire\Courrier;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Centre;
use App\Models\Client;
use App\Services\Mobile\Messager;
use App\Services\Numerisation;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Préférences d'avis de courrier d'un client (canaux, mobile, accord, scan d'office) :
 * sur la fiche client (personnel) et sur le portail (le client lui-même).
 */
class PreferencesAvis extends Component
{
    use Toasts;

    public Client $client;

    /** @var list<string> */
    public array $canaux = [];

    public string $mobile = '';

    public bool $consentement = false;

    public bool $numerisationAuto = false;

    public bool $editing = false;

    public function mount(Client $client): void
    {
        abort_unless($this->peutVoir($client), 403);
        $this->client = $client;
        $this->charger();
    }

    private function portail(): bool
    {
        return (bool) auth()->user()?->estCompteClient();
    }

    private function peutVoir(Client $client): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->estCompteClient() ? $user->client_id === $client->id : $user->can(Permission::CourrierVoir->value));
    }

    private function peutModifier(): bool
    {
        return $this->portail() ? auth()->user()?->client_id === $this->client->id : (bool) auth()->user()?->can(Permission::CourrierGerer->value);
    }

    private function charger(): void
    {
        $this->canaux = $this->client->notif_canaux ?? ['email'];
        $this->mobile = (string) $this->client->mobile;
        $this->consentement = $this->client->notif_consentement_le !== null;
        $this->numerisationAuto = $this->client->numerisation_auto;
    }

    public function edit(): void
    {
        abort_unless($this->peutModifier(), 403);
        $this->charger();
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->editing = false;
        $this->charger();
    }

    public function save(): void
    {
        abort_unless($this->peutModifier(), 403);
        $this->validate([
            'canaux' => ['array'],
            'canaux.*' => ['in:email,sms,whatsapp'],
            'mobile' => ['nullable', 'string', 'max:20'],
        ]);
        $canaux = array_values(array_intersect(['email', 'sms', 'whatsapp'], $this->canaux));
        $mobile = Messager::normaliser($this->mobile);
        $mobileCanal = array_intersect($canaux, ['sms', 'whatsapp']) !== [];

        if ($this->mobile !== '' && $mobile === null) {
            $this->addError('mobile', __('courrier.avis.mobile_required'));

            return;
        }
        if ($mobileCanal && $mobile === null) {
            $this->addError('mobile', __('courrier.avis.mobile_required'));

            return;
        }
        if ($mobileCanal && ! $this->consentement) {
            $this->addError('consentement', __('courrier.avis.consent_required'));

            return;
        }
        if (in_array('email', $canaux, true) && blank($this->client->email)) {
            $this->addError('canaux', __('courrier.avis.email_required'));

            return;
        }

        $this->client->update([
            'notif_canaux' => $canaux,
            'mobile' => $mobile,
            'notif_consentement_le' => $this->consentement ? ($this->client->notif_consentement_le ?? now()) : null,
            'numerisation_auto' => $this->numerisationAuto,
        ]);
        activity('courrier')->performedOn($this->client)->causedBy(auth()->user())
            ->withProperties(['canaux' => $canaux, 'consentement' => $this->consentement, 'portail' => $this->portail()])
            ->log('Préférences d’avis de courrier');

        $this->editing = false;
        $this->charger();
        $this->toast('success', __('courrier.avis.saved'));
    }

    public function render(Numerisation $numerisation): View
    {
        return view('livewire.courrier.preferences-avis', [
            'portail' => $this->portail(),
            'peutModifier' => $this->peutModifier(),
            'actifs' => $this->client->canauxAvis(),
            'incluse' => $numerisation->incluse($this->client),
            'prix' => $numerisation->prix($this->client),
            'centre' => Centre::current()->nom,
        ]);
    }
}
