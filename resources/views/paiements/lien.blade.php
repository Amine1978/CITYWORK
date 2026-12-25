@php
    $estFacture = $cible instanceof \App\Models\Facture;
    $client = $cible->client_snapshot;
@endphp
<x-layouts.public :title="__('paiements.page.title')">
    <div class="card mx-auto max-w-lg p-6 sm:p-8">
        <div class="mb-6 flex items-start gap-4">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-200"><x-heroicon-o-credit-card class="size-7" aria-hidden="true" /></span>
            <div>
                <h1 class="font-display text-2xl font-bold">{{ __('paiements.page.title') }}</h1>
                <p class="text-sm text-ink-muted dark:text-slate-400">{{ $centre->nom }}</p>
            </div>
        </div>

        <dl class="space-y-2 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4">
            <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('paiements.page.document') }}</dt>
                <dd class="font-semibold">{{ $estFacture ? ($cible->estMemoire() ? __('paiements.page.memoire') : __('paiements.page.facture')) : __('paiements.page.avis') }} {{ $cible->numero }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('paiements.page.client') }}</dt><dd class="text-right font-medium">{{ $client['raison_sociale'] ?? '' }}</dd></div>
            @if ($cible->periode_du)
                <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('paiements.page.period') }}</dt><dd class="tabular">@date($cible->periode_du) – @date($cible->periode_au)</dd></div>
            @endif
            <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('paiements.page.due') }}</dt><dd class="tabular">@date($cible->echeance)</dd></div>
            <div class="flex justify-between gap-3 border-t border-slate-200 pt-2 dark:border-white/10"><dt class="font-semibold">{{ __('paiements.page.amount') }}</dt>
                <dd class="tabular text-lg font-bold">{{ $montant?->format() ?? '—' }}</dd></div>
        </dl>

        @if (session('paiement_erreur'))
            <p class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 dark:bg-red-400/10 dark:text-red-200" role="alert">{{ session('paiement_erreur') }}</p>
        @endif

        @if ($montant)
            <form method="POST" action="{{ $action }}" class="mt-6">
                @csrf
                <x-ui.button type="submit" size="lg" icon="lock-closed" class="w-full">{{ __('paiements.page.pay', ['montant' => $montant->format()]) }}</x-ui.button>
            </form>
            <p class="mt-3 text-center text-xs text-ink-muted dark:text-slate-400">{{ __('paiements.page.secure', ['prestataire' => __('paiements.providers.'.$prestataire)]) }}</p>
        @else
            <p class="mt-6 rounded-xl bg-emerald-50 px-4 py-3 text-center text-sm font-medium text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-200">{{ __('paiements.page.nothing_due') }}</p>
        @endif
    </div>
</x-layouts.public>
