<div>
    <div class="no-print">
        <a href="{{ route('devis.index') }}" wire:navigate class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-primary-700 dark:text-slate-400 dark:hover:text-primary-300">
            <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('devis.back') }}
        </a>

        <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h1 class="font-display text-2xl font-bold text-ink sm:text-3xl dark:text-white">{{ __('devis.quote_n', ['numero' => $devis->numero]) }}</h1>
                <div class="mt-1.5 flex flex-wrap items-center gap-2 text-sm text-ink-muted dark:text-slate-400">
                    <x-ui.badge :color="$etat->color()" dot>{{ $etat->label() }}</x-ui.badge>
                    @if ($devis->client)<a href="{{ route('clients.show', $devis->client_id) }}" wire:navigate class="font-medium text-ink hover:text-primary-700 dark:text-slate-200 dark:hover:text-primary-300">{{ $devis->client->raison_sociale }}</a>@elseif ($devis->prospect)<a href="{{ route('prospects.show', $devis->prospect_id) }}" wire:navigate class="font-medium text-ink hover:text-primary-700 dark:text-slate-200 dark:hover:text-primary-300">{{ $devis->prospect->libelle() }}</a> <x-ui.badge color="info">{{ __('devis.prospect.badge') }}</x-ui.badge>@endif
                    <span aria-hidden="true">·</span>
                    <span>{{ __('devis.issued_on', ['date' => \App\Support\Fmt::date($devis->date)]) }}</span>
                    <span aria-hidden="true">·</span>
                    @if ($devis->facture)
                        <a href="{{ route('factures.show', $devis->facture->id) }}" wire:navigate class="font-medium text-primary-700 hover:underline dark:text-primary-300">{{ __('devis.converted_to', ['numero' => $devis->facture->numero]) }}</a>
                    @else
                        <span>{{ __('devis.valid_until', ['date' => \App\Support\Fmt::date($devis->valable_jusqu_au)]) }}</span>
                    @endif
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($canConvert)
                    <x-ui.button icon="document-check" wire:click="$set('showConvertModal', true)">{{ __('devis.convert') }}</x-ui.button>
                @endif
                @if ($canDelete)
                    <x-ui.button variant="danger-soft" icon="trash" wire:click="$set('showDeleteModal', true)">{{ __('devis.delete') }}</x-ui.button>
                @endif
            </div>
        </header>
    </div>

    @if ($devis->pourProspect() && $devis->estConvertible())
        <p class="no-print mx-auto mb-4 flex max-w-5xl items-start gap-2 rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-900 dark:bg-sky-400/10 dark:text-sky-100">
            <x-heroicon-o-information-circle class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <span>{{ __('devis.errors.prospect') }} <a href="{{ route('prospects.show', $devis->prospect_id) }}" wire:navigate class="font-semibold underline">{{ __('devis.prospect.open') }}</a>@can('create', \App\Models\Client::class) · <a href="{{ route('clients.index', ['prospect' => $devis->prospect_id]) }}" wire:navigate class="font-semibold underline">{{ __('devis.prospect.accepte') }}</a>@endcan</span>
        </p>
    @endif

    <div class="mx-auto max-w-5xl">
        @include('livewire.factures.partials.doc-preview')
    </div>

    @if ($canConvert)
        <x-ui.modal wire:model="showConvertModal" :title="__('devis.convert_title', ['numero' => $devis->numero])" :description="__('devis.convert_text', ['montant' => $devis->net->format()])" icon="document-check">
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="document-check" wire:click="convert" loading="convert">{{ __('devis.convert') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
    @if ($canDelete)
        <x-ui.modal wire:model="showDeleteModal" :title="__('devis.delete_title', ['numero' => $devis->numero])" :description="__('devis.delete_text')" icon="trash" tone="danger">
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button variant="danger" icon="trash" wire:click="delete" loading="delete">{{ __('devis.delete') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
