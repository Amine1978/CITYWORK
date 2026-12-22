{{-- Champs d'un contrat (préfixe « contrat. »). Variables : $formules, $bureauxLibres, $contrat (ContratForm). --}}
@php
    $formuleChoisie = $formules->firstWhere('id', (int) $contrat->formule_id);
    $reserve = $formuleChoisie?->reserve_bureau;
@endphp
<div class="space-y-5">
    <x-ui.field :label="__('contrats.fields.formule_id')" for="contrat.formule_id" required>
        <x-ui.select id="contrat.formule_id" wire:model.live="contrat.formule_id">
            <option value="">{{ __('contrats.choose_formule') }}</option>
            @foreach ($formules as $f)
                <option value="{{ $f->id }}">{{ $f->nom }} — {{ \App\Support\Fmt::money($f->equivalentMensuel()) }} {{ __('formules.par.mois') }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.field>

    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.field :label="__('contrats.fields.date_debut')" for="contrat.date_debut" required>
            <x-ui.input id="contrat.date_debut" type="date" wire:model.live="contrat.date_debut" />
        </x-ui.field>
        <x-ui.field :label="__('contrats.fields.date_fin')" for="contrat.date_fin" required :hint="__('contrats.fin_hint')">
            <x-ui.input id="contrat.date_fin" type="date" wire:model.live="contrat.date_fin" />
        </x-ui.field>
    </div>

    <x-ui.field :label="__('contrats.fields.prix_mensuel')" for="contrat.prix_mensuel"
        :hint="$formuleChoisie ? __('contrats.prix_hint', ['prix' => \App\Support\Fmt::money($formuleChoisie->equivalentMensuel())]) : __('contrats.prix_hint_empty')">
        <x-ui.input id="contrat.prix_mensuel" wire:model="contrat.prix_mensuel" inputmode="decimal" suffix="TND" :placeholder="$formuleChoisie?->equivalentMensuel()->toInput()" />
    </x-ui.field>

    <x-ui.field :label="__('contrats.fields.bureau_id')" for="contrat.bureau_id" :required="$reserve && $bureauxLibres->isNotEmpty()">
        <x-ui.select id="contrat.bureau_id" wire:model="contrat.bureau_id" wire:loading.attr="disabled" wire:target="contrat.date_debut,contrat.date_fin">
            <option value="">{{ __('contrats.no_bureau') }}</option>
            @foreach ($bureauxLibres as $b)
                <option value="{{ $b->id }}">{{ $b->intitule }}</option>
            @endforeach
        </x-ui.select>
        <p class="mt-1.5 text-xs text-ink-muted dark:text-slate-400">
            @if (! $contrat->periodeValide())
                {{ __('contrats.bureaux_periode') }}
            @elseif ($bureauxLibres->isEmpty())
                <span class="font-medium text-amber-700 dark:text-amber-300">{{ __('contrats.bureaux_none') }}</span>
            @else
                {{ trans_choice('contrats.bureaux_free', $bureauxLibres->count(), ['count' => $bureauxLibres->count()]) }}
                @if ($reserve) {{ __('contrats.bureau_required_hint') }} @endif
            @endif
        </p>
    </x-ui.field>
</div>
