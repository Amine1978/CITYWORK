<div>
    <div class="no-print">
        <a href="{{ route('clients.show', $contrat->client_id) }}" wire:navigate class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-primary-700 dark:text-slate-400 dark:hover:text-primary-300">
            <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('actes.back_to_client') }}
        </a>

        <header class="mb-6">
            <h1 class="font-display text-2xl font-bold text-ink sm:text-3xl dark:text-white">{{ $acte['title'] }}</h1>
            <p class="mt-1.5 text-sm text-ink-muted dark:text-slate-400">
                <span class="font-medium text-ink dark:text-slate-200">{{ $contrat->client->raison_sociale }}</span>
                <span aria-hidden="true">·</span>
                {{ __('actes.contract_of', ['du' => $acte['du'], 'au' => $acte['au']]) }}
                <span aria-hidden="true">·</span>
                {{ $acte['formule'] }}
            </p>
        </header>

        @if (count($onglets) > 1)
            <nav class="mb-4 inline-flex rounded-xl bg-white p-1 shadow-xs ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10" aria-label="{{ __('actes.documents') }}">
                @foreach ($onglets as $key => $label)
                    <a href="{{ route('contrats.document', ['contrat' => $contrat->id, 'type' => $key]) }}" wire:navigate @if ($type === $key) aria-current="page" @endif
                        @class([
                            'rounded-lg px-3 py-1.5 text-sm font-semibold transition duration-150',
                            'bg-primary-600 text-white dark:bg-primary-500 dark:text-primary-950' => $type === $key,
                            'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $type !== $key,
                        ])>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </div>

    <div class="max-w-[900px] space-y-4">
        <div class="no-print flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-100" role="note">
            <x-heroicon-o-scale class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <p>{{ __('actes.legal_notice') }}</p>
        </div>

        <section class="card overflow-hidden print:border-0 print:shadow-none" aria-label="{{ $acte['title'] }}">
            <div class="no-print flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 dark:border-white/6">
                <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('actes.page_hint') }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    @can('update', \App\Models\ModeleActe::class)
                        <x-ui.button variant="ghost" size="sm" icon="pencil-square" :href="route('modeles.edit', ['modele' => \App\Support\Actes::typeModele($acte)->value, 'apercu' => $contrat->id])" wire:navigate>{{ __('modeles.edit_link') }}</x-ui.button>
                    @endcan
                    <x-ui.button variant="secondary" size="sm" icon="printer" x-on:click="window.print()">{{ __('factures.print') }}</x-ui.button>
                    @include('documents.partials.telecharger', ['liens' => $telechargements])
                </div>
            </div>
            <div class="acte-lecture overflow-x-auto bg-slate-100/70 p-3 sm:p-6 print:bg-white print:p-0 dark:bg-black/20">
                <div class="mx-auto max-w-[820px] sm:min-w-[640px] rounded-lg shadow-soft print:min-w-0 print:shadow-none">
                    @include('documents.actes.'.$type, ['acte' => $acte])
                </div>
            </div>
        </section>
    </div>
</div>
