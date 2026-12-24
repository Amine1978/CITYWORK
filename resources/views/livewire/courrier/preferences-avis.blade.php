<x-ui.card :title="$portail ? __('courrier.portal.prefs') : __('courrier.avis.title')" :description="$portail ? __('courrier.portal.prefs_hint') : null">
    @if (! $editing)
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-3">
                <dt class="text-ink-muted dark:text-slate-400">{{ __('courrier.avis.canaux') }}</dt>
                <dd class="flex flex-wrap justify-end gap-1">
                    @forelse ($actifs as $c)
                        <x-ui.badge color="primary" :icon="['email' => 'envelope', 'sms' => 'device-phone-mobile', 'whatsapp' => 'chat-bubble-left-ellipsis'][$c]">{{ __('courrier.avis.canal.'.$c) }}</x-ui.badge>
                    @empty
                        <span class="font-medium">{{ __('courrier.avis.none') }}</span>
                    @endforelse
                </dd>
            </div>
            @if ($client->mobile)
                <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('courrier.avis.mobile') }}</dt><dd class="font-medium tabular">{{ $client->mobile }}</dd></div>
            @endif
            @if ($client->notif_consentement_le)
                <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('courrier.avis.consent_on', ['date' => \App\Support\Fmt::date($client->notif_consentement_le)]) }}</p>
            @endif
            <div class="flex justify-between gap-3">
                <dt class="text-ink-muted dark:text-slate-400">{{ __('courrier.scan.title') }}</dt>
                <dd class="text-right font-medium">{{ $client->numerisation_auto ? __('courrier.scan.auto_badge') : __('courrier.scan.on_request') }}</dd>
            </div>
            <p class="text-xs text-ink-muted dark:text-slate-400">{{ $incluse ? __('courrier.scan.included') : __('courrier.scan.price', ['montant' => $prix->format()]) }}</p>
        </dl>
        @if ($peutModifier)
            <x-ui.button variant="ghost" size="sm" icon="pencil-square" class="mt-3" wire:click="edit">{{ __('ui.edit') }}</x-ui.button>
        @endif
    @else
        <form wire:submit="save" class="space-y-4">
            <fieldset>
                <legend class="mb-1.5 text-sm font-medium">{{ __('courrier.avis.canaux') }}</legend>
                <div class="flex flex-wrap gap-4 text-sm">
                    @foreach (['email', 'sms', 'whatsapp'] as $c)
                        <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="canaux" value="{{ $c }}" class="rounded text-primary-600"> {{ __('courrier.avis.canal.'.$c) }}</label>
                    @endforeach
                </div>
                @error('canaux')<p class="mt-1 text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
            </fieldset>
            <x-ui.field :label="__('courrier.avis.mobile')" for="pa-mobile-{{ $client->id }}" error="mobile" :hint="__('courrier.avis.mobile_hint')">
                <x-ui.input id="pa-mobile-{{ $client->id }}" type="tel" wire:model="mobile" maxlength="20" placeholder="98 123 456" />
            </x-ui.field>
            <div>
                <x-ui.checkbox id="pa-consent-{{ $client->id }}" wire:model="consentement"
                    :label="$portail ? __('courrier.avis.consent_portal', ['centre' => $centre]) : __('courrier.avis.consent')" />
                @error('consentement')<p class="mt-1 text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
            </div>
            <x-ui.checkbox id="pa-auto-{{ $client->id }}" wire:model="numerisationAuto" :label="__('courrier.scan.auto')"
                :description="$incluse ? __('courrier.scan.included') : __('courrier.scan.price', ['montant' => $prix->format()])" />
            <div class="flex justify-end gap-2">
                <x-ui.button variant="secondary" size="sm" wire:click="cancel">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" size="sm" icon="check" loading="save">{{ $portail ? __('courrier.portal.save') : __('ui.save') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-ui.card>
