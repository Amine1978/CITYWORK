@php $fmt = fn (int $m) => \App\Support\Money::ofMillimes($m)->format(); @endphp
<div>
    <x-ui.page-header :title="__('comptabilite.title')" :description="__('comptabilite.description')" icon="calculator">
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="adjustments-horizontal" wire:click="$set('showReglages', true)">{{ __('comptabilite.settings') }}</x-ui.button>
            <x-ui.dropdown width="w-72" align="right">
                <x-slot:trigger>
                    <x-ui.button variant="secondary" icon="document-text" icon-right="chevron-down" aria-haspopup="menu">{{ __('comptabilite.software') }}</x-ui.button>
                </x-slot:trigger>
                <x-ui.dropdown-item icon="document-text" wire:click="telecharger('sage')">
                    <span>{{ __('comptabilite.formats.sage') }}<span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('comptabilite.formats.sage_hint') }}</span></span>
                </x-ui.dropdown-item>
                <x-ui.dropdown-item icon="document-text" wire:click="telecharger('ciel')">
                    <span>{{ __('comptabilite.formats.ciel') }}<span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('comptabilite.formats.ciel_hint') }}</span></span>
                </x-ui.dropdown-item>
                <x-ui.dropdown-item icon="table-cells" wire:click="telecharger('csv')">
                    <span>{{ __('comptabilite.formats.csv') }}<span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('comptabilite.formats.csv_hint') }}</span></span>
                </x-ui.dropdown-item>
            </x-ui.dropdown>
            <x-ui.button icon="arrow-down-tray" wire:click="telecharger('xlsx')" loading="telecharger">{{ __('comptabilite.download_xlsx') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($canEdit)
        <x-parametres.onglets actif="comptabilite" />
    @endif

    {{-- Période --}}
    <div class="card mb-6 flex flex-wrap items-end gap-4 p-4">
        <x-ui.field :label="__('tresorerie.from')" for="cpt-du" class="w-full sm:w-44">
            <x-ui.input id="cpt-du" type="date" wire:model.live="du" />
        </x-ui.field>
        <x-ui.field :label="__('tresorerie.to')" for="cpt-au" class="w-full sm:w-44">
            <x-ui.input id="cpt-au" type="date" wire:model.live="au" />
        </x-ui.field>
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('tresorerie.shortcuts') }}">
            @foreach (['mois_precedent', 'mois', 'trimestre', 'annee'] as $r)
                <x-ui.button variant="ghost" size="sm" wire:click="periode('{{ $r }}')">{{ __('comptabilite.periods.'.$r) }}</x-ui.button>
            @endforeach
        </div>
        <p class="text-sm text-ink-muted sm:ml-auto dark:text-slate-400">{{ __('tresorerie.journal.period', ['du' => \App\Support\Fmt::date($periodeDu), 'au' => \App\Support\Fmt::date($periodeAu)]) }}</p>
    </div>

    {{-- Contrôle et journaux --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @php $equilibre = $totalDebit === $totalCredit && $desequilibres === []; @endphp
        <div @class(['card p-5', 'ring-2 ring-red-300 dark:ring-red-400/40' => ! $equilibre])>
            <p class="text-sm font-medium text-ink-muted dark:text-slate-400">{{ __('comptabilite.balance_check') }}</p>
            <p class="mt-2 flex items-center gap-2 font-display text-xl font-bold">
                @if ($equilibre)
                    <x-heroicon-s-check-circle class="size-6 text-emerald-600" aria-hidden="true" />{{ __('comptabilite.balanced') }}
                @else
                    <x-heroicon-s-x-circle class="size-6 text-red-600" aria-hidden="true" />{{ __('comptabilite.unbalanced') }}
                @endif
            </p>
            <p class="mt-1 text-xs text-ink-muted tabular dark:text-slate-400">{{ __('comptabilite.totals', ['debit' => $fmt($totalDebit), 'credit' => $fmt($totalCredit)]) }}</p>
            @if ($desequilibres)<p class="mt-1 text-xs text-red-700 dark:text-red-300">{{ implode(', ', $desequilibres) }}</p>@endif
        </div>
        @foreach (['ventes', 'achats', 'banque', 'caisse'] as $j)
            @php $code = $journaux[$j]; $info = $parJournal[$code] ?? null; @endphp
            <button type="button" wire:click="$set('journal', '{{ $journal === $code ? '' : $code }}')" aria-pressed="{{ $journal === $code ? 'true' : 'false' }}"
                @class(['card p-5 text-left transition duration-150 hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-primary-600', 'ring-2 ring-primary-500' => $journal === $code])>
                <p class="flex items-center justify-between text-sm font-medium text-ink-muted dark:text-slate-400">
                    {{ __('comptabilite.journals.'.$j) }} <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-xs dark:bg-white/8">{{ $code }}</span>
                </p>
                <p class="mt-2 font-display text-xl font-bold tabular">{{ $fmt($info['debit'] ?? 0) }}</p>
                <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('comptabilite.pieces', $info['pieces'] ?? 0, ['count' => $info['pieces'] ?? 0]) }} · {{ trans_choice('comptabilite.lines', $info['lignes'] ?? 0, ['count' => $info['lignes'] ?? 0]) }}</p>
            </button>
        @endforeach
    </div>

    <div class="grid gap-6 2xl:grid-cols-[1fr_320px]">
        {{-- Écritures --}}
        <x-ui.table :paginator="$lignes" class="min-w-0">
            <x-slot:head>
                <x-ui.th>{{ __('comptabilite.columns.journal') }}</x-ui.th>
                <x-ui.th>{{ __('comptabilite.columns.date') }}</x-ui.th>
                <x-ui.th>{{ __('comptabilite.columns.piece') }}</x-ui.th>
                <x-ui.th>{{ __('comptabilite.columns.compte') }}</x-ui.th>
                <x-ui.th class="hidden lg:table-cell">{{ __('comptabilite.columns.libelle') }}</x-ui.th>
                <x-ui.th align="right">{{ __('comptabilite.columns.debit') }}</x-ui.th>
                <x-ui.th align="right">{{ __('comptabilite.columns.credit') }}</x-ui.th>
            </x-slot:head>
            @forelse ($lignes as $i => $e)
                <tr wire:key="e-{{ $lignes->currentPage() }}-{{ $i }}" class="align-top">
                    <x-ui.td class="font-mono text-xs">{{ $e['journal'] }}</x-ui.td>
                    <x-ui.td class="whitespace-nowrap tabular">@date($e['date'])</x-ui.td>
                    <x-ui.td class="whitespace-nowrap font-mono text-xs">{{ $e['piece'] }}</x-ui.td>
                    <x-ui.td class="font-mono text-xs font-semibold">{{ $e['compte'] }}</x-ui.td>
                    <x-ui.td class="hidden min-w-72 text-xs text-ink-muted lg:table-cell dark:text-slate-400">{{ $e['libelle'] }}</x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap tabular">{{ $e['debit'] ? $fmt($e['debit']) : '' }}</x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap tabular">{{ $e['credit'] ? $fmt($e['credit']) : '' }}</x-ui.td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state :title="__('comptabilite.empty')" :description="__('comptabilite.empty_hint')" illustration="invoice" /></td></tr>
            @endforelse
        </x-ui.table>

        {{-- Balance --}}
        <x-ui.card :title="__('comptabilite.sheets.balance')" :description="__('comptabilite.balance_hint')" :padding="false" class="h-fit">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-ink-muted uppercase dark:text-slate-400">
                    <tr><th class="px-4 py-2">{{ __('comptabilite.columns.compte') }}</th><th class="px-4 py-2 text-right">{{ __('comptabilite.columns.solde') }}</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                    @forelse ($balance as $b)
                        <tr>
                            <td class="px-4 py-2"><span class="font-mono text-xs font-semibold">{{ $b['compte'] }}</span>
                                @if ($libelle = array_search($b['compte'], $comptes, true))<span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('comptabilite.accounts.'.$libelle) }}</span>@elseif ($categorie = $categories[$b['compte']] ?? null)<span class="block text-xs text-ink-muted dark:text-slate-400">{{ $categorie }}</span>@elseif (str_starts_with($b['compte'], '401'))<span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('comptabilite.supplier_account') }}</span>@elseif (str_starts_with($b['compte'], '411'))<span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('comptabilite.client_account') }}</span>@endif
                            </td>
                            <td class="px-4 py-2 text-right tabular">{{ $fmt(abs($b['solde'])) }} <span class="text-xs text-ink-muted">{{ $b['solde'] >= 0 ? __('comptabilite.d') : __('comptabilite.c') }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="px-4 py-4 text-ink-muted">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-ui.card>
    </div>

    {{-- Réglages --}}
    <x-ui.modal wire:model="showReglages" :title="__('comptabilite.settings')" :description="__('comptabilite.settings_hint')" icon="adjustments-horizontal" width="max-w-2xl">
        <fieldset @disabled(! $canEdit) class="space-y-5">
            <div>
                <p class="mb-2 text-sm font-semibold">{{ __('comptabilite.accounts_title') }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (\App\Services\Comptabilite\PlanComptable::COMPTES as $c)
                        <x-ui.field :label="__('comptabilite.accounts.'.$c)" :for="'cpt-'.$c" :error="'comptes.'.$c">
                            <x-ui.input :id="'cpt-'.$c" wire:model="comptes.{{ $c }}" class="font-mono" maxlength="20" />
                        </x-ui.field>
                    @endforeach
                </div>
            </div>
            <div>
                <p class="mb-2 text-sm font-semibold">{{ __('comptabilite.journals_title') }}</p>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach (\App\Services\Comptabilite\PlanComptable::JOURNAUX as $j)
                        <x-ui.field :label="__('comptabilite.journals.'.$j)" :for="'jnl-'.$j" :error="'journaux.'.$j">
                            <x-ui.input :id="'jnl-'.$j" wire:model="journaux.{{ $j }}" class="font-mono uppercase" maxlength="8" />
                        </x-ui.field>
                    @endforeach
                </div>
            </div>
            <x-ui.field :label="__('comptabilite.collectif')" for="cpt-collectif" :hint="__('comptabilite.collectif_hint')" error="collectifClients" class="sm:w-1/2">
                <x-ui.input id="cpt-collectif" wire:model="collectifClients" class="font-mono" maxlength="20" placeholder="411000" />
            </x-ui.field>
            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" wire:model="comptesAttente" class="mt-0.5 size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                <span><span class="font-semibold">{{ __('comptabilite.waiting') }}</span><span class="block text-ink-muted dark:text-slate-400">{{ __('comptabilite.waiting_hint') }}</span></span>
            </label>
            @unless ($canEdit)<p class="text-xs text-ink-muted">{{ __('comptabilite.read_only') }}</p>@endunless
        </fieldset>
        <x-slot:footer>
            @if ($canEdit)
                <x-ui.button variant="ghost" icon="arrow-uturn-left" wire:click="reglagesStandard" class="mr-auto">{{ __('comptabilite.standard') }}</x-ui.button>
            @endif
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            @if ($canEdit)
                <x-ui.button icon="check" wire:click="enregistrerReglages" loading="enregistrerReglages">{{ __('ui.save') }}</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
