{{-- Date, mode, n° et banque d'un mouvement de dépôt de garantie. --}}
<div class="mt-3 grid gap-4 sm:grid-cols-2">
    <x-ui.field :label="__('factures.payment.date')" for="dg-date" error="date" required>
        <x-ui.input id="dg-date" type="date" wire:model="date" max="{{ now()->toDateString() }}" />
    </x-ui.field>
    <x-ui.field :label="__('factures.payment.mode')" for="dg-mode" error="mode" required>
        <x-ui.select id="dg-mode" wire:model.live="mode">
            @foreach ($this->modes() as $m)
                <option value="{{ $m->value }}">{{ $m->label() }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.field>
    @if ($avecMontant)
        <x-ui.field :label="__('factures.payment.montant')" for="dg-montant-enc" error="montant" required>
            <x-ui.input id="dg-montant-enc" wire:model="montant" inputmode="decimal" />
        </x-ui.field>
    @endif
    @if ($mode === 'cheque')
        <x-ui.field :label="__('factures.payment.numero')" for="dg-numero" error="numero" required>
            <x-ui.input id="dg-numero" wire:model="numero" maxlength="40" />
        </x-ui.field>
        <x-ui.field :label="__('factures.payment.banque')" for="dg-banque" error="banque">
            <x-ui.input id="dg-banque" wire:model="banque" maxlength="80" />
        </x-ui.field>
    @endif
    <x-ui.field :label="__('factures.payment.reference')" for="dg-ref" error="reference">
        <x-ui.input id="dg-ref" wire:model="reference" maxlength="120" />
    </x-ui.field>
</div>
