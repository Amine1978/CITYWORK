{{-- Fenêtre d'envoi d'un contrat pour signature électronique (trait WithSignatureContrat). --}}
<x-ui.modal wire:model="showSignatureModal" :title="__('signatures.send_title')" icon="pencil-square" width="max-w-lg">
    @if ($c = $this->contratASigner)
        <p class="text-sm text-ink-muted dark:text-slate-300">
            <strong class="text-ink dark:text-white">{{ $c->client->raison_sociale }}</strong> — {{ $c->formule->nom }},
            {{ __('contrats.period', ['du' => \App\Support\Fmt::date($c->date_debut), 'au' => \App\Support\Fmt::date($c->date_fin)]) }}
        </p>
        <p class="mt-3 text-sm text-ink-muted dark:text-slate-300">{{ __('signatures.send_text', ['jours' => config('citywork.signature.lien_jours')]) }}</p>
        <x-ui.field class="mt-4" :label="__('signatures.send_email')" for="sig-email" :error="$errors->first('signatureEmail')" required>
            <x-ui.input id="sig-email" type="email" wire:model="signatureEmail" maxlength="190" />
        </x-ui.field>
        @unless (\App\Models\Centre::current()->signature_representant)
            <p class="mt-3 rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">{{ __('signatures.no_centre_signature') }}</p>
        @endunless
    @endif
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
        <x-ui.button icon="paper-airplane" wire:click="envoyerSignature" loading="envoyerSignature">{{ __('signatures.send') }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
