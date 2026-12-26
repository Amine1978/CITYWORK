<div>
    <x-ui.page-header :title="__('direction.title')" :description="__('direction.description')" icon="chart-bar-square">
        <x-slot:actions>
            @can(\App\Enums\Permission::ObjectifsGerer->value)
                <x-ui.button variant="secondary" icon="flag" wire:click="ouvrirObjectifs" loading="ouvrirObjectifs">{{ __('direction.objectifs.button') }}</x-ui.button>
            @endcan
            <x-ui.dropdown width="w-64">
                <x-slot:trigger><x-ui.button icon="arrow-down-tray" icon-right="chevron-down">{{ __('direction.rapport.button') }}</x-ui.button></x-slot:trigger>
                <x-ui.dropdown-item :href="route('direction.pdf', ['mois' => $p->cle(), 'vue' => $p->vue])" target="_blank" icon="document-text">{{ __('direction.rapport.pdf') }}</x-ui.dropdown-item>
                <x-ui.dropdown-item :href="route('direction.excel', ['mois' => $p->cle(), 'vue' => $p->vue])" icon="table-cells">{{ __('direction.rapport.excel') }}</x-ui.dropdown-item>
                <x-ui.dropdown-item icon="paper-airplane" wire:click="envoyer" wire:confirm="{{ $destinataires > 0 ? trans_choice('direction.envoi.confirm', $destinataires, ['count' => $destinataires, 'mois' => mb_strtolower($p->moisLabel())]) : __('direction.envoi.no_recipient_text') }}">{{ __('direction.envoi.button') }}</x-ui.dropdown-item>
            </x-ui.dropdown>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Période --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="flex items-center gap-1">
            <x-ui.button variant="ghost" size="icon" icon="chevron-left" wire:click="decaler(-1)" :aria-label="__('direction.previous')" />
            <div class="w-44"><x-ui.input type="month" wire:model.live="mois" :max="$moisMax" :aria-label="__('direction.month')" /></div>
            <x-ui.button variant="ghost" size="icon" icon="chevron-right" wire:click="decaler(1)" :disabled="$p->enCours()" :aria-label="__('direction.next')" />
        </div>
        @if (in_array($onglet, ['resultat', 'revenus', 'activite'], true))
            <div class="w-52">
                <x-ui.select wire:model.live="vue" :aria-label="__('direction.scope')">
                    @foreach (\App\Services\Direction\PeriodeDirection::VUES as $v)<option value="{{ $v }}">{{ __('direction.vues.'.$v) }}</option>@endforeach
                </x-ui.select>
            </div>
        @endif
        @if ($p->enCours())
            <span class="text-sm text-ink-muted dark:text-slate-400">{{ __('direction.partial', ['date' => $p->au->format('d/m/Y')]) }}</span>
        @endif
        <span wire:loading.delay class="text-sm text-ink-muted dark:text-slate-400" role="status">{{ __('direction.loading') }}</span>
    </div>

    <nav aria-label="{{ __('direction.title') }}" class="-mx-1 mb-6 overflow-x-auto pb-1">
        <ul class="flex min-w-max gap-1 rounded-2xl bg-white p-1 shadow-sm ring-1 ring-slate-200/70 dark:bg-white/4 dark:ring-white/10">
            @foreach (\App\Livewire\Direction\DirectionIndex::ONGLETS as $cle => $icone)
                <li><button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif @class([
                    'inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-medium transition duration-150',
                    'bg-primary-600 text-white shadow-sm' => $onglet === $cle,
                    'text-ink-muted hover:bg-slate-100 hover:text-ink dark:text-slate-300 dark:hover:bg-white/8 dark:hover:text-white' => $onglet !== $cle,
                ])><x-dynamic-component :component="'heroicon-o-'.$icone" class="size-4.5" aria-hidden="true" />{{ __('direction.onglets.'.$cle) }}</button></li>
            @endforeach
        </ul>
    </nav>

    {{-- La clé change avec la période : les graphiques sont redessinés. --}}
    <div wire:key="dir-{{ $onglet }}-{{ $p->cle() }}-{{ $p->vue }}-{{ md5(serialize($d['suivi'] ?? [])) }}" class="space-y-6">
        @include('livewire.direction.partials.'.$onglet)
    </div>

    @can(\App\Enums\Permission::ObjectifsGerer->value)
        <x-ui.drawer wire:model="showObjectifs" :title="__('direction.objectifs.title')" :description="__('direction.objectifs.description')" width="max-w-2xl">
            <form wire:submit="enregistrerObjectifs" id="form-objectifs">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-1">
                        <x-ui.button variant="ghost" size="icon" icon="chevron-left" wire:click="changerAnnee(-1)" :aria-label="__('direction.objectifs.year_before')" />
                        <span class="font-display text-lg font-bold text-ink tabular dark:text-white">{{ $annee }}</span>
                        <x-ui.button variant="ghost" size="icon" icon="chevron-right" wire:click="changerAnnee(1)" :aria-label="__('direction.objectifs.year_after')" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button variant="soft" size="sm" wire:click="recopierJanvier">{{ __('direction.objectifs.copy_january') }}</x-ui.button>
                        <x-ui.button variant="soft" size="sm" wire:click="reprendreAnneePrecedente">{{ __('direction.objectifs.copy_year', ['annee' => $annee - 1]) }}</x-ui.button>
                    </div>
                </div>
                <div class="grid grid-cols-[5.5rem_1fr_6.5rem_6.5rem] items-center gap-x-3 gap-y-2 text-sm">
                    <span></span>
                    <span class="text-xs font-semibold text-ink-muted dark:text-slate-400">{{ __('direction.objectifs.ca') }}</span>
                    <span class="text-xs font-semibold text-ink-muted dark:text-slate-400">{{ __('direction.objectifs.occupation') }}</span>
                    <span class="text-xs font-semibold text-ink-muted dark:text-slate-400">{{ __('direction.objectifs.nouveaux') }}</span>
                    @foreach ($saisie as $cle => $ligne)
                        @php $nom = ucfirst(\Carbon\CarbonImmutable::create(2024, (int) substr($cle, 1), 1)->translatedFormat('F')); @endphp
                        <span class="font-medium text-ink dark:text-slate-200">{{ $nom }}</span>
                        <x-ui.input wire:model="saisie.{{ $cle }}.ca_ht" inputmode="decimal" :aria-label="$nom.' : '.__('direction.objectifs.ca')" />
                        <x-ui.input wire:model="saisie.{{ $cle }}.occupation" inputmode="numeric" :aria-label="$nom.' : '.__('direction.objectifs.occupation')" />
                        <x-ui.input wire:model="saisie.{{ $cle }}.nouveaux_clients" inputmode="numeric" :aria-label="$nom.' : '.__('direction.objectifs.nouveaux')" />
                        @foreach (['ca_ht', 'occupation', 'nouveaux_clients'] as $champ)
                            @error('saisie.'.$cle.'.'.$champ)<p class="col-span-4 text-sm text-red-700 dark:text-red-300" role="alert">{{ $nom }} : {{ $message }}</p>@enderror
                        @endforeach
                    @endforeach
                </div>
            </form>
            <x-slot:footer>
                <x-ui.button variant="ghost" wire:click="$set('showObjectifs', false)">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="form-objectifs" icon="check" loading="enregistrerObjectifs">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endcan
</div>
