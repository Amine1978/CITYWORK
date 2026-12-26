<div>
    @if ($signature->estSignee())
        <div class="card mx-auto max-w-xl p-8 text-center">
            <span class="mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-400/10 dark:text-emerald-300"><x-heroicon-o-check-badge class="size-8" aria-hidden="true" /></span>
            <h1 class="font-display text-2xl font-bold">{{ __('signatures.page.done_title') }}</h1>
            <p class="mt-2 text-ink-muted dark:text-slate-300">{{ __('signatures.page.already_signed', ['date' => $signature->signee_le?->setTimezone(config('app.timezone'))->format('d/m/Y à H:i')]) }}</p>
            <p class="mt-1 text-sm text-ink-muted dark:text-slate-400">{{ __('signatures.page.done_text', ['nom' => $signature->signataire_nom, 'email' => $emailMasque]) }}</p>
            @if ($lienPdf)
                <x-ui.button class="mt-6" icon="arrow-down-tray" :href="$lienPdf" target="_blank">{{ __('signatures.page.download') }}</x-ui.button>
            @endif
        </div>
    @elseif (! $signature->estOuverte())
        <div class="card mx-auto max-w-xl p-8 text-center">
            <span class="mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-amber-50 text-amber-600 dark:bg-amber-400/10 dark:text-amber-300"><x-heroicon-o-clock class="size-8" aria-hidden="true" /></span>
            <h1 class="font-display text-2xl font-bold">{{ __('signatures.page.expired_title') }}</h1>
            <p class="mt-2 text-ink-muted dark:text-slate-300">{{ __('signatures.page.expired_text', ['centre' => $centre->nom]) }}</p>
        </div>
    @else
        <x-ui.page-header :title="$signature->acte['title']" :description="__('signatures.page.intro', ['centre' => $centre->nom])" icon="pencil-square" />

        <section class="card mb-6 overflow-hidden" aria-labelledby="sig-lire">
            <h2 id="sig-lire" class="border-b border-slate-100 px-5 py-3 text-sm font-semibold dark:border-white/6">{{ __('signatures.page.read') }}</h2>
            <div class="max-h-[60vh] acte-lecture overflow-y-auto bg-white px-5 py-6 text-ink sm:px-8" tabindex="0" aria-label="{{ $signature->acte['title'] }}">
                {!! $signature->document_html !!}
            </div>
            <p class="border-t border-slate-100 px-5 py-2 text-xs text-ink-muted dark:border-white/6 dark:text-slate-400">
                {{ __('signatures.page.fingerprint') }} : <span class="font-mono break-all">{{ $signature->document_hash }}</span>
            </p>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- 1. Identité et consentement --}}
            <section class="card space-y-4 p-5" aria-labelledby="sig-1">
                <h2 id="sig-1" class="font-semibold">{{ __('signatures.page.step1') }}</h2>
                <x-ui.field :label="__('signatures.page.nom')" for="sig-nom" error="nom" required>
                    <x-ui.input id="sig-nom" wire:model.blur="nom" autocomplete="name" maxlength="120" />
                </x-ui.field>
                <x-ui.field :label="__('signatures.page.qualite')" for="sig-qualite" error="qualite">
                    <x-ui.input id="sig-qualite" wire:model="qualite" autocomplete="organization-title" maxlength="120" />
                </x-ui.field>
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model="consentement" class="mt-0.5 size-4.5 shrink-0 rounded border-slate-300 text-primary-600 focus:ring-primary-500" aria-describedby="sig-consent-err">
                    <span>{{ __('signatures.page.consent') }}</span>
                </label>
                @error('consentement')<p id="sig-consent-err" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror

                <div class="border-t border-slate-100 pt-4 dark:border-white/6">
                    <h3 class="mb-2 text-sm font-semibold">{{ __('signatures.page.step2') }}</h3>
                    @if ($codeEnvoye)
                        <p class="mb-3 text-sm text-emerald-700 dark:text-emerald-300" role="status">{{ __('signatures.page.code_sent', ['email' => $emailMasque, 'minutes' => config('citywork.signature.code_minutes')]) }}</p>
                        <x-ui.field :label="__('signatures.page.code')" for="sig-code" :error="false" required>{{-- erreur affichée sous le bouton Signer --}}
                            <x-ui.input id="sig-code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="font-mono text-lg tracking-[0.4em]" />
                        </x-ui.field>
                        <x-ui.button variant="ghost" size="sm" class="mt-2" wire:click="envoyerCode" loading="envoyerCode">{{ __('signatures.page.resend_code') }}</x-ui.button>
                    @else
                        <x-ui.button variant="secondary" icon="envelope" wire:click="envoyerCode" loading="envoyerCode">{{ __('signatures.page.send_code') }}</x-ui.button>
                        @error('code')<p class="mt-2 text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                    @endif
                </div>
            </section>

            {{-- 3. Signature --}}
            <section class="card space-y-4 p-5" aria-labelledby="sig-3"
                x-data="signaturePad({ nom: @entangle('nom'), mode: @entangle('mode') })">
                <h2 id="sig-3" class="font-semibold">{{ __('signatures.page.step3') }}</h2>
                <div class="inline-flex rounded-lg bg-slate-100 p-1 text-sm dark:bg-white/6" role="radiogroup" aria-label="{{ __('signatures.page.step3') }}">
                    <button type="button" role="radio" x-on:click="mode = 'trace'" :aria-checked="mode === 'trace'" :class="mode === 'trace' && 'bg-white shadow-sm dark:bg-white/10'" class="rounded-md px-3 py-1.5 font-medium">{{ __('signatures.page.draw') }}</button>
                    <button type="button" role="radio" x-on:click="mode = 'saisie'" :aria-checked="mode === 'saisie'" :class="mode === 'saisie' && 'bg-white shadow-sm dark:bg-white/10'" class="rounded-md px-3 py-1.5 font-medium">{{ __('signatures.page.type') }}</button>
                </div>
                <p class="text-xs text-ink-muted dark:text-slate-400" x-text="mode === 'trace' ? @js(__('signatures.page.draw_hint')) : @js(__('signatures.page.type_hint'))"></p>
                <div class="relative rounded-xl border-2 border-dashed border-slate-300 bg-white dark:border-white/15" wire:ignore>
                    <canvas x-ref="canvas" class="block h-44 w-full touch-none rounded-xl" x-show="mode === 'trace'" aria-label="{{ __('signatures.page.draw') }}" role="img"></canvas>
                    <div x-show="mode === 'saisie'" x-cloak class="flex h-44 items-center justify-center px-4">
                        <span class="truncate font-serif text-4xl text-[#1b2a4a] italic" x-text="nom || '—'"></span>
                    </div>
                    <button type="button" x-show="mode === 'trace'" x-on:click="effacer()" class="absolute top-2 right-2 rounded-md bg-white/90 px-2 py-1 text-xs font-medium text-ink-muted shadow-sm hover:text-ink">{{ __('signatures.page.clear') }}</button>
                </div>
                @error('image')<p class="text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                @if ($codeEnvoye)
                    @error('code')<p class="text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                @endif
                <x-ui.button icon="pencil-square" class="w-full" x-on:click="await exporter(); $wire.signer()" loading="signer" :disabled="! $codeEnvoye">{{ __('signatures.page.sign') }}</x-ui.button>
            </section>
        </div>
    @endif
</div>
