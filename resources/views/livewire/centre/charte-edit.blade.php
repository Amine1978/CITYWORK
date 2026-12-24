<div>
    <x-ui.page-header :title="__('charte.title')" :description="__('charte.description')" icon="swatch" />

    <x-parametres.onglets actif="charte" />

    <div class="grid gap-6 xl:grid-cols-[1fr_380px]">
        <div class="space-y-6">
            {{-- Logo --}}
            <x-ui.card :title="__('charte.logo')" :description="__('charte.logo_hint')">
                <div class="grid gap-5 md:grid-cols-2">
                    @foreach ([['logo', $logo, 'fichierLogo', __('charte.logo_light'), 'bg-white ring-1 ring-slate-200'], ['logo_sombre', $logoSombre, 'fichierLogoSombre', __('charte.logo_dark'), 'bg-primary-800']] as [$variante, $url, $champ, $libelle, $fond])
                        <div>
                            <p class="mb-2 text-sm font-semibold">{{ $libelle }}</p>
                            <div class="flex h-36 items-center justify-center rounded-xl p-4 {{ $fond }}">
                                @if ($url)
                                    <img src="{{ $url }}" alt="{{ __('charte.logo_alt', ['centre' => \App\Models\Centre::current()->nom]) }}" class="max-h-full max-w-full object-contain">
                                @elseif ($variante === 'logo_sombre' && $logo)
                                    <span class="rounded-xl bg-white p-2"><img src="{{ $logo }}" alt="" class="max-h-20 max-w-full object-contain"></span>
                                @else
                                    <span class="text-sm text-ink-muted dark:text-slate-400 {{ $variante === 'logo_sombre' ? 'text-primary-100' : '' }}">{{ __('charte.no_logo') }}</span>
                                @endif
                            </div>
                            @if ($variante === 'logo_sombre' && ! $logoSombre && $logo)
                                <p class="mt-1.5 text-xs text-ink-muted dark:text-slate-400">{{ __('charte.dark_fallback') }}</p>
                            @endif
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <label class="relative inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-3 py-1.5 text-sm font-semibold shadow-sm ring-1 ring-slate-200 transition hover:bg-slate-50 focus-within:outline-2 focus-within:outline-primary-600 dark:bg-white/5 dark:ring-white/10">
                                    <x-heroicon-o-arrow-up-tray class="size-4" aria-hidden="true" />
                                    {{ $url ? __('charte.replace') : __('charte.upload') }}
                                    <input type="file" wire:model="{{ $champ }}" accept=".svg,.png,.jpg,.jpeg,.webp,image/svg+xml,image/png,image/jpeg,image/webp" class="sr-only">
                                </label>
                                @if ($url)
                                    <x-ui.button variant="ghost" size="sm" icon="trash" wire:click="supprimerLogo('{{ $variante }}')" wire:confirm="{{ __('charte.remove_confirm') }}">{{ __('charte.remove') }}</x-ui.button>
                                @endif
                                <span wire:loading wire:target="{{ $champ }}" class="text-xs text-ink-muted">{{ __('charte.uploading') }}</span>
                            </div>
                            @error($champ)<p class="mt-1.5 text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                @if ($basseResolution)
                    <p class="mt-4 flex gap-2 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">
                        <x-heroicon-o-exclamation-triangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{ __('charte.low_res', ['taille' => $taille]) }}
                    </p>
                @endif
            </x-ui.card>

            {{-- Couleurs --}}
            <x-ui.card :title="__('charte.colors')" :description="__('charte.colors_hint')">
                <x-slot:actions>
                    <x-ui.button variant="soft" size="sm" icon="sparkles" wire:click="proposer" :disabled="! $logo" loading="proposer">{{ __('charte.propose') }}</x-ui.button>
                </x-slot:actions>

                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach (['primaire', 'secondaire', 'accent'] as $role)
                        <x-ui.field :label="__('charte.roles.'.$role)" :for="'c-'.$role" :hint="__('charte.uses.'.$role)" :error="$role">
                            <div class="flex items-center gap-2">
                                <input type="color" value="{{ $couleurs[$role] }}" x-on:change="$wire.set('{{ $role }}', $event.target.value.toUpperCase())" aria-label="{{ __('charte.pick', ['role' => __('charte.roles.'.$role)]) }}" class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-200 bg-white p-1 dark:border-white/10 dark:bg-white/5">
                                <x-ui.input :id="'c-'.$role" wire:model.blur="{{ $role }}" maxlength="7" class="font-mono uppercase" />
                            </div>
                        </x-ui.field>
                    @endforeach
                </div>

                @if ($couleursLogo)
                    <div class="mt-5">
                        <p class="mb-2 text-xs font-semibold tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('charte.from_logo') }}</p>
                        <ul class="flex flex-wrap gap-2">
                            @foreach ($couleursLogo as $c)
                                <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-2 py-1 text-xs dark:bg-white/5">
                                    <span class="size-4 rounded" style="background: {{ $c['hex'] }}" aria-hidden="true"></span>
                                    <span class="font-mono">{{ $c['hex'] }}</span>
                                    <span class="text-ink-muted dark:text-slate-400">{{ round($c['part'] * 100) }} %</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-6 space-y-2">
                    @foreach ($palette as $famille => $nuances)
                        <div class="flex items-center gap-3">
                            <span class="w-24 shrink-0 text-xs font-medium text-ink-muted dark:text-slate-400">{{ __('charte.families.'.$famille) }}</span>
                            <div class="grid flex-1 grid-cols-11 overflow-hidden rounded-lg ring-1 ring-black/5">
                                @foreach ($nuances as $n => $hex)
                                    <span class="h-8" style="background: {{ $hex }}" title="{{ $n }} · {{ $hex }}"></span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <x-slot:footer>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <x-ui.button variant="ghost" size="sm" icon="arrow-uturn-left" wire:click="origine">{{ __('charte.reset') }}</x-ui.button>
                        <x-ui.button icon="check" wire:click="appliquer" loading="appliquer">{{ __('charte.apply') }}</x-ui.button>
                    </div>
                </x-slot:footer>
            </x-ui.card>
        </div>

        <div class="space-y-6">
            {{-- Aperçu --}}
            <x-ui.card :title="__('charte.preview')" :description="$couleurs === $appliquee ? __('charte.preview_current') : __('charte.preview_pending')">
                <div class="overflow-hidden rounded-xl ring-1 ring-slate-200 dark:ring-white/10">
                    <div class="flex items-center gap-3 px-4 py-3" style="background: {{ $palette['primary'][800] }}">
                        @if ($logoSombre)
                            <img src="{{ $logoSombre }}" alt="" class="h-8 object-contain">
                        @elseif ($logo)
                            <span class="rounded-lg bg-white px-1.5 py-1"><img src="{{ $logo }}" alt="" class="h-7 object-contain"></span>
                        @endif
                        <span class="rounded-lg px-2.5 py-1 text-sm font-medium" style="background: #fff; color: {{ $palette['primary'][800] }}">{{ __('nav.dashboard') }}</span>
                        <span class="text-sm" style="color: {{ $palette['primary'][100] }}">{{ __('nav.clients.index') }}</span>
                    </div>
                    <div class="space-y-3 bg-white p-4 text-sm text-[#16252B]">
                        <div class="flex flex-wrap gap-2">
                            <span class="rounded-xl px-3 py-1.5 font-semibold text-white" style="background: {{ $palette['primary'][600] }}">{{ __('charte.sample.primary') }}</span>
                            <span class="rounded-xl px-3 py-1.5 font-semibold" style="background: {{ $palette['accent'][400] }}; color: #16252B">{{ __('charte.sample.accent') }}</span>
                            <span class="rounded-xl px-3 py-1.5 font-semibold" style="background: {{ $palette['primary'][50] }}; color: {{ $palette['primary'][700] }}">{{ __('charte.sample.soft') }}</span>
                        </div>
                        <p><a class="font-semibold underline" style="color: {{ $palette['primary'][700] }}">{{ __('charte.sample.link') }}</a> · <span class="rounded-full px-2 py-0.5 text-xs font-semibold" style="background: {{ $palette['night'][50] }}; color: {{ $palette['night'][700] }}">{{ __('charte.sample.badge') }}</span></p>
                        <div class="rounded-lg px-3 py-2 font-semibold text-white" style="background: {{ $palette['night'][700] }}">{{ __('charte.sample.doc') }}</div>
                    </div>
                </div>
            </x-ui.card>

            {{-- Contrastes --}}
            <x-ui.card :title="__('charte.checks')" :description="__('charte.checks_hint')">
                <ul class="space-y-2 text-sm">
                    @foreach ($controles as $c)
                        <li class="flex items-center justify-between gap-3">
                            <span class="flex items-center gap-2">
                                @if ($c['ok'])
                                    <x-heroicon-s-check-circle class="size-5 text-emerald-600" aria-hidden="true" />
                                @else
                                    <x-heroicon-s-x-circle class="size-5 text-red-600" aria-hidden="true" />
                                @endif
                                {{ __('charte.check.'.$c['cle']) }}
                            </span>
                            <span @class(['tabular font-semibold', 'text-red-700 dark:text-red-300' => ! $c['ok']])>{{ number_format($c['ratio'], 1, ',', ' ') }}:1<span class="sr-only"> — {{ $c['ok'] ? __('charte.ok') : __('charte.ko') }}</span></span>
                        </li>
                    @endforeach
                </ul>
                @if (collect($controles)->contains('ok', false))
                    <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-xs text-red-800 dark:bg-red-400/10 dark:text-red-200">{{ __('charte.checks_failed') }}</p>
                @endif
            </x-ui.card>
        </div>
    </div>
</div>
