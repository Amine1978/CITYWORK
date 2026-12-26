{{-- Caisse (espèces) : mouvements de la période et solde après chacun. --}}
<section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-ui.stat :label="__('depenses.caisse.start')" :value="$caisse['debut']->format()" icon="calendar" tone="night" />
    <x-ui.stat :label="__('depenses.caisse.in')" :value="$caisse['entrees']->format()" icon="arrow-down-left" tone="success" />
    <x-ui.stat :label="__('depenses.caisse.out')" :value="$caisse['sorties']->format()" icon="arrow-up-right" tone="amber" />
    <x-ui.stat :label="__('depenses.caisse.end')" :value="$caisse['fin']->format()" icon="banknotes" :tone="$caisse['fin']->isNegative() ? 'danger' : 'primary'" />
</section>
@if ($caisse['fin']->isNegative())
    <p class="mb-4 flex items-start gap-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-800 dark:bg-amber-400/10 dark:text-amber-200"><x-heroicon-o-exclamation-triangle class="size-5 shrink-0" aria-hidden="true" />{{ __('depenses.caisse.negative') }}</p>
@endif
<x-ui.table>
    @if ($peutGererCaisse)
        <x-slot:toolbar><x-ui.button size="sm" icon="plus" class="ml-auto" wire:click="nouveauMouvement">{{ __('depenses.caisse.new') }}</x-ui.button></x-slot:toolbar>
    @endif
    <x-slot:head>
        <x-ui.th>{{ __('tresorerie.columns.date') }}</x-ui.th><x-ui.th>{{ __('depenses.caisse.label') }}</x-ui.th>
        <x-ui.th align="right">{{ __('depenses.caisse.in') }}</x-ui.th><x-ui.th align="right">{{ __('depenses.caisse.out') }}</x-ui.th><x-ui.th align="right">{{ __('depenses.caisse.balance') }}</x-ui.th>
        <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
    </x-slot:head>
    @forelse ($caisse['mouvements'] as $i => $m)
        <tr wire:key="caisse-{{ $i }}-{{ $m['type'] }}-{{ $m['id'] }}" @class(['bg-night-50/60 dark:bg-night-400/10' => $m['type'] === 'comptage'])>
            <x-ui.td class="whitespace-nowrap tabular">@date($m['date'])</x-ui.td>
            <x-ui.td>
                @if ($m['lien'])<a href="{{ $m['lien'] }}" wire:navigate class="font-medium hover:text-primary-700 dark:hover:text-primary-300">{{ $m['libelle'] }}</a>@else<span class="font-medium">{{ $m['libelle'] }}</span>@endif
                <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('depenses.caisse.types.'.$m['type']) }}@if ($m['ecart'] !== null) · {{ __('depenses.caisse.gap', ['montant' => \App\Support\Money::ofMillimes($m['ecart'])->format()]) }}@endif</p>
            </x-ui.td>
            <x-ui.td align="right" class="whitespace-nowrap">{{ $m['entree'] ? \App\Support\Money::ofMillimes($m['entree'])->format(false) : '' }}</x-ui.td>
            <x-ui.td align="right" class="whitespace-nowrap">{{ $m['sortie'] ? \App\Support\Money::ofMillimes($m['sortie'])->format(false) : '' }}</x-ui.td>
            <x-ui.td align="right" class="font-semibold whitespace-nowrap {{ $m['solde'] < 0 ? 'text-red-700 dark:text-red-300' : '' }}">{{ \App\Support\Money::ofMillimes($m['solde'])->format(false) }}</x-ui.td>
            <x-ui.td align="right">@if ($peutGererCaisse && $m['id'])<x-ui.button size="sm" variant="ghost" icon="trash" wire:click="supprimerMouvement({{ $m['id'] }})" wire:confirm="{{ __('depenses.caisse.delete_confirm') }}"><span class="sr-only">{{ __('ui.delete') }}</span></x-ui.button>@endif</x-ui.td>
        </tr>
    @empty
        <tr><td colspan="6"><x-ui.empty-state :title="__('depenses.caisse.empty_title')" :description="__('depenses.caisse.empty_text')" illustration="invoice" /></td></tr>
    @endforelse
</x-ui.table>

@if ($peutGererCaisse)
    <x-ui.drawer wire:model="showMouvement" :title="__('depenses.caisse.new')">
        <form id="caisse-form" wire:submit="enregistrerMouvement" class="space-y-5">
            <x-ui.field :label="__('depenses.caisse.type')" for="mvtType" :hint="$mvtType === 'comptage' ? __('depenses.caisse.count_hint') : null" required>
                <x-ui.select id="mvtType" wire:model.live="mvtType">@foreach (\App\Models\CaisseMouvement::TYPES as $t)<option value="{{ $t }}">{{ __('depenses.caisse.types.'.$t) }}</option>@endforeach</x-ui.select>
            </x-ui.field>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('tresorerie.columns.date')" for="mvtDate" required><x-ui.input id="mvtDate" type="date" wire:model="mvtDate" /></x-ui.field>
                <x-ui.field :label="__('tresorerie.columns.montant')" for="mvtMontant" required><x-ui.input id="mvtMontant" wire:model="mvtMontant" inputmode="decimal" suffix="TND" /></x-ui.field>
            </div>
            <x-ui.field :label="__('depenses.fields.note')" for="mvtNote"><x-ui.input id="mvtNote" wire:model="mvtNote" maxlength="160" /></x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="caisse-form" icon="check" loading="enregistrerMouvement">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
@endif
