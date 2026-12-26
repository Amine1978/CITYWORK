<div>
    <x-ui.page-header :title="__('depenses.retenues.title')" :description="__('depenses.retenues.description')" icon="receipt-percent">
        @if ($peutGerer && $etat === 'a_reverser')<x-slot:actions><x-ui.button icon="check-badge" wire:click="ouvrirReversement">{{ __('depenses.retenues.remit') }}</x-ui.button></x-slot:actions>
        @endif
    </x-ui.page-header>
    <x-depenses.nav />

    <section class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-ui.stat :label="__('depenses.retenues.to_remit')" :value="$aReverser->format()" icon="clock" :tone="$aReverser->isPositive() ? 'amber' : 'success'" />
        <x-ui.stat :label="__('depenses.retenues.previous')" :value="$moisPrecedents->format()" icon="exclamation-triangle" :tone="$moisPrecedents->isPositive() ? 'danger' : 'success'" />
        <x-ui.stat :label="__('depenses.retenues.year')" :value="$annee->format()" icon="calendar" tone="night" />
    </section>
    <p class="mb-4 flex items-start gap-2 rounded-xl bg-night-50 p-4 text-sm text-night-700 dark:bg-night-400/15 dark:text-night-200"><x-heroicon-o-information-circle class="size-5 shrink-0" aria-hidden="true" />{{ __('depenses.retenues.tej_note') }}</p>

    <x-ui.table :paginator="$retenues">
        <x-slot:toolbar>
            <div class="w-full sm:w-48"><x-ui.select wire:model.live="etat" :aria-label="__('depenses.fields.statut')">@foreach (__('depenses.retenues.states') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</x-ui.select></div>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.th><span class="sr-only">{{ __('depenses.retenues.select') }}</span></x-ui.th>
            <x-ui.th>{{ __('depenses.fields.date') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.fournisseur_id') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.retenue') }}</x-ui.th>
            <x-ui.th align="right">{{ __('depenses.fields.montant') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.statut') }}</x-ui.th><x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($retenues as $p)
            <tr wire:key="rs-{{ $p->id }}" class="hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td>@if ($peutGerer && ! $p->reverse_le)<input type="checkbox" wire:model="selection" value="{{ $p->id }}" aria-label="{{ $p->piece() }} {{ $p->depense->tiers() }}" class="size-4.5 rounded-md border-slate-300 text-primary-600 focus:ring-primary-500/30 dark:border-white/20 dark:bg-white/5">@endif</x-ui.td>
                <x-ui.td class="whitespace-nowrap tabular">@date($p->date)</x-ui.td>
                <x-ui.td><a href="{{ route('depenses.show', $p->depense_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $p->depense->tiers() }}</a><p class="text-xs text-ink-muted dark:text-slate-400">{{ $p->depense->libelle }}@if ($p->depense->numero_piece) · {{ $p->depense->numero_piece }}@endif</p></x-ui.td>
                <x-ui.td class="whitespace-nowrap">{{ $p->tauxLabel() }}</x-ui.td>
                <x-ui.td align="right" class="font-semibold whitespace-nowrap">{{ $p->montant->format() }}</x-ui.td>
                <x-ui.td>
                    <x-ui.badge :color="$p->reverse_le ? 'success' : 'warning'" dot>{{ $p->reverse_le ? __('depenses.payment.remitted', ['date' => \App\Support\Fmt::date($p->reverse_le)]) : __('depenses.payment.to_remit') }}</x-ui.badge>
                    @if ($p->certificat_tej)<p class="mt-1 font-mono text-xs text-ink-muted dark:text-slate-400">TEJ {{ $p->certificat_tej }}</p>@endif
                </x-ui.td>
                <x-ui.td align="right">
                    <x-ui.dropdown width="w-56">
                        <x-slot:trigger><x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$p->piece()" /></x-slot:trigger>
                        <x-ui.dropdown-item icon="document-text" :href="route('depenses.retenue-pdf', $p)" target="_blank">{{ __('depenses.retenues.pdf') }}</x-ui.dropdown-item>
                        @if ($peutGerer)
                            <x-ui.dropdown-item icon="hashtag" wire:click="ouvrirTej({{ $p->id }})">{{ __('depenses.retenues.tej_add') }}</x-ui.dropdown-item>
                            @if ($p->reverse_le)<x-ui.dropdown-item icon="arrow-uturn-left" wire:click="annulerReversement({{ $p->id }})" wire:confirm="{{ __('depenses.retenues.undo_confirm') }}">{{ __('depenses.retenues.undo') }}</x-ui.dropdown-item>@endif
                        @endif
                    </x-ui.dropdown>
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="7"><x-ui.empty-state :title="__('depenses.retenues.empty_title')" :description="__('depenses.retenues.empty_text')" illustration="invoice" /></td></tr>
        @endforelse
    </x-ui.table>

    @if ($peutGerer)
        <x-ui.modal wire:model="showReverser" :title="__('depenses.retenues.remit_title')" icon="check-badge">
            <x-ui.field :label="__('depenses.retenues.remitted_on')" for="reverseLe" required><x-ui.input id="reverseLe" type="date" wire:model="reverseLe" /></x-ui.field>
            <x-slot:footer><x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button><x-ui.button icon="check" wire:click="reverser" loading="reverser">{{ __('ui.confirm') }}</x-ui.button></x-slot:footer>
        </x-ui.modal>
        <x-ui.modal wire:model="showTej" :title="__('depenses.retenues.tej')" icon="hashtag">
            <x-ui.field :label="__('depenses.retenues.tej')" for="tej"><x-ui.input id="tej" wire:model="tej" maxlength="60" /></x-ui.field>
            <x-slot:footer><x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button><x-ui.button icon="check" wire:click="enregistrerTej" loading="enregistrerTej">{{ __('ui.save') }}</x-ui.button></x-slot:footer>
        </x-ui.modal>
    @endif
</div>
