<div>
    <x-ui.page-header :title="__('devis.title')" :description="__('devis.description')" icon="clipboard-document-list">
        @if ($canCreate)
            <x-slot:actions>
                <x-ui.button icon="plus" wire:click="create">{{ __('devis.new') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <x-ui.table :paginator="$this->devis">
        <x-slot:toolbar>
            <div class="w-full sm:w-72">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('devis.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-48">
                <x-ui.select wire:model.live="etat" :aria-label="__('devis.columns.status')">
                    <option value="">{{ __('devis.all_etats') }}</option>
                    @foreach (\App\Enums\EtatDevis::cases() as $e)
                        <option value="{{ $e->value }}">{{ $e->label() }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div wire:loading.delay class="ml-auto text-xs text-ink-muted dark:text-slate-400">{{ __('ui.loading') }}</div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th sort="numero" :field="$sortField" :direction="$sortDirection">{{ __('devis.columns.numero') }}</x-ui.th>
            <x-ui.th sort="date" :field="$sortField" :direction="$sortDirection">{{ __('devis.columns.date') }}</x-ui.th>
            <x-ui.th>{{ __('devis.columns.client') }}</x-ui.th>
            <x-ui.th class="hidden xl:table-cell">{{ __('devis.columns.object') }}</x-ui.th>
            <x-ui.th sort="net" :field="$sortField" :direction="$sortDirection" align="right">{{ __('devis.columns.net') }}</x-ui.th>
            <x-ui.th sort="valable_jusqu_au" :field="$sortField" :direction="$sortDirection">{{ __('devis.columns.status') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->devis as $d)
            @php $etatDevis = $d->etat(); @endphp
            <tr wire:key="devis-{{ $d->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="whitespace-nowrap">
                    <a href="{{ route('devis.show', $d) }}" wire:navigate class="font-mono text-sm font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ $d->numero }}</a>
                </x-ui.td>
                <x-ui.td class="whitespace-nowrap tabular">@date($d->date)</x-ui.td>
                <x-ui.td class="min-w-44">
                    @if ($d->client)
                        <a href="{{ route('clients.show', $d->client_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $d->client->raison_sociale }}</a>
                        <p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ $d->client->compte_comptable }}</p>
                    @elseif ($d->prospect)
                        <a href="{{ route('prospects.show', $d->prospect_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $d->prospect->libelle() }}</a>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('devis.prospect.badge') }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td class="hidden max-w-72 xl:table-cell"><p class="truncate text-sm" title="{{ $d->lignes->first()?->designation }}">{{ $d->lignes->first()?->designation }}</p></x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">@money($d->net)</x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <x-ui.badge :color="$etatDevis->color()" dot>{{ $etatDevis->label() }}</x-ui.badge>
                    <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">
                        @if ($d->facture)
                            <a href="{{ route('factures.show', $d->facture->id) }}" wire:navigate class="hover:underline">{{ __('devis.converted_to', ['numero' => $d->facture->numero]) }}</a>
                        @else
                            {{ __('devis.valid_until', ['date' => \App\Support\Fmt::date($d->valable_jusqu_au)]) }}
                        @endif
                    </p>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    <x-ui.button variant="ghost" size="sm" icon="eye" :href="route('devis.show', $d)" wire:navigate>{{ __('ui.view') }}</x-ui.button>
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    @if ($search !== '' || $etat !== '')
                        <x-ui.empty-state :title="__('devis.empty_title')" :description="__('devis.empty_filtered')" illustration="search" />
                    @else
                        <x-ui.empty-state :title="__('devis.empty_title')" :description="__('devis.empty_text')" illustration="invoice">
                            @if ($canCreate)<x-ui.button icon="plus" wire:click="create">{{ __('devis.new') }}</x-ui.button>@endif
                        </x-ui.empty-state>
                    @endif
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    @if ($canCreate)
        <x-ui.drawer wire:model="showCreateDrawer" :title="__('devis.new')" :description="__('devis.new_hint')">
            <form wire:submit="save" id="devis-form" class="space-y-5">
                @if ($this->prospectForm())
                    <div class="rounded-xl bg-primary-50 px-4 py-3 text-sm dark:bg-primary-400/10">
                        <p class="text-ink-muted dark:text-slate-400">{{ __('devis.prospect.label') }}</p>
                        <p class="font-semibold text-ink dark:text-white">{{ $this->prospectForm()->libelle() }}</p>
                        <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ __('devis.prospect.hint') }}</p>
                    </div>
                @else
                    <x-ui.field :label="__('devis.labels.client_id')" for="devis-client" error="form.client_id" required>
                        <x-ui.select id="devis-client" wire:model.live="form.client_id">
                            <option value="">{{ __('devis.choose_client') }}</option>
                            @foreach ($this->clients as $c)
                                <option value="{{ $c->id }}">{{ $c->raison_sociale }} ({{ $c->compte_comptable }})</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                @endif
                <x-ui.field :label="__('devis.labels.formule_id')" for="devis-formule" error="form.formule_id" required>
                    <x-ui.select id="devis-formule" wire:model.live="form.formule_id">
                        <option value="">{{ __('devis.choose_formule') }}</option>
                        @foreach ($this->formules as $f)
                            <option value="{{ $f->id }}">{{ $f->nom }} — {{ $f->prix->format() }} / {{ $f->periode->label() }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('devis.labels.periode_du')" for="devis-du" error="form.periode_du" required>
                        <x-ui.input type="date" id="devis-du" wire:model.live.blur="form.periode_du" />
                    </x-ui.field>
                    <x-ui.field :label="__('devis.labels.periode_au')" for="devis-au" error="form.periode_au" required>
                        <x-ui.input type="date" id="devis-au" wire:model.live.blur="form.periode_au" />
                    </x-ui.field>
                    <x-ui.field :label="__('devis.labels.quantite')" for="devis-qte" error="form.quantite" required>
                        <x-ui.input id="devis-qte" wire:model.live.debounce.400ms="form.quantite" inputmode="numeric" :suffix="__('devis.units.'.$form->unite)" class="tabular" />
                    </x-ui.field>
                    <x-ui.field :label="__('devis.labels.prix_unitaire')" for="devis-pu" error="form.prix_unitaire" required>
                        <x-ui.input id="devis-pu" wire:model.live.debounce.400ms="form.prix_unitaire" inputmode="decimal" suffix="TND" class="tabular" />
                    </x-ui.field>
                </div>

                <div class="rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/3" aria-live="polite">
                    <p class="mb-2 text-xs font-semibold tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('devis.preview') }}</p>
                    @if ($totaux)
                        <dl class="space-y-1 tabular">
                            <div class="flex justify-between"><dt>{{ __('factures.doc.total_ht') }}</dt><dd>{{ $totaux->ht->format() }}</dd></div>
                            <div class="flex justify-between"><dt>{{ __('factures.doc.tva', ['taux' => \App\Support\Percent::format($totaux->tauxTva)]) }}</dt><dd>{{ $totaux->tva->format() }}</dd></div>
                            <div class="flex justify-between"><dt>{{ __('factures.doc.total_ttc') }}</dt><dd>{{ $totaux->ttc()->format() }}</dd></div>
                            <div class="flex justify-between"><dt>{{ __('factures.doc.timbre') }}</dt><dd>{{ $totaux->timbre->format() }}</dd></div>
                            <div class="flex justify-between border-t border-slate-200 pt-1.5 font-semibold dark:border-white/10"><dt>{{ __('factures.doc.net') }}</dt><dd>{{ $totaux->net()->format() }}</dd></div>
                        </dl>
                    @else
                        <p class="text-ink-muted dark:text-slate-400">—</p>
                    @endif
                </div>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="devis-form" icon="check" loading="save">{{ __('devis.create') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif
</div>
