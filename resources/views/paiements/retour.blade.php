@php
    $etat = match ($paiement->statut) {
        \App\Models\PaiementEnLigne::PAYE, \App\Models\PaiementEnLigne::A_VERIFIER => ['check-badge', 'bg-emerald-50 text-emerald-600 dark:bg-emerald-400/10 dark:text-emerald-300', 'paid'],
        \App\Models\PaiementEnLigne::ECHOUE => ['x-circle', 'bg-red-50 text-red-600 dark:bg-red-400/10 dark:text-red-300', 'failed'],
        default => ['clock', 'bg-amber-50 text-amber-600 dark:bg-amber-400/10 dark:text-amber-300', 'pending'],
    };
@endphp
<x-layouts.public :title="__('paiements.result.'.$etat[2].'_title')">
    <div class="card mx-auto max-w-lg p-8 text-center">
        <span class="mx-auto mb-4 flex size-14 items-center justify-center rounded-full {{ $etat[1] }}"><x-dynamic-component :component="'heroicon-o-'.$etat[0]" class="size-8" aria-hidden="true" /></span>
        <h1 class="font-display text-2xl font-bold">{{ __('paiements.result.'.$etat[2].'_title') }}</h1>
        <p class="mt-2 text-ink-muted dark:text-slate-300">
            {{ __('paiements.result.'.$etat[2].'_text', ['montant' => $paiement->montant->format(), 'numero' => $paiement->facture?->numero ?? '', 'centre' => $centre->nom]) }}
        </p>
        @if ($paiement->reference_prestataire)
            <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('paiements.result.reference', ['reference' => $paiement->reference_prestataire]) }}</p>
        @endif
        @auth
            @if (auth()->user()->estCompteClient())
                <x-ui.button class="mt-6" variant="secondary" icon="arrow-left" :href="route('portal.factures')">{{ __('paiements.result.back_portal') }}</x-ui.button>
            @endif
        @endauth
    </div>
</x-layouts.public>
