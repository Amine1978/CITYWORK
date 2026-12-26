<div>
    <x-ui.page-header :title="__('depenses.budgets.title')" :description="__('depenses.budgets.description')" icon="chart-pie">
        @if ($peutGerer)<x-slot:actions><x-ui.button icon="plus" wire:click="nouvelle">{{ __('depenses.budgets.new') }}</x-ui.button></x-slot:actions>
        @endif
    </x-ui.page-header>
    <x-depenses.nav />

    <div class="mb-6 flex items-center gap-1">
        <x-ui.button variant="ghost" size="icon" icon="chevron-left" wire:click="decaler(-1)" :aria-label="__('direction.previous')" />
        <span class="min-w-40 text-center font-display text-lg font-bold text-ink dark:text-white" aria-live="polite">{{ $moisLabel }}</span>
        <x-ui.button variant="ghost" size="icon" icon="chevron-right" wire:click="decaler(1)" :aria-label="__('direction.next')" />
    </div>
    <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat :label="__('depenses.budgets.total')" :value="$totalBudget->format()" icon="flag" tone="night" />
        <x-ui.stat :label="__('depenses.budgets.tracked')" :value="$totalSuivi->format()" icon="shopping-cart" :tone="$totalSuivi->greaterThan($totalBudget) ? 'danger' : 'primary'" />
        <x-ui.stat :label="__('depenses.budgets.all')" :value="$totalDepense->format()" icon="banknotes" />
        <x-ui.stat :label="__('depenses.budgets.over')" :value="$depassements" icon="exclamation-triangle" :tone="$depassements > 0 ? 'danger' : 'success'" />
    </section>

    <x-ui.table>
        <x-slot:head>
            <x-ui.th>{{ __('depenses.budgets.name') }}</x-ui.th><x-ui.th class="w-1/4">{{ __('depenses.budgets.spent') }}</x-ui.th>
            <x-ui.th align="right">{{ __('depenses.budgets.budget') }}</x-ui.th><x-ui.th align="right">{{ __('depenses.budgets.gap') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @foreach ($lignes as $l)
            @php $c = $l['categorie']; @endphp
            <tr wire:key="budget-{{ $c->id }}" @class(['hover:bg-slate-50/70 dark:hover:bg-white/2', 'opacity-60' => ! $c->actif])>
                <x-ui.td>
                    <a href="{{ route('depenses.index', ['categorie' => $c->id, 'mois' => $cle]) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $c->nom }}</a>
                    <p class="text-xs text-ink-muted dark:text-slate-400"><span class="font-mono">{{ $c->compte }}</span>@unless ($c->charge) · {{ __('depenses.budgets.investment') }}@endunless</p>
                </x-ui.td>
                <x-ui.td>
                    <p class="font-semibold whitespace-nowrap tabular">{{ $l['depense']->format() }}</p>
                    @if ($l['taux'] !== null)
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-white/8" aria-hidden="true"><div class="h-full rounded-full {{ $l['depasse'] ? 'bg-red-500' : 'bg-primary-500' }}" style="width: {{ min(100, $l['taux']) }}%"></div></div>
                        <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ __('depenses.budgets.used_percent', ['taux' => $l['taux']]) }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">{{ $l['budget']?->format() ?? __('depenses.budgets.none') }}</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @if ($l['depasse'])<x-ui.badge color="danger" icon="exclamation-triangle">{{ __('depenses.budgets.over_badge') }}</x-ui.badge>@endif
                    @if ($l['ecart'])<span class="ml-1 font-medium {{ $l['depasse'] ? 'text-red-700 dark:text-red-300' : '' }}">{{ $l['ecart']->format() }}</span>@else — @endif
                </x-ui.td>
                <x-ui.td align="right">
                    @if ($peutGerer)
                        <x-ui.dropdown width="w-44">
                            <x-slot:trigger><x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$c->nom" /></x-slot:trigger>
                            <x-ui.dropdown-item icon="pencil-square" wire:click="modifier({{ $c->id }})">{{ __('ui.edit') }}</x-ui.dropdown-item>
                            <x-ui.dropdown-item icon="trash" tone="danger" wire:click="supprimer({{ $c->id }})" wire:confirm="{{ __('depenses.budgets.delete_confirm', ['nom' => $c->nom]) }}">{{ __('ui.delete') }}</x-ui.dropdown-item>
                        </x-ui.dropdown>
                    @endif
                </x-ui.td>
            </tr>
        @endforeach
    </x-ui.table>
    <p class="mt-3 text-xs text-ink-muted dark:text-slate-400">{{ __('depenses.budgets.accounts_note') }}</p>

    @if ($peutGerer)
        <x-ui.drawer wire:model="ouvert" :title="$categorieId ? __('depenses.budgets.edit') : __('depenses.budgets.new')">
            <form id="categorie-form" wire:submit="enregistrer" class="space-y-5">
                <x-ui.field :label="__('depenses.budgets.name')" for="nom" required><x-ui.input id="nom" wire:model="nom" maxlength="80" /></x-ui.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('depenses.budgets.budget')" for="budget" :hint="__('depenses.budgets.budget_hint')"><x-ui.input id="budget" wire:model="budget" inputmode="decimal" suffix="TND" /></x-ui.field>
                    <x-ui.field :label="__('depenses.budgets.account')" for="compte" required><x-ui.input id="compte" wire:model="compte" class="font-mono" maxlength="20" /></x-ui.field>
                </div>
                <x-ui.checkbox id="cat-tva" wire:model="tva_deductible" :label="__('depenses.fields.tva_deductible')" />
                <x-ui.checkbox id="cat-charge" wire:model="charge" :label="__('depenses.budgets.charge')" :description="__('depenses.budgets.charge_hint')" />
                <x-ui.checkbox id="cat-actif" wire:model="actif" :label="__('depenses.budgets.actif')" />
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="categorie-form" icon="check" loading="enregistrer">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif
</div>
