<div>
    <x-ui.drawer wire:model="ouvert" :title="$brouillon ? __('depenses.confirm_title') : ($depenseId ? __('depenses.edit') : __('depenses.new'))" :description="$depenseId ? null : __('depenses.form_hint')">
        <form id="depense-form" wire:submit="enregistrer" class="space-y-5">
            <x-ui.field :label="__('depenses.fields.fournisseur_id')" for="fournisseur_id">
                <x-ui.select id="fournisseur_id" wire:model.live="fournisseur_id">
                    <option value="">{{ __('depenses.no_supplier') }}</option>
                    @foreach ($fournisseurs as $f)<option value="{{ $f->id }}">{{ $f->nom }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
            <x-ui.field :label="__('depenses.fields.categorie_id')" for="categorie_id" required>
                <x-ui.select id="categorie_id" wire:model.live="categorie_id">
                    <option value="">{{ __('depenses.choose') }}</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
            <x-ui.field :label="__('depenses.fields.libelle')" for="libelle" required>
                <x-ui.input id="libelle" wire:model="libelle" maxlength="160" />
            </x-ui.field>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('depenses.fields.date')" for="date" required><x-ui.input id="date" type="date" wire:model="date" /></x-ui.field>
                <x-ui.field :label="__('depenses.fields.numero_piece')" for="numero_piece"><x-ui.input id="numero_piece" wire:model="numero_piece" maxlength="60" /></x-ui.field>
            </div>

            <fieldset class="space-y-4 rounded-xl bg-slate-50 p-4 dark:bg-white/4">
                <legend class="sr-only">{{ __('depenses.fields.montant') }}</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('depenses.fields.taux')" for="taux">
                        <x-ui.select id="taux" wire:model.live="taux">
                            <option value="1900">19 %</option><option value="1300">13 %</option><option value="700">7 %</option>
                            <option value="0">{{ __('depenses.form.taux_zero') }}</option><option value="libre">{{ __('depenses.form.taux_libre') }}</option>
                        </x-ui.select>
                    </x-ui.field>
                    <x-ui.field :label="__('depenses.fields.montant')" for="base">
                        <x-ui.select id="base" wire:model.live="base" :disabled="$taux === 'libre'">
                            <option value="ttc">{{ __('depenses.form.base_ttc') }}</option><option value="ht">{{ __('depenses.form.base_ht') }}</option>
                        </x-ui.select>
                    </x-ui.field>
                    <x-ui.field :label="$base === 'ht' ? __('depenses.form.base_ht') : __('depenses.form.base_ttc')" for="montant" required>
                        <x-ui.input id="montant" wire:model.live.debounce.400ms="montant" inputmode="decimal" suffix="TND" />
                    </x-ui.field>
                    @if ($taux === 'libre')
                        <x-ui.field :label="__('depenses.fields.tva')" for="tva" required><x-ui.input id="tva" wire:model.live.debounce.400ms="tva" inputmode="decimal" suffix="TND" /></x-ui.field>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.checkbox id="avecTimbre" wire:model.live="avecTimbre" :label="__('depenses.form.timbre')" />
                    @if ($avecTimbre)<div class="w-36"><x-ui.input id="timbre" wire:model.live.debounce.400ms="timbre" inputmode="decimal" suffix="TND" :aria-label="__('depenses.fields.timbre')" /></div>@endif
                    @error('timbre')<p class="text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                </div>
                @if ($taux !== '0')<x-ui.checkbox id="tva_deductible" wire:model="tva_deductible" :label="__('depenses.fields.tva_deductible')" :description="__('depenses.form.tva_deductible_hint')" />@endif
                @if ($m)
                    <div class="flex flex-wrap items-baseline justify-between gap-2 border-t border-slate-200 pt-3 dark:border-white/10" aria-live="polite">
                        <span class="text-xs text-ink-muted tabular dark:text-slate-400">{{ __('depenses.form.preview', ['ht' => $m->ht->format(false), 'tva' => $m->tva->format(false), 'timbre' => $m->timbre->format(false)]) }}</span>
                        <strong class="tabular text-ink dark:text-white">{{ $m->net()->format() }}</strong>
                    </div>
                @endif
            </fieldset>

            @unless ($depenseId)
                <x-ui.checkbox id="payee" wire:model.live="payee" :label="__('depenses.form.payee')" :description="__('depenses.form.payee_hint')" />
            @endunless
            @if ($payee && ! $depenseId)
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('depenses.fields.mode')" for="mode">
                        <x-ui.select id="mode" wire:model.live="mode">@foreach ($modes as $x)<option value="{{ $x->value }}">{{ $x->label() }}</option>@endforeach</x-ui.select>
                    </x-ui.field>
                    @if ($mode === 'cheque')<x-ui.field :label="__('depenses.fields.numero')" for="numero" required><x-ui.input id="numero" wire:model="numero" maxlength="30" /></x-ui.field>@endif
                </div>
            @else
                <x-ui.field :label="__('depenses.fields.echeance')" for="echeance" :hint="__('depenses.form.echeance_hint')"><x-ui.input id="echeance" type="date" wire:model="echeance" /></x-ui.field>
            @endif

            <x-ui.field :label="__('depenses.fields.fichiers')" for="depense-fichiers" error="fichiers" :hint="__('depenses.form.fichiers_hint')"><x-depenses.fichiers id="depense-fichiers" /></x-ui.field>
            <x-ui.field :label="__('depenses.fields.note')" for="note"><x-ui.textarea id="note" wire:model="note" rows="2" maxlength="500" /></x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="depense-form" icon="check" loading="enregistrer">{{ $brouillon ? __('depenses.confirm') : __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
