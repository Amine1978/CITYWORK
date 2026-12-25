{{-- Champs de la fiche prospect (création et modification). --}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-ui.field :label="__('prospects.fields.nom')" for="pf-nom" error="form.nom" required>
        <x-ui.input id="pf-nom" wire:model="form.nom" maxlength="120" />
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.societe')" for="pf-societe" error="form.societe">
        <x-ui.input id="pf-societe" wire:model="form.societe" maxlength="150" />
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.email')" for="pf-email" error="form.email">
        <x-ui.input type="email" id="pf-email" wire:model="form.email" maxlength="150" />
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.telephone')" for="pf-tel" error="form.telephone">
        <x-ui.input type="tel" id="pf-tel" wire:model="form.telephone" maxlength="30" />
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.source')" for="pf-source" error="form.source" required>
        <x-ui.select id="pf-source" wire:model="form.source">
            @foreach (\App\Models\Prospect::SOURCES as $s)
                <option value="{{ $s }}">{{ __('prospects.sources.'.$s) }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.conseiller_id')" for="pf-conseiller" error="form.conseiller_id">
        <x-ui.select id="pf-conseiller" wire:model="form.conseiller_id">
            <option value="">{{ __('prospects.sans_conseiller') }}</option>
            @foreach ($this->conseillers as $u)
                <option value="{{ $u->id }}">{{ $u->name }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.formule_id')" for="pf-formule" error="form.formule_id">
        <x-ui.select id="pf-formule" wire:model="form.formule_id">
            <option value="">{{ __('prospects.formule_indefinie') }}</option>
            @foreach ($this->formules as $f)
                <option value="{{ $f->id }}">{{ $f->nom }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.postes')" for="pf-postes" error="form.postes">
        <x-ui.input type="number" min="1" max="999" id="pf-postes" wire:model="form.postes" />
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.date_souhaitee')" for="pf-date" error="form.date_souhaitee">
        <x-ui.input type="date" id="pf-date" wire:model="form.date_souhaitee" />
    </x-ui.field>
    <x-ui.field :label="__('prospects.fields.budget')" for="pf-budget" error="form.budget" :hint="__('prospects.budget_hint')">
        <x-ui.input id="pf-budget" wire:model="form.budget" inputmode="decimal" />
    </x-ui.field>
</div>
<x-ui.field :label="__('prospects.fields.besoin')" for="pf-besoin" error="form.besoin">
    <x-ui.textarea id="pf-besoin" wire:model="form.besoin" rows="3" />
</x-ui.field>
