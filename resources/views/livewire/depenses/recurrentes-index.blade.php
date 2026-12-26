<div>
    <x-ui.page-header :title="__('depenses.recurrentes.title')" :description="__('depenses.recurrentes.description')" icon="arrow-path">
        @if ($peutGerer)<x-slot:actions><x-ui.button icon="plus" wire:click="nouvelle">{{ __('depenses.recurrentes.new') }}</x-ui.button></x-slot:actions>
        @endif
    </x-ui.page-header>
    <x-depenses.nav />

    <x-ui.table>
        <x-slot:head>
            <x-ui.th>{{ __('depenses.fields.libelle') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.categorie_id') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.frequence') }}</x-ui.th>
            <x-ui.th>{{ __('depenses.recurrentes.next') }}</x-ui.th><x-ui.th align="right">{{ __('depenses.fields.net') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.statut') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($recurrentes as $r)
            @php $finie = $r->fin_mois !== null && $r->prochain_mois > $r->fin_mois; @endphp
            <tr wire:key="recurrente-{{ $r->id }}" @class(['hover:bg-slate-50/70 dark:hover:bg-white/2', 'opacity-60' => ! $r->actif || $finie])>
                <x-ui.td><p class="font-semibold">{{ $r->libelle }}</p><p class="text-xs text-ink-muted dark:text-slate-400">{{ $r->fournisseur?->nom ?? __('depenses.no_supplier') }}</p></x-ui.td>
                <x-ui.td class="text-ink-muted dark:text-slate-400">{{ $r->categorie->nom }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap">{{ __('depenses.recurrentes.frequences.'.$r->frequence) }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap tabular">{{ $finie || ! $r->actif ? '—' : \App\Support\Fmt::date($r->dateDuMois($r->prochain_mois)) }}</x-ui.td>
                <x-ui.td align="right" class="font-semibold whitespace-nowrap">{{ $r->net()->format() }}</x-ui.td>
                <x-ui.td><x-ui.badge :color="$r->actif && ! $finie ? 'success' : 'neutral'" dot>{{ __('depenses.recurrentes.'.($finie ? 'ended' : ($r->actif ? 'active' : 'paused'))) }}</x-ui.badge></x-ui.td>
                <x-ui.td align="right">
                    @if ($peutGerer)
                        <x-ui.dropdown width="w-48">
                            <x-slot:trigger><x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$r->libelle" /></x-slot:trigger>
                            <x-ui.dropdown-item icon="pencil-square" wire:click="modifier({{ $r->id }})">{{ __('ui.edit') }}</x-ui.dropdown-item>
                            <x-ui.dropdown-item :icon="$r->actif ? 'pause-circle' : 'play-circle'" wire:click="basculer({{ $r->id }})">{{ __('depenses.recurrentes.'.($r->actif ? 'pause' : 'resume')) }}</x-ui.dropdown-item>
                            <x-ui.dropdown-item icon="trash" tone="danger" wire:click="supprimer({{ $r->id }})" wire:confirm="{{ __('depenses.recurrentes.delete_confirm', ['libelle' => $r->libelle]) }}">{{ __('ui.delete') }}</x-ui.dropdown-item>
                        </x-ui.dropdown>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="7"><x-ui.empty-state :title="__('depenses.recurrentes.empty_title')" :description="__('depenses.recurrentes.empty_text')" illustration="invoice">
                @if ($peutGerer)<x-ui.button icon="plus" wire:click="nouvelle">{{ __('depenses.recurrentes.new') }}</x-ui.button>@endif
            </x-ui.empty-state></td></tr>
        @endforelse
    </x-ui.table>
    @if ($parMois->isPositive())<p class="mt-3 text-sm text-ink-muted dark:text-slate-400">{{ __('depenses.recurrentes.monthly', ['montant' => $parMois->format()]) }}</p>@endif

    @if ($peutGerer)
        <x-ui.drawer wire:model="ouvert" :title="$recurrenteId ? __('depenses.recurrentes.edit') : __('depenses.recurrentes.new')">
            <form id="recurrente-form" wire:submit="enregistrer" class="space-y-5">
                <x-ui.field :label="__('depenses.fields.libelle')" for="libelle" required><x-ui.input id="libelle" wire:model="libelle" maxlength="140" /></x-ui.field>
                <x-ui.field :label="__('depenses.fields.categorie_id')" for="categorie_id" required>
                    <x-ui.select id="categorie_id" wire:model.live="categorie_id"><option value="">{{ __('depenses.choose') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach</x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('depenses.fields.fournisseur_id')" for="fournisseur_id">
                    <x-ui.select id="fournisseur_id" wire:model="fournisseur_id"><option value="">{{ __('depenses.no_supplier') }}</option>@foreach ($fournisseurs as $f)<option value="{{ $f->id }}">{{ $f->nom }}</option>@endforeach</x-ui.select>
                </x-ui.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('depenses.fields.total_ht')" for="montant" required><x-ui.input id="montant" wire:model.live.debounce.400ms="montant" inputmode="decimal" suffix="TND" /></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.taux')" for="taux">
                        <x-ui.select id="taux" wire:model.live="taux"><option value="1900">19 %</option><option value="1300">13 %</option><option value="700">7 %</option><option value="0">{{ __('depenses.form.taux_zero') }}</option><option value="libre">{{ __('depenses.form.taux_libre') }}</option></x-ui.select>
                    </x-ui.field>
                    @if ($taux === 'libre')<x-ui.field :label="__('depenses.fields.tva')" for="tva" required><x-ui.input id="tva" wire:model.live.debounce.400ms="tva" inputmode="decimal" suffix="TND" /></x-ui.field>@endif
                    <x-ui.field :label="__('depenses.fields.timbre')" for="timbre"><x-ui.input id="timbre" wire:model.live.debounce.400ms="timbre" inputmode="decimal" suffix="TND" /></x-ui.field>
                </div>
                @if ($m)<p class="text-sm text-ink-muted dark:text-slate-400" aria-live="polite">{{ __('depenses.fields.net') }} : <strong class="tabular text-ink dark:text-white">{{ $m->net()->format() }}</strong></p>@endif
                @if ($taux !== '0')<x-ui.checkbox id="tva_deductible" wire:model="tva_deductible" :label="__('depenses.fields.tva_deductible')" :description="__('depenses.form.tva_deductible_hint')" />@endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('depenses.fields.frequence')" for="frequence" required><x-ui.select id="frequence" wire:model="frequence">@foreach (__('depenses.recurrentes.frequences') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</x-ui.select></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.jour')" for="jour" required><x-ui.input id="jour" type="number" min="1" max="31" wire:model="jour" /></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.prochain_mois')" for="prochain_mois" required><x-ui.input id="prochain_mois" type="month" wire:model="prochain_mois" /></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.fin_mois')" for="fin_mois" :hint="__('depenses.recurrentes.fin_hint')"><x-ui.input id="fin_mois" type="month" wire:model="fin_mois" /></x-ui.field>
                    <x-ui.field :label="__('depenses.fields.echeance_jours')" for="echeance_jours" required><x-ui.input id="echeance_jours" type="number" min="0" max="120" wire:model="echeance_jours" /></x-ui.field>
                </div>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="recurrente-form" icon="check" loading="enregistrer">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif
</div>
