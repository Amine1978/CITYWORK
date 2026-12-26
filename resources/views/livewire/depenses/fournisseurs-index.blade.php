<div>
    <x-ui.page-header :title="__('depenses.fournisseurs.title')" :description="__('depenses.fournisseurs.description')" icon="building-storefront">
        @if ($peutGerer)<x-slot:actions><x-ui.button icon="plus" wire:click="nouveau">{{ __('depenses.fournisseurs.new') }}</x-ui.button></x-slot:actions>
        @endif
    </x-ui.page-header>
    <x-depenses.nav />

    <x-ui.table :paginator="$fournisseurs">
        <x-slot:toolbar><div class="w-full sm:w-72"><x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('depenses.fournisseurs.search')" :aria-label="__('ui.search')" /></div></x-slot:toolbar>
        <x-slot:head>
            <x-ui.th>{{ __('depenses.fields.nom') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.compte') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.contact') }}</x-ui.th>
            <x-ui.th align="right">{{ __('depenses.fournisseurs.year') }}</x-ui.th><x-ui.th align="right">{{ __('depenses.fournisseurs.due') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($fournisseurs as $f)
            @php $s = $soldes[$f->id] ?? null; @endphp
            <tr wire:key="fournisseur-{{ $f->id }}" @class(['hover:bg-slate-50/70 dark:hover:bg-white/2', 'opacity-60' => ! $f->actif])>
                <x-ui.td>
                    <a href="{{ route('depenses.index', ['fournisseur' => $f->id]) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $f->nom }}</a>
                    @unless ($f->actif)<x-ui.badge class="ml-1">{{ __('depenses.fournisseurs.inactive') }}</x-ui.badge>@endunless
                    @if ($f->categorie)<p class="text-xs text-ink-muted dark:text-slate-400">{{ $f->categorie->nom }}</p>@endif
                </x-ui.td>
                <x-ui.td class="font-mono text-xs">{{ $f->compte_comptable }}</x-ui.td>
                <x-ui.td class="text-ink-muted dark:text-slate-400">{{ $f->contact }}@if ($f->telephone)<p class="text-xs">{{ $f->telephone }}</p>@endif @if ($f->email)<p class="text-xs">{{ $f->email }}</p>@endif</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">{{ $s ? $s['annee']->format() : '—' }}</x-ui.td>
                <x-ui.td align="right" class="font-semibold whitespace-nowrap">{{ $s && $s['reste']->isPositive() ? $s['reste']->format() : '—' }}</x-ui.td>
                <x-ui.td align="right">
                    @if ($peutGerer)
                        <x-ui.dropdown width="w-52">
                            <x-slot:trigger><x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$f->nom" /></x-slot:trigger>
                            @if ($f->actif)<x-ui.dropdown-item icon="plus" wire:click="$dispatch('depense-nouvelle', { fournisseur: {{ $f->id }} })">{{ __('depenses.fournisseurs.expense') }}</x-ui.dropdown-item>@endif
                            <x-ui.dropdown-item icon="pencil-square" wire:click="modifier({{ $f->id }})">{{ __('ui.edit') }}</x-ui.dropdown-item>
                            <x-ui.dropdown-item :icon="$f->actif ? 'pause-circle' : 'play-circle'" wire:click="basculer({{ $f->id }})">{{ __('depenses.fournisseurs.'.($f->actif ? 'disable' : 'enable')) }}</x-ui.dropdown-item>
                            @unless ($s)<x-ui.dropdown-item icon="trash" tone="danger" wire:click="supprimer({{ $f->id }})" wire:confirm="{{ __('depenses.fournisseurs.delete_confirm', ['nom' => $f->nom]) }}">{{ __('ui.delete') }}</x-ui.dropdown-item>@endunless
                        </x-ui.dropdown>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="6"><x-ui.empty-state :title="__('depenses.fournisseurs.empty_title')" :description="__('depenses.fournisseurs.empty_text')" :illustration="$search !== '' ? 'search' : 'desk'" /></td></tr>
        @endforelse
    </x-ui.table>

    @if ($peutGerer)
        <x-ui.drawer wire:model="ouvert" :title="$fournisseurId ? __('depenses.fournisseurs.edit') : __('depenses.fournisseurs.new')">
            <form id="fournisseur-form" wire:submit="enregistrer" class="space-y-5">
                <x-ui.field :label="__('depenses.fields.nom')" for="nom" required><x-ui.input id="nom" wire:model="nom" maxlength="120" /></x-ui.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('depenses.fields.matricule_fiscal')" for="matricule_fiscal" :hint="__('depenses.fournisseurs.mf_hint')"><x-ui.input id="matricule_fiscal" wire:model.live.debounce.500ms="matricule_fiscal" maxlength="40" /></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.compte_comptable')" for="compte_comptable" required><x-ui.input id="compte_comptable" wire:model="compte_comptable" class="font-mono" maxlength="20" /></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.contact')" for="contact"><x-ui.input id="contact" wire:model="contact" /></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.telephone')" for="telephone"><x-ui.input id="telephone" type="tel" wire:model="telephone" /></x-ui.field>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('tej.personne')" for="personne" :hint="__('tej.personne_hint')">
                        <x-ui.select id="personne" wire:model="personne"><option value="">{{ __('tej.personne_auto') }}</option><option value="PM">{{ __('tej.personnes.PM') }}</option><option value="PP">{{ __('tej.personnes.PP') }}</option></x-ui.select>
                    </x-ui.field>
                    @if ($date_naissance !== '' || preg_match('/^\d{8}$/', trim($matricule_fiscal)))
                        <x-ui.field :label="__('tej.naissance')" for="date_naissance" :hint="__('tej.naissance_hint')"><x-ui.input id="date_naissance" type="date" wire:model="date_naissance" /></x-ui.field>
                    @endif
                </div>
                <x-ui.field :label="__('depenses.fields.email')" for="email"><x-ui.input id="email" type="email" wire:model="email" /></x-ui.field>
                <x-ui.field :label="__('depenses.fields.adresse')" for="adresse"><x-ui.input id="adresse" wire:model="adresse" /></x-ui.field>
                <x-ui.field :label="__('depenses.fournisseurs.usual')" for="categorie_id" :hint="__('depenses.fournisseurs.usual_hint')">
                    <x-ui.select id="categorie_id" wire:model="categorie_id"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach</x-ui.select>
                </x-ui.field>
                <x-depenses.retenue :$retenir :code="$rs_code" prefixe="fournisseur-rs" :label="__('tej.habituelle')" :description="__('tej.habituelle_hint')" />
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="fournisseur-form" icon="check" loading="enregistrer">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
        <livewire:depenses.formulaire-depense />
    @endif
</div>
