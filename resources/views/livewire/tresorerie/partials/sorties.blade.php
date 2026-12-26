{{-- Sorties de la période : paiements des dépenses, tous modes. --}}
<div class="grid gap-6 xl:grid-cols-3">
    <x-ui.card :title="__('tresorerie.journal.by_mode')" class="self-start">
        <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('tresorerie.journal.total_out') }}</p>
        <p class="font-display tabular mt-1 text-3xl font-bold text-ink dark:text-white">{{ $sorties['total']->format() }}</p>
        <ul class="mt-6 space-y-3 text-sm">
            @foreach ($sorties['modes'] as $m)
                <li class="flex items-center justify-between gap-3">
                    <span class="inline-flex items-center gap-2 font-medium text-ink dark:text-slate-200"><x-dynamic-component :component="'heroicon-o-'.$m['mode']->icon()" class="size-4.5 text-slate-400" aria-hidden="true" />{{ $m['mode']->label() }} <span class="text-xs font-normal text-ink-muted dark:text-slate-400">({{ $m['nombre'] }})</span></span>
                    <span class="font-semibold tabular text-ink dark:text-white">{{ $m['montant']->format() }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-5 text-xs text-ink-muted dark:text-slate-400">{{ __('tresorerie.journal.out_note') }}</p>
    </x-ui.card>
    <div class="min-w-0 xl:col-span-2">
        <x-ui.table :paginator="$sorties['paiements']">
            <x-slot:head>
                <x-ui.th>{{ __('tresorerie.columns.date') }}</x-ui.th><x-ui.th>{{ __('tresorerie.columns.mode') }}</x-ui.th>
                <x-ui.th>{{ __('depenses.fields.libelle') }}</x-ui.th><x-ui.th align="right">{{ __('tresorerie.columns.montant') }}</x-ui.th>
            </x-slot:head>
            @forelse ($sorties['paiements'] as $p)
                <tr wire:key="sortie-{{ $p->id }}" class="hover:bg-slate-50/70 dark:hover:bg-white/2">
                    <x-ui.td class="whitespace-nowrap tabular">@date($p->date)</x-ui.td>
                    <x-ui.td class="whitespace-nowrap">{{ $p->mode->label() }}@if ($p->detail())<p class="max-w-56 truncate text-xs text-ink-muted dark:text-slate-400">{{ $p->detail() }}</p>@endif</x-ui.td>
                    <x-ui.td><a href="{{ route('depenses.show', $p->depense_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $p->depense->libelle }}</a><p class="text-xs text-ink-muted dark:text-slate-400">{{ $p->depense->fournisseur?->nom ?? __('depenses.no_supplier') }}</p></x-ui.td>
                    <x-ui.td align="right" class="font-semibold whitespace-nowrap">{{ $p->montant->format() }}</x-ui.td>
                </tr>
            @empty
                <tr><td colspan="4"><x-ui.empty-state :title="__('tresorerie.journal.empty_out')" illustration="invoice" /></td></tr>
            @endforelse
        </x-ui.table>
    </div>
</div>
