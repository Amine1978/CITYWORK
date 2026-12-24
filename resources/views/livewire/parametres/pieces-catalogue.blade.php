<div>
    <x-ui.card :title="__('dossiers.catalogue.title')" :description="__('dossiers.catalogue.hint')" :padding="false">
        <x-slot:actions>
            <x-ui.button variant="soft" size="sm" icon="plus" wire:click="create">{{ __('dossiers.catalogue.add') }}</x-ui.button>
        </x-slot:actions>
        <ul class="divide-y divide-slate-100 dark:divide-white/6">
            @forelse ($this->types as $t)
                <li wire:key="ptc-{{ $t->id }}" @class(['flex flex-wrap items-center justify-between gap-3 px-5 py-3', 'opacity-60' => ! $t->actif])>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold">{{ $t->nom }}</p>
                        <p class="mt-0.5 flex flex-wrap gap-1.5 text-xs">
                            <x-ui.badge color="neutral">{{ __('dossiers.catalogue.pours.'.$t->pour) }}</x-ui.badge>
                            <x-ui.badge :color="$t->obligatoire ? 'primary' : 'neutral'">{{ $t->obligatoire ? __('dossiers.catalogue.obligatoire') : __('dossiers.optional') }}</x-ui.badge>
                            @if ($t->validite_mois)<x-ui.badge color="warning">{{ $t->validite_mois }} {{ __('parametres.months') }}</x-ui.badge>@endif
                            @unless ($t->actif)<x-ui.badge color="neutral">{{ __('dossiers.catalogue.inactive') }}</x-ui.badge>@endunless
                        </p>
                    </div>
                    <div class="flex gap-1">
                        <x-ui.button variant="ghost" size="sm" icon="pencil-square" wire:click="edit({{ $t->id }})" :aria-label="__('ui.edit')" />
                        @if ($t->pieces_count === 0)
                            <x-ui.button variant="ghost" size="sm" icon="trash" wire:click="delete({{ $t->id }})" wire:confirm="{{ __('ui.delete') }} « {{ $t->nom }} » ?" :aria-label="__('ui.delete')" />
                        @endif
                    </div>
                </li>
            @empty
                <li class="px-5 py-6 text-sm text-ink-muted">{{ __('dossiers.catalogue.empty') }}</li>
            @endforelse
        </ul>
    </x-ui.card>

    <x-ui.modal wire:model="showForm" :title="$editId ? __('dossiers.catalogue.edit') : __('dossiers.catalogue.add')" icon="folder-open" width="max-w-lg">
        <div class="space-y-4">
            <x-ui.field :label="__('dossiers.catalogue.nom')" for="pc-nom" error="nom" required>
                <x-ui.input id="pc-nom" wire:model="nom" maxlength="120" />
            </x-ui.field>
            <x-ui.field :label="__('dossiers.catalogue.description')" for="pc-desc" error="description">
                <x-ui.input id="pc-desc" wire:model="description" maxlength="255" />
            </x-ui.field>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('dossiers.catalogue.pour')" for="pc-pour" error="pour">
                    <x-ui.select id="pc-pour" wire:model="pour">
                        @foreach (\App\Models\PieceType::POUR as $p)
                            <option value="{{ $p }}">{{ __('dossiers.catalogue.pours.'.$p) }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('dossiers.catalogue.validite')" for="pc-val" error="validite" :hint="__('dossiers.catalogue.validite_hint')">
                    <x-ui.input id="pc-val" type="number" min="1" max="120" wire:model="validite" />
                </x-ui.field>
                <x-ui.field :label="__('dossiers.catalogue.ordre')" for="pc-ordre" error="ordre">
                    <x-ui.input id="pc-ordre" type="number" min="0" max="9999" wire:model="ordre" />
                </x-ui.field>
            </div>
            <x-ui.checkbox id="pc-obl" wire:model="obligatoire" :label="__('dossiers.catalogue.obligatoire')" />
            <x-ui.checkbox id="pc-actif" wire:model="actif" :label="__('dossiers.catalogue.actif')" />
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="check" wire:click="save" loading="save">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
