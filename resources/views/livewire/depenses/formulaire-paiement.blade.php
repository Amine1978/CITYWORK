<div>
    <x-ui.drawer wire:model="ouvert" :title="__('depenses.payment.title')">
        @if ($d)
            <div class="mb-5 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4">
                <p class="font-semibold text-ink dark:text-white">{{ $d->tiers() }}</p>
                <p class="text-ink-muted dark:text-slate-400">{{ $d->libelle }}</p>
                <p class="mt-2 flex justify-between gap-3"><span class="text-ink-muted dark:text-slate-400">{{ __('depenses.fields.reste') }}</span><strong class="tabular text-ink dark:text-white">{{ $d->reste()->format() }}</strong></p>
            </div>
            <form id="paiement-form" wire:submit="payer" class="space-y-5">
                @if ($retenues !== [])
                    <x-ui.field :label="__('depenses.fields.retenue')" for="retenue" :hint="$montantRetenue->isPositive() ? __('depenses.payment.withholding_hint', ['retenue' => $montantRetenue->format()]) : null">
                        <x-ui.select id="retenue" wire:model.live="retenue">
                            <option value="">{{ __('depenses.payment.no_withholding') }}</option>
                            @foreach ($retenues as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                        </x-ui.select>
                    </x-ui.field>
                @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('depenses.payment.amount')" for="paiement-montant" error="montant" required><x-ui.input id="paiement-montant" wire:model="montant" inputmode="decimal" suffix="TND" /></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.date')" for="paiement-date" error="date" required><x-ui.input id="paiement-date" type="date" wire:model="date" /></x-ui.field>
                </div>
                <x-ui.field :label="__('depenses.fields.mode')" for="paiement-mode" error="mode" required>
                    <x-ui.select id="paiement-mode" wire:model.live="mode">@foreach ($modes as $x)<option value="{{ $x->value }}">{{ $x->label() }}</option>@endforeach</x-ui.select>
                </x-ui.field>
                @if ($modeChoisi?->exigeNumero())
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field :label="__('depenses.fields.numero')" for="paiement-numero" error="numero" required><x-ui.input id="paiement-numero" wire:model="numero" maxlength="30" /></x-ui.field>
                        <x-ui.field :label="__('depenses.fields.banque')" for="paiement-banque" error="banque"><x-ui.input id="paiement-banque" wire:model="banque" maxlength="60" /></x-ui.field>
                    </div>
                @endif
                @if ($modeChoisi?->exigeEcheance())
                    <x-ui.field :label="__('depenses.payment.due_date')" for="paiement-echeance" error="echeance" required><x-ui.input id="paiement-echeance" type="date" wire:model="echeance" /></x-ui.field>
                @endif
                <x-ui.field :label="__('depenses.fields.reference')" for="paiement-reference" error="reference"><x-ui.input id="paiement-reference" wire:model="reference" maxlength="60" /></x-ui.field>
            </form>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="paiement-form" icon="check" loading="payer">{{ __('depenses.payment.button') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
