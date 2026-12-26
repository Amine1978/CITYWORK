<div>
    <x-ui.page-header :title="__('portal.factures.title')" :description="__('portal.factures.description')" icon="document-currency-euro" />

    <x-ui.table :paginator="$this->factures" blocs>
        <x-slot:toolbar>
            <div class="flex gap-1 rounded-xl bg-slate-100 p-1 dark:bg-white/6" role="group" aria-label="{{ __('portal.factures.title') }}">
                @foreach (__('portal.factures.filters') as $cle => $libelle)
                    <button type="button" wire:click="$set('filtre', '{{ $cle }}')" aria-pressed="{{ $filtre === $cle ? 'true' : 'false' }}"
                        @class(['rounded-lg px-3 py-1.5 text-sm font-medium transition duration-150 focus-visible:outline-2 focus-visible:outline-primary-600',
                            'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $filtre === $cle,
                            'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $filtre !== $cle])>{{ $libelle }}</button>
                @endforeach
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th>{{ __('portal.factures.columns.facture') }}</x-ui.th>
            <x-ui.th class="hidden md:table-cell">{{ __('portal.factures.columns.periode') }}</x-ui.th>
            <x-ui.th align="right">{{ __('portal.factures.columns.net') }}</x-ui.th>
            <x-ui.th>{{ __('portal.factures.columns.statut') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->factures as $f)
            <tr wire:key="pf-{{ $f->id }}">
                <x-ui.td class="whitespace-nowrap">
                    <p class="flex items-center gap-1.5"><span class="font-mono text-sm font-semibold">{{ $f->numero }}</span>@if ($f->estMemoire())<x-ui.badge color="info">{{ __('factures.memoire.short') }}</x-ui.badge>@endif</p>
                    @if ($f->vientDUnMemoire())<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('portal.factures.from_memoire', ['numero' => $f->memoire_numero]) }}</p>@endif
                    <p class="text-xs text-ink-muted dark:text-slate-400">@date($f->date)</p>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('portal.due', ['date' => \App\Support\Fmt::date($f->echeance)]) }}</p>
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular md:table-cell">
                    @if ($f->periode_du)@date($f->periode_du) – @date($f->periode_au)@else — @endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    <p class="tabular font-semibold">{{ $f->net->format() }}</p>
                    @if ($f->reste()->isPositive() && ! $f->reste()->equals($f->net))
                        <p class="tabular text-xs text-ink-muted dark:text-slate-400">{{ __('factures.partial_rest', ['reste' => $f->reste()->format()]) }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td>
                    <x-ui.badge :color="$f->statutColor()" dot>{{ $f->statutLabel() }}</x-ui.badge>
                    @if ($f->avoir)<p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ $f->avoir->partiel ? __('factures.partial_credit_short', ['numero' => $f->avoir->numero, 'montant' => $f->avoir->net->format()]) : __('portal.factures.cancelled_by', ['numero' => $f->avoir->numero]) }}</p>@endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    <div class="inline-flex gap-1">
                        @if (in_array($f->id, $payables, true))
                            <form method="POST" action="{{ route('portal.payer', ['type' => 'facture', 'id' => $f->id]) }}">
                                @csrf
                                <x-ui.button type="submit" size="sm" icon="credit-card" :title="__('paiements.pay_amount', ['montant' => $f->reste()->format()])">{{ __('paiements.pay_online') }}</x-ui.button>
                            </form>
                        @endif
                        <x-ui.button variant="ghost" size="sm" icon="banknotes" wire:click="basculer({{ $f->id }})" :aria-expanded="$ouverte === $f->id ? 'true' : 'false'" :title="__('portal.factures.show_payments')">
                            <span class="sr-only">{{ __('portal.factures.show_payments') }}</span>
                        </x-ui.button>
                        <x-ui.button variant="secondary" size="sm" icon="arrow-down-tray" :href="route('portal.factures.download', [$f, 'pdf'])" target="_blank" :title="__('portal.download_pdf', ['numero' => $f->numero])">
                            {{ __('portal.pdf') }}<span class="sr-only"> {{ $f->numero }}</span>
                        </x-ui.button>
                    </div>
                </x-ui.td>
            </tr>
            @if ($ouverte === $f->id)
                <tr wire:key="pf-r-{{ $f->id }}" class="bg-slate-50/70 dark:bg-white/3">
                    <td colspan="5" class="px-4 py-3">
                        <p class="mb-2 text-xs font-semibold tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('portal.factures.payments') }} · {{ $f->numero }}</p>
                        <ul class="grid gap-1 text-sm sm:max-w-lg">
                            @forelse ($f->reglements as $r)
                                <li class="flex justify-between gap-4"><span>@date($r->date) · {{ $r->mode->label() }}</span><span class="tabular font-medium">{{ $r->montant->format() }}</span></li>
                            @empty
                                <li class="text-ink-muted dark:text-slate-400">{{ __('portal.factures.no_payment') }}</li>
                            @endforelse
                        </ul>
                    </td>
                </tr>
            @endif
        @empty
            <tr><td colspan="5"><x-ui.empty-state :title="__('portal.factures.empty')" illustration="invoice" /></td></tr>
        @endforelse
    </x-ui.table>
</div>
