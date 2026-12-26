<div>
    <x-ui.page-header :title="__('avis.portal.title')" :description="__('avis.portal.description')" icon="calendar-days" />

    <x-ui.table :paginator="$this->avis" blocs>
        <x-slot:head>
            <x-ui.th>{{ __('avis.columns.numero') }}</x-ui.th>
            <x-ui.th class="hidden md:table-cell">{{ __('avis.columns.period') }}</x-ui.th>
            <x-ui.th align="right">{{ __('avis.columns.net') }}</x-ui.th>
            <x-ui.th>{{ __('avis.columns.due') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->avis as $a)
            @php $piece = $pieces[$a->id] ?? null; @endphp
            <tr wire:key="pa-{{ $a->id }}">
                <x-ui.td class="whitespace-nowrap">
                    <p class="font-mono text-sm font-semibold">{{ $a->numero }}</p>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ $a->moisLabel() }}</p>
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular md:table-cell">@date($a->periode_du) – @date($a->periode_au)</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ $a->net->format() }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <p class="tabular">@date($a->echeance)</p>
                    @if ($piece)<p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ __('avis.portal.billed', ['numero' => $piece->numero]) }}</p>@endif
                </x-ui.td>
                <x-ui.td align="right">
                    <div class="inline-flex gap-1">
                    @if (isset($payables[$a->id]))
                        <form method="POST" action="{{ route('portal.payer', ['type' => 'avis', 'id' => $a->id]) }}">
                            @csrf
                            <x-ui.button type="submit" size="sm" icon="credit-card" :title="__('paiements.pay_amount', ['montant' => $payables[$a->id]->format()])">{{ __('paiements.pay_online') }}</x-ui.button>
                        </form>
                    @endif
                    <x-ui.button variant="secondary" size="sm" icon="arrow-down-tray" :href="route('portal.avis.download', [$a, 'pdf'])" target="_blank" :title="__('portal.download_pdf', ['numero' => $a->numero])">
                        {{ __('portal.pdf') }}<span class="sr-only"> {{ $a->numero }}</span>
                    </x-ui.button>
                    </div>
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="5"><x-ui.empty-state :title="__('avis.portal.empty')" illustration="invoice" /></td></tr>
        @endforelse
    </x-ui.table>
</div>
