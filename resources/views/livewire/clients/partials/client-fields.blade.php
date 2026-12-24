{{-- Champs d'identité d'un client (préfixe « form. »). Variables : $creating (bool). --}}
<div class="space-y-5">
    <x-ui.field :label="__('clients.labels.raison_sociale')" for="form.raison_sociale" required>
        <x-ui.input id="form.raison_sociale" wire:model="form.raison_sociale" maxlength="160" autocomplete="off" icon="building-office" />
    </x-ui.field>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.field :label="__('clients.labels.contact')" for="form.contact">
            <x-ui.input id="form.contact" wire:model="form.contact" maxlength="120" autocomplete="off" icon="user" />
        </x-ui.field>
        <x-ui.field :label="__('clients.labels.identifiant_fiscal')" for="form.identifiant_fiscal" :hint="__('clients.identifiant_hint')">
            <x-ui.input id="form.identifiant_fiscal" wire:model="form.identifiant_fiscal" maxlength="40" autocomplete="off" icon="identification" />
        </x-ui.field>
    </div>
    <x-ui.field :label="__('clients.labels.personne')" for="form.personne">
        <x-ui.select id="form.personne" wire:model="form.personne">
            <option value="morale">{{ __('clients.personnes.morale') }}</option>
            <option value="physique">{{ __('clients.personnes.physique') }}</option>
        </x-ui.select>
    </x-ui.field>
    <x-ui.field :label="__('clients.labels.compte_comptable')" for="form.compte_comptable" :required="! $creating" :hint="$creating ? __('clients.compte_hint_create') : __('clients.compte_hint')">
        <x-ui.input id="form.compte_comptable" wire:model="form.compte_comptable" maxlength="12" inputmode="numeric" autocomplete="off" icon="hashtag" />
    </x-ui.field>
    <x-ui.field :label="__('clients.labels.adresse')" for="form.adresse">
        <x-ui.input id="form.adresse" wire:model="form.adresse" maxlength="255" icon="map-pin" />
    </x-ui.field>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.field :label="__('clients.labels.telephone')" for="form.telephone">
            <x-ui.input id="form.telephone" type="tel" wire:model="form.telephone" maxlength="40" icon="phone" placeholder="+216 …" />
        </x-ui.field>
        <x-ui.field :label="__('clients.labels.email')" for="form.email">
            <x-ui.input id="form.email" type="email" wire:model="form.email" maxlength="190" icon="envelope" />
        </x-ui.field>
    </div>
    @unless ($creating)
        <x-ui.field :label="__('clients.labels.notes')" for="form.notes">
            <x-ui.textarea id="form.notes" wire:model="form.notes" rows="3" maxlength="2000" />
        </x-ui.field>
    @endunless
</div>
