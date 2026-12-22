<?php

namespace App\Livewire\Signatures;

use App\Livewire\Concerns\Toasts;
use App\Models\Centre;
use App\Models\SignatureContrat;
use App\Services\SignaturesContrats;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Page de signature d'un contrat : par lien personnel (sans compte) ou depuis le portail.
 * Lecture du texte figé à l'envoi, identité et consentement, code par e-mail, signature
 * tracée ou saisie, puis contrat signé à télécharger.
 */
#[Title('Signature du contrat')]
class SignerContrat extends Component
{
    use Toasts;

    #[Locked]
    public int $signatureId;

    /** Jeton du lien (vide sur le portail) : sert au lien de téléchargement après signature. */
    #[Locked]
    public string $jeton = '';

    public string $nom = '';

    public string $qualite = '';

    public bool $consentement = false;

    public string $code = '';

    public bool $codeEnvoye = false;

    public string $mode = 'trace';

    public string $image = '';

    public function mount(?string $jeton = null, ?SignatureContrat $signature = null): void
    {
        if ($jeton !== null) {
            $trouvee = SignatureContrat::parJeton($jeton);
            abort_if($trouvee === null, 404);
            $this->jeton = $jeton;
            $signature = $trouvee;
        } else {
            // Portail : la liaison de route passe par le scope du portail (ses contrats seulement).
            abort_unless($signature !== null && auth()->user()?->client_id !== null, 404);
        }
        $this->signatureId = $signature->id;
        $this->nom = (string) ($signature->acte['client']['contact'] ?? '');

        if ($signature->estOuverte()) {
            app(SignaturesContrats::class)->ouverte($signature, request()->ip());
        }
    }

    private function signature(): SignatureContrat
    {
        return SignatureContrat::query()->withoutGlobalScopes()->with('contrat.client')->findOrFail($this->signatureId);
    }

    public function envoyerCode(SignaturesContrats $service): void
    {
        $this->validate([
            'nom' => ['required', 'string', 'min:3', 'max:120'],
            'qualite' => ['nullable', 'string', 'max:120'],
            'consentement' => ['accepted'],
        ], [], ['nom' => __('signatures.page.nom'), 'qualite' => __('signatures.page.qualite'), 'consentement' => __('signatures.page.consent')]);

        if (RateLimiter::tooManyAttempts('signature-code:'.request()->ip(), 10)) {
            $this->addError('code', __('signatures.errors.code_wait', ['secondes' => RateLimiter::availableIn('signature-code:'.request()->ip())]));

            return;
        }
        RateLimiter::hit('signature-code:'.request()->ip(), 3600);

        try {
            $service->envoyerCode($this->signature(), request()->ip());
        } catch (DomainException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }
        $this->codeEnvoye = true;
        $this->resetErrorBag('code');
    }

    public function signer(SignaturesContrats $service): void
    {
        $this->validate([
            'nom' => ['required', 'string', 'min:3', 'max:120'],
            'qualite' => ['nullable', 'string', 'max:120'],
            'consentement' => ['accepted'],
            'code' => ['required', 'regex:/^\s*\d{3}\s?\d{3}\s*$/'],
            'mode' => ['required', 'in:trace,saisie'],
            'image' => ['required', 'string', 'max:600000'],
        ], ['image.required' => __('signatures.errors.empty')], [
            'nom' => __('signatures.page.nom'), 'consentement' => __('signatures.page.consent'), 'code' => __('signatures.page.code'),
        ]);

        try {
            $service->signer($this->signature(), [
                'nom' => $this->nom, 'qualite' => $this->qualite, 'code' => $this->code, 'image' => $this->image,
                'mode' => $this->mode, 'ip' => request()->ip(), 'user_agent' => request()->userAgent(),
            ]);
        } catch (InvalidArgumentException $e) {
            $this->addError('image', $e->getMessage());

            return;
        } catch (DomainException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }
        $this->reset(['code', 'image']);
        $this->toast('success', __('signatures.page.done_title'));
    }

    public function render(): View
    {
        $signature = $this->signature();
        $layout = $this->jeton !== '' ? 'components.layouts.public' : 'components.layouts.portal';

        return view('livewire.signatures.signer-contrat', [
            'signature' => $signature,
            'centre' => Centre::current(),
            'emailMasque' => SignaturesContrats::masquer($signature->email),
            'lienPdf' => $signature->estSignee()
                ? ($this->jeton !== '' ? route('signature.pdf', $this->jeton) : route('portal.signature.pdf', $signature))
                : null,
        ])->layout($layout);
    }
}
