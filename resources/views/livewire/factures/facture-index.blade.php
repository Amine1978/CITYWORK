<div>
    <x-ui.page-header :title="__('factures.title')" :description="__('factures.description')" icon="document-currency-euro">
        @if ($canBill || $canExport)
            <x-slot:actions>
                @if ($canExport)
                    <x-ui.button variant="secondary" icon="arrow-down-tray" wire:click="openExport">{{ __('exports.export') }}</x-ui.button>
                @endif
                @if ($canBill)
                    <x-ui.button icon="sparkles" wire:click="openBill">{{ __('factures.bill_month') }}</x-ui.button>
                @endif
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    {{-- Indicateurs --}}
    @php $kpi = $this->kpi; @endphp
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat :label="__('factures.kpi.billed', ['mois' => $kpi['mois']])" :value="$kpi['facture']->format()" icon="document-currency-euro" tone="night"
            :hint="trans_choice('factures.kpi.billed_hint', $kpi['nb'], ['count' => $kpi['nb']])" />
        <x-ui.stat :label="__('factures.kpi.rest')" :value="$kpi['reste']->format()" icon="clock" tone="amber"
            :hint="trans_choice('factures.kpi.rest_hint', $kpi['ouvertes'], ['count' => $kpi['ouvertes']])"
            :href="route('factures.index', ['statut' => 'ouvertes'])" />
        <x-ui.stat :label="__('factures.kpi.late')" :value="$kpi['reste_retard']->format()" icon="exclamation-triangle" :tone="$kpi['retard'] ? 'danger' : 'success'"
            :hint="trans_choice('factures.kpi.rest_hint', $kpi['retard'], ['count' => $kpi['retard']])"
            :href="route('factures.index', ['statut' => 'retard'])" />
        <x-ui.stat :label="__('factures.kpi.cashed', ['mois' => $kpi['mois']])" :value="$kpi['encaisse']->format()" icon="banknotes" tone="success"
            :hint="__('factures.kpi.cashed_hint')" />
    </div>

    <x-ui.table :paginator="$this->factures">
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('factures.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="statut" :aria-label="__('factures.columns.status')">
                    <option value="">{{ __('factures.filters.all_statuts') }}</option>
                    <option value="ouvertes">{{ __('factures.filters.ouvertes') }}</option>
                    <option value="retard">{{ __('factures.filters.retard') }}</option>
                    @foreach (\App\Enums\StatutFacture::cases() as $s)
                        <option value="{{ $s->value }}">{{ $s->label() }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-48">
                <x-ui.select wire:model.live="nature" :aria-label="__('factures.filters.all_natures')">
                    <option value="">{{ __('factures.filters.all_natures') }}</option>
                    @foreach (\App\Enums\NatureFacture::cases() as $n)
                        <option value="{{ $n->value }}">{{ $n->label() }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="type" :aria-label="__('factures.filters.all_types')">
                    <option value="">{{ __('factures.filters.all_types') }}</option>
                    @foreach ($types as $t)
                        <option value="{{ $t->value }}">{{ $t->label() }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="flex w-full items-center gap-2 sm:w-auto">
                <x-ui.input type="date" wire:model.live="du" class="sm:w-40" :aria-label="__('factures.filters.from')" />
                <span class="text-sm text-ink-muted dark:text-slate-400" aria-hidden="true">→</span>
                <x-ui.input type="date" wire:model.live="au" class="sm:w-40" :aria-label="__('factures.filters.to')" />
            </div>
            @if ($search !== '' || $statut !== '' || $nature !== '' || $type !== '' || $du !== '' || $au !== '')
                <x-ui.button variant="ghost" size="sm" icon="x-mark" wire:click="resetFilters">{{ __('ui.reset') }}</x-ui.button>
            @endif
            <div wire:loading.delay class="ml-auto text-xs text-ink-muted dark:text-slate-400">{{ __('ui.loading') }}</div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th sort="numero" :field="$sortField" :direction="$sortDirection">{{ __('factures.columns.numero') }}</x-ui.th>
            <x-ui.th sort="date" :field="$sortField" :direction="$sortDirection" class="hidden lg:table-cell">{{ __('factures.columns.date') }}</x-ui.th>
            <x-ui.th>{{ __('factures.columns.client') }}</x-ui.th>
            <x-ui.th class="hidden 2xl:table-cell">{{ __('factures.columns.object') }}</x-ui.th>
            <x-ui.th sort="net" :field="$sortField" :direction="$sortDirection" align="right">{{ __('factures.columns.net') }}</x-ui.th>
            <x-ui.th align="right" class="hidden lg:table-cell">{{ __('factures.columns.rest') }}</x-ui.th>
            <x-ui.th sort="echeance" :field="$sortField" :direction="$sortDirection">{{ __('factures.columns.status') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->factures as $f)
            <tr wire:key="facture-{{ $f->id }}" @class([
                'transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2',
                'opacity-60' => $f->statut === \App\Enums\StatutFacture::Annulee,
            ])>
                <x-ui.td class="whitespace-nowrap">
                    <span class="flex items-center gap-1.5">
                        <a href="{{ route('factures.show', $f) }}" wire:navigate class="font-mono text-sm font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ $f->numero }}</a>
                        @if ($f->estMemoire())<x-ui.badge color="info">{{ __('factures.memoire.short') }}</x-ui.badge>@endif
                        @if ($f->electronique)
                            <x-ui.badge :color="$f->electronique->statut->color()" :title="__('elfatoora.title').' : '.$f->electronique->statut->label()">TTN<span class="sr-only"> : {{ $f->electronique->statut->label() }}</span></x-ui.badge>
                        @endif
                    </span>
                    <p class="text-xs text-ink-muted dark:text-slate-400">
                        {{ match ($f->type) {
                            \App\Enums\TypeFacture::Devis => __('factures.from_quote', ['numero' => $f->devis?->numero]),
                            \App\Enums\TypeFacture::Abonnement => __('factures.subscription_month', ['mois' => $f->moisLabel()]),
                            default => $f->type->label(),
                        } }}@if ($f->vientDUnMemoire()) · {{ $f->memoire_numero }}@endif
                    </p>
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular lg:table-cell">@date($f->date)</x-ui.td>
                <x-ui.td class="min-w-44">
                    <a href="{{ route('clients.show', $f->client_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $f->client->raison_sociale }}</a>
                    <p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ $f->client->compte_comptable }}</p>
                </x-ui.td>
                <x-ui.td class="hidden max-w-72 2xl:table-cell">
                    <p class="truncate text-sm" title="{{ $f->lignes->first()?->designation }}">{{ $f->lignes->first()?->designation }}</p>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">@money($f->net)</x-ui.td>
                <x-ui.td align="right" class="hidden whitespace-nowrap tabular lg:table-cell">
                    @if ($f->statut->estOuverte())@money($f->reste())@else<span class="text-ink-muted dark:text-slate-500">—</span>@endif
                </x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <x-ui.badge :color="$f->statutColor()" dot>{{ $f->estEnRetard() || $f->estMemoire() ? $f->statutLabel() : $f->statut->label() }}</x-ui.badge>
                    @if ($f->statut->estOuverte())
                        <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ __('factures.due_on', ['date' => \App\Support\Fmt::date($f->echeance)]) }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @can('pay', $f)
                        <x-ui.button variant="soft" size="sm" icon="banknotes" :href="route('factures.show', ['facture' => $f, 'regler' => 1])" wire:navigate :title="__('factures.pay')"><span class="max-xl:sr-only">{{ __('factures.pay') }}</span></x-ui.button>
                    @else
                        <x-ui.button variant="ghost" size="sm" icon="eye" :href="route('factures.show', $f)" wire:navigate :aria-label="__('ui.view')" />
                    @endcan
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="8">
                    @if ($search !== '' || $statut !== '' || $type !== '' || $du !== '' || $au !== '')
                        <x-ui.empty-state :title="__('factures.empty_title')" :description="__('factures.empty_filtered')" illustration="search" />
                    @else
                        <x-ui.empty-state :title="__('factures.empty_title')" :description="__('factures.empty_text')" illustration="invoice">
                            @if ($canBill)
                                <x-ui.button icon="sparkles" wire:click="openBill">{{ __('factures.bill_month') }}</x-ui.button>
                            @endif
                        </x-ui.empty-state>
                    @endif
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    {{-- Facturer les abonnements du mois --}}
    @if ($canBill)
        <x-ui.modal wire:model="showBillModal" :title="__('factures.bill_month_title')" :description="__('factures.bill_month_text')" icon="sparkles" width="max-w-2xl">
            <div class="space-y-4">
                <x-ui.field :label="__('factures.month')" for="bill-mois" error="mois" class="max-w-56">
                    <x-ui.input type="month" id="bill-mois" wire:model.live="mois" />
                </x-ui.field>

                @php
                    $liste = $this->aFacturer;
                    $moisLabel = preg_match('/^\d{4}-\d{2}$/', $mois) ? \Carbon\CarbonImmutable::createFromFormat('!Y-m', $mois)->translatedFormat('F Y') : $mois;
                    $totalHt = $liste->reduce(fn ($s, $c) => $s->plus($c->prixMensuelEffectif()), \App\Support\Money::zero());
                @endphp

                <div class="rounded-xl bg-slate-50 p-4 dark:bg-white/3" wire:loading.class="opacity-60" wire:target="mois">
                    <p class="text-sm font-semibold text-ink dark:text-white">{{ trans_choice('factures.to_bill', $liste->count(), ['count' => $liste->count(), 'mois' => $moisLabel]) }}</p>
                    @if ($this->dejaFactures)
                        <p class="mt-0.5 text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('factures.already_billed', $this->dejaFactures, ['count' => $this->dejaFactures]) }}</p>
                    @endif

                    @if ($liste->isNotEmpty())
                        <ul class="mt-3 max-h-64 divide-y divide-slate-200/70 overflow-y-auto pr-1 text-sm dark:divide-white/6">
                            @foreach ($liste as $c)
                                <li wire:key="bill-{{ $c->id }}" class="flex items-center justify-between gap-3 py-2">
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium">{{ $c->client->raison_sociale }}</span>
                                        <span class="block truncate text-xs text-ink-muted dark:text-slate-400">{{ $c->formule->nom }} · {{ \App\Support\Fmt::date($c->date_debut) }} → {{ \App\Support\Fmt::date($c->date_fin) }}</span>
                                    </span>
                                    <span class="shrink-0 tabular">@money($c->prixMensuelEffectif()) <span class="text-xs text-ink-muted dark:text-slate-400">HT</span></span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 flex justify-between border-t border-slate-200 pt-2 text-sm font-semibold dark:border-white/10">
                            <span>{{ __('factures.doc.total_ht') }}</span><span class="tabular">{{ $totalHt->format() }}</span>
                        </p>
                    @endif
                </div>
            </div>

            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="document-check" wire:click="bill" loading="bill" :disabled="$liste->isEmpty()">
                    {{ trans_choice('factures.bill_n', $liste->count(), ['count' => $liste->count()]) }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    {{-- Export de l'état de facturation --}}
    @if ($canExport)
        <x-ui.modal wire:model="showExportModal" :title="__('exports.billing_title')" :description="__('exports.billing_text')" icon="table-cells">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('exports.from')" for="export-du" error="exportDu" required>
                    <x-ui.input type="date" id="export-du" wire:model="exportDu" />
                </x-ui.field>
                <x-ui.field :label="__('exports.to')" for="export-au" error="exportAu" required>
                    <x-ui.input type="date" id="export-au" wire:model="exportAu" />
                </x-ui.field>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="arrow-down-tray" wire:click="export" loading="export">{{ __('exports.download') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
