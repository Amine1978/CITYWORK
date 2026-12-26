<div>
    <x-ui.page-header :title="__('depenses.title')" :description="__('depenses.description')" icon="shopping-cart">
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="arrow-down-tray" wire:click="export" loading="export">{{ __('depenses.export') }}</x-ui.button>
            @if ($peutGerer)<x-ui.button icon="plus" wire:click="$dispatch('depense-nouvelle')">{{ __('depenses.new') }}</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>
    <x-depenses.nav />

    <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="{{ __('depenses.stats.label') }}">
        <x-ui.stat :label="__('depenses.stats.month')" :value="$stats['mois']->format()" icon="shopping-cart" tone="night" :hint="__('depenses.stats.month_hint')" />
        <x-ui.stat :label="__('depenses.stats.due')" :value="$stats['a_payer']->format()" icon="clock" tone="amber" :hint="trans_choice('depenses.stats.due_hint', $stats['nombre'], ['count' => $stats['nombre']])" />
        <x-ui.stat :label="__('depenses.stats.late')" :value="$stats['retard']->format()" icon="exclamation-triangle" :tone="$stats['nombre_retard'] > 0 ? 'danger' : 'success'" :hint="trans_choice('depenses.stats.late_hint', $stats['nombre_retard'], ['count' => $stats['nombre_retard']])" />
        <x-ui.stat :label="__('depenses.stats.withheld')" :value="$stats['retenues']->format()" icon="receipt-percent" :hint="__('depenses.stats.withheld_hint')" :href="route('depenses.retenues')" />
    </section>

    @if ($brouillons->isNotEmpty())
        <x-ui.card :title="__('depenses.drafts')" :description="__('depenses.drafts_text')" class="mb-6">
            <ul class="divide-y divide-slate-100 dark:divide-white/6">
                @foreach ($brouillons as $b)
                    <li wire:key="brouillon-{{ $b->id }}" class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-48 flex-1">
                            <a href="{{ route('depenses.show', $b) }}" wire:navigate class="font-semibold text-ink hover:text-primary-700 dark:text-slate-100 dark:hover:text-primary-300">{{ $b->libelle }}</a>
                            <p class="text-xs text-ink-muted dark:text-slate-400">{{ $b->fournisseur?->nom ?? $b->categorie->nom }} · @date($b->date)</p>
                        </div>
                        <span class="font-semibold tabular text-ink dark:text-white">{{ $b->net->format() }}</span>
                        @if ($peutGerer)
                            <div class="flex gap-1.5">
                                <x-ui.button size="sm" icon="check" wire:click="confirmer({{ $b->id }})">{{ __('depenses.confirm') }}</x-ui.button>
                                <x-ui.button size="sm" variant="secondary" icon="pencil-square" wire:click="$dispatch('depense-modifier', { id: {{ $b->id }} })">{{ __('depenses.correct') }}</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" icon="x-mark" wire:click="supprimer({{ $b->id }})" wire:confirm="{{ __('depenses.discard_confirm', ['libelle' => $b->libelle]) }}" :title="__('depenses.discard')"><span class="sr-only">{{ __('depenses.discard') }}</span></x-ui.button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($peutGerer && $brouillons->count() > 1)
                <x-ui.button variant="ghost" size="sm" icon="check-circle" class="mt-2" wire:click="confirmerTout" wire:confirm="{{ __('depenses.confirm_all_confirm') }}">{{ __('depenses.confirm_all') }}</x-ui.button>
            @endif
        </x-ui.card>
    @endif

    <x-ui.table :paginator="$depenses">
        <x-slot:toolbar>
            <div class="w-full sm:w-60"><x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('depenses.search')" :aria-label="__('ui.search')" /></div>
            <div class="w-full sm:w-36"><x-ui.select wire:model.live="etat" :aria-label="__('depenses.fields.statut')">
                <option value="">{{ __('depenses.all_states') }}</option>@foreach (__('depenses.states') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
            </x-ui.select></div>
            <div class="w-full sm:w-48"><x-ui.select wire:model.live="categorie" :aria-label="__('depenses.fields.categorie_id')">
                <option value="">{{ __('depenses.all_categories') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach
            </x-ui.select></div>
            <div class="w-full sm:w-48"><x-ui.select wire:model.live="fournisseur" :aria-label="__('depenses.fields.fournisseur_id')">
                <option value="">{{ __('depenses.all_suppliers') }}</option>@foreach ($fournisseurs as $f)<option value="{{ $f->id }}">{{ $f->nom }}</option>@endforeach
            </x-ui.select></div>
            <div class="w-full sm:w-40"><x-ui.input type="month" wire:model.live="mois" :aria-label="__('depenses.filter_month')" /></div>
            <p class="text-sm text-ink-muted tabular sm:ml-auto dark:text-slate-400">{{ __('depenses.filtered_total', ['montant' => $totalFiltre->format()]) }}</p>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.th>{{ __('depenses.fields.date') }}</x-ui.th>
            <x-ui.th>{{ __('depenses.fields.libelle') }}</x-ui.th>
            <x-ui.th class="hidden xl:table-cell">{{ __('depenses.fields.categorie_id') }}</x-ui.th>
            <x-ui.th class="hidden lg:table-cell">{{ __('depenses.fields.echeance') }}</x-ui.th>
            <x-ui.th align="right">{{ __('depenses.fields.net') }}</x-ui.th>
            <x-ui.th>{{ __('depenses.fields.statut') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($depenses as $d)
            <tr wire:key="depense-{{ $d->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="whitespace-nowrap tabular">@date($d->date)</x-ui.td>
                <x-ui.td class="min-w-56">
                    <a href="{{ route('depenses.show', $d) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $d->libelle }}</a>
                    <p class="flex flex-wrap items-center gap-x-2 text-xs text-ink-muted dark:text-slate-400">
                        {{ $d->fournisseur?->nom ?? __('depenses.no_supplier') }}@if ($d->numero_piece) · {{ $d->numero_piece }}@endif
                        @if ($d->fichiers_count > 0)<span class="inline-flex items-center gap-0.5" title="{{ trans_choice('depenses.files_count', $d->fichiers_count, ['count' => $d->fichiers_count]) }}"><x-heroicon-m-paper-clip class="size-3.5" aria-hidden="true" />{{ $d->fichiers_count }}</span>@endif
                    </p>
                </x-ui.td>
                <x-ui.td class="hidden text-ink-muted xl:table-cell dark:text-slate-400">{{ $d->categorie->nom }}</x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular lg:table-cell">@date($d->echeance)</x-ui.td>
                <x-ui.td align="right" class="font-semibold whitespace-nowrap">{{ $d->net->format() }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap"><x-depenses.statut :d="$d" /></x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @if ($peutGerer)
                        <div class="inline-flex items-center gap-1">
                            @if ($d->estOuverte())<x-ui.button size="sm" variant="secondary" icon="banknotes" wire:click="$dispatch('depense-payer', { id: {{ $d->id }} })">{{ __('depenses.payment.button') }}</x-ui.button>@endif
                            <x-ui.dropdown width="w-44">
                                <x-slot:trigger><x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$d->libelle" /></x-slot:trigger>
                                <x-ui.dropdown-item icon="pencil-square" wire:click="$dispatch('depense-modifier', { id: {{ $d->id }} })">{{ __('ui.edit') }}</x-ui.dropdown-item>
                                @if ($d->montant_regle->isZero())<x-ui.dropdown-item icon="trash" tone="danger" wire:click="supprimer({{ $d->id }})" wire:confirm="{{ __('depenses.delete_confirm', ['libelle' => $d->libelle]) }}">{{ __('ui.delete') }}</x-ui.dropdown-item>@endif
                            </x-ui.dropdown>
                        </div>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="7"><x-ui.empty-state :title="__('depenses.empty_title')" :description="__('depenses.empty_text')" :illustration="$search !== '' ? 'search' : 'invoice'">
                @if ($peutGerer && $search === '')<x-ui.button icon="plus" wire:click="$dispatch('depense-nouvelle')">{{ __('depenses.new') }}</x-ui.button>@endif
            </x-ui.empty-state></td></tr>
        @endforelse
    </x-ui.table>

    @if ($peutGerer)
        <livewire:depenses.formulaire-depense />
        <livewire:depenses.formulaire-paiement />
    @endif
</div>
