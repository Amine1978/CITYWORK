<x-layouts.public :title="__('paiements.simulation.title')">
    <div class="card mx-auto max-w-lg p-8">
        <p class="mb-4 flex gap-2 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-400/10 dark:text-amber-200">
            <x-heroicon-o-beaker class="size-5 shrink-0" aria-hidden="true" />{{ __('paiements.simulation.warning') }}
        </p>
        <h1 class="font-display text-2xl font-bold">{{ __('paiements.simulation.title') }}</h1>
        <p class="mt-2 text-ink-muted dark:text-slate-300">{{ __('paiements.simulation.text', ['montant' => $paiement->montant->format(), 'centre' => $centre->nom]) }}</p>
        <form method="POST" action="{{ route('paiement.simuler', $paiement) }}" class="mt-6 grid gap-3 sm:grid-cols-2">
            @csrf
            <x-ui.button type="submit" name="issue" value="paye" icon="check">{{ __('paiements.simulation.accept') }}</x-ui.button>
            <x-ui.button type="submit" name="issue" value="echoue" variant="secondary" icon="x-mark">{{ __('paiements.simulation.refuse') }}</x-ui.button>
        </form>
    </div>
</x-layouts.public>
