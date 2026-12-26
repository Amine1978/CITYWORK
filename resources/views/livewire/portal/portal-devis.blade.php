<div>
    <x-ui.page-header :title="__('portal.devis.title')" :description="__('portal.devis.description')" icon="clipboard-document-list" />

    <x-ui.table :paginator="$this->devis" blocs>
        <x-slot:head>
            <x-ui.th>{{ __('portal.devis.columns.devis') }}</x-ui.th>
            <x-ui.th class="hidden md:table-cell">{{ __('portal.devis.columns.periode') }}</x-ui.th>
            <x-ui.th align="right">{{ __('portal.devis.columns.net') }}</x-ui.th>
            <x-ui.th>{{ __('portal.devis.columns.etat') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->devis as $d)
            @php $etat = $d->etat(); @endphp
            <tr wire:key="pd-{{ $d->id }}">
                <x-ui.td class="whitespace-nowrap">
                    <p class="font-mono text-sm font-semibold">{{ $d->numero }}</p>
                    <p class="text-xs text-ink-muted dark:text-slate-400">@date($d->date) · {{ __('portal.devis.valid_until', ['date' => \App\Support\Fmt::date($d->valable_jusqu_au)]) }}</p>
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular md:table-cell">@date($d->periode_du) – @date($d->periode_au)</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ $d->net->format() }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <x-ui.badge :color="$etat->color()" dot>{{ $etat->label() }}</x-ui.badge>
                    @if ($d->facture)<p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ __('portal.devis.converted', ['numero' => $d->facture->numero]) }}</p>@endif
                </x-ui.td>
                <x-ui.td align="right">
                    <x-ui.button variant="secondary" size="sm" icon="arrow-down-tray" :href="route('portal.devis.download', [$d, 'pdf'])" target="_blank" :title="__('portal.download_pdf', ['numero' => $d->numero])">
                        {{ __('portal.pdf') }}<span class="sr-only"> {{ $d->numero }}</span>
                    </x-ui.button>
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="5"><x-ui.empty-state :title="__('portal.devis.empty')" illustration="invoice" /></td></tr>
        @endforelse
    </x-ui.table>
</div>
