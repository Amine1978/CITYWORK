@php $n = $this->compteurs; @endphp
<div>
    <x-ui.page-header :title="__('courrier.envois.title')" :description="__('courrier.envois.description')" icon="chat-bubble-left-right">
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="arrow-left" :href="route('courrier.index')" wire:navigate>{{ __('courrier.title') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-ui.stat :label="__('courrier.envois.statuts.envoye')" :value="$n['envoye'] ?? 0" icon="paper-airplane" tone="success" :hint="__('courrier.envois.month')" />
        <x-ui.stat :label="__('courrier.envois.statuts.simule')" :value="$n['simule'] ?? 0" icon="beaker" tone="primary" :hint="__('courrier.envois.month')" />
        <x-ui.stat :label="__('courrier.envois.statuts.echec')" :value="$n['echec'] ?? 0" icon="exclamation-triangle" :tone="($n['echec'] ?? 0) > 0 ? 'danger' : 'primary'" :hint="__('courrier.envois.month')" />
        <x-ui.card>
            <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('courrier.envois.providers') }}</p>
            @foreach ($fournisseurs as $canal => [$f, $pret])
                <p class="mt-1 flex items-center justify-between gap-2 text-sm">
                    <span class="font-medium">{{ __('courrier.avis.canal.'.$canal) }}</span>
                    <x-ui.badge :color="$f === 'simulation' ? 'warning' : ($pret ? 'success' : 'danger')">{{ __('courrier.envois.fournisseurs.'.$f) }}{{ $f !== 'simulation' && ! $pret ? ' · '.__('courrier.envois.not_configured') : '' }}</x-ui.badge>
                </p>
            @endforeach
        </x-ui.card>
    </div>

    <x-ui.table :paginator="$this->envois">
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('courrier.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="canal" :aria-label="__('courrier.envois.columns.canal')">
                    <option value="">{{ __('courrier.envois.all_channels') }}</option>
                    @foreach (['email', 'sms', 'whatsapp'] as $c)<option value="{{ $c }}">{{ __('courrier.avis.canal.'.$c) }}</option>@endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="statut" :aria-label="__('courrier.envois.columns.statut')">
                    <option value="">{{ __('courrier.envois.all_states') }}</option>
                    @foreach (['envoye', 'simule', 'echec'] as $s)<option value="{{ $s }}">{{ __('courrier.envois.statuts.'.$s) }}</option>@endforeach
                </x-ui.select>
            </div>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.th>{{ __('courrier.envois.columns.date') }}</x-ui.th>
            <x-ui.th>{{ __('courrier.envois.columns.client') }}</x-ui.th>
            <x-ui.th>{{ __('courrier.envois.columns.canal') }}</x-ui.th>
            <x-ui.th>{{ __('courrier.envois.columns.message') }}</x-ui.th>
            <x-ui.th>{{ __('courrier.envois.columns.statut') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($this->envois as $e)
            <tr wire:key="envoi-{{ $e->id }}" class="align-top">
                <x-ui.td class="whitespace-nowrap tabular">{{ \App\Support\Fmt::dateTime($e->created_at) }}</x-ui.td>
                <x-ui.td class="min-w-44">
                    @if ($e->client)<a href="{{ route('clients.show', $e->client_id) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $e->client->raison_sociale }}</a>@endif
                    <p class="text-xs text-ink-muted tabular dark:text-slate-400">{{ $e->destinataire }}</p>
                </x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <span class="inline-flex items-center gap-1.5"><x-dynamic-component :component="'heroicon-o-'.['email' => 'envelope', 'sms' => 'device-phone-mobile', 'whatsapp' => 'chat-bubble-left-ellipsis'][$e->canal]" class="size-4.5 text-slate-400" aria-hidden="true" />{{ __('courrier.avis.canal.'.$e->canal) }}</span>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ $e->fournisseur }}</p>
                </x-ui.td>
                <x-ui.td class="min-w-72 max-w-md text-xs text-ink-muted dark:text-slate-300">{{ $e->message }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <x-ui.badge :color="['envoye' => 'success', 'simule' => 'primary', 'echec' => 'danger'][$e->statut] ?? 'neutral'" dot>{{ __('courrier.envois.statuts.'.$e->statut) }}</x-ui.badge>
                    @if ($e->erreur)<p class="mt-1 max-w-56 truncate text-xs text-red-700 dark:text-red-300" title="{{ $e->erreur }}">{{ $e->erreur }}</p>@endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @if ($canManage && $e->statut === 'echec')
                        <x-ui.button variant="ghost" size="sm" icon="arrow-path" wire:click="renvoyer({{ $e->id }})" loading="renvoyer">{{ __('courrier.envois.resend') }}</x-ui.button>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="6"><x-ui.empty-state :title="__('courrier.envois.empty')" illustration="mail" /></td></tr>
        @endforelse
    </x-ui.table>
</div>
