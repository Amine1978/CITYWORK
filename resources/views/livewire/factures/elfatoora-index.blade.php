@php use App\Enums\StatutElFatoora; @endphp
<div>
    <x-ui.page-header :title="__('elfatoora.title')" :description="__('elfatoora.subtitle')" icon="shield-check">
        @if ($canTtn && $config['actif'])
            <x-slot:actions>
                <x-ui.button icon="paper-airplane" wire:click="traiter" loading="traiter">{{ __('elfatoora.process') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    {{-- Configuration --}}
    <section class="mb-6 grid gap-4 md:grid-cols-3" aria-label="{{ __('elfatoora.config.title') }}">
        <div class="rounded-2xl bg-white p-4 shadow-xs ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted dark:text-slate-400">{{ __('elfatoora.config.mode') }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                @if (! $config['actif'])
                    <x-ui.badge color="neutral" dot>{{ __('elfatoora.config.inactive') }}</x-ui.badge>
                @else
                    <x-ui.badge :color="$config['mode'] === 'production' ? 'success' : ($config['mode'] === 'test' ? 'info' : 'warning')" dot>{{ __('elfatoora.modes.'.$config['mode']) }}</x-ui.badge>
                @endif
            </div>
            <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('elfatoora.config.mode_'.($config['actif'] ? $config['mode'] : 'inactive')) }}</p>
            @if ($config['mode'] !== 'simulation' && ! $config['soap'])
                <p class="mt-2 text-xs font-medium text-red-700 dark:text-red-300">{{ __('elfatoora.problemes.soap') }}</p>
            @endif
        </div>

        <div class="rounded-2xl bg-white p-4 shadow-xs ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted dark:text-slate-400">{{ __('elfatoora.config.mf') }}</p>
            <p class="mt-2 flex items-center gap-2 font-mono text-sm text-ink dark:text-slate-100">
                {{ $config['mf'] ?: '—' }}
                <x-ui.badge :color="$config['mfValide'] ? 'success' : 'danger'">{{ $config['mfValide'] ? __('elfatoora.config.valid') : __('elfatoora.config.invalid') }}</x-ui.badge>
            </p>
            @unless ($config['mfValide'])
                <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('elfatoora.config.mf_hint') }}
                    @can(\App\Enums\Permission::ParametresGerer->value)
                        <a href="{{ route('centre.edit') }}" wire:navigate class="font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ __('elfatoora.config.mf_fix') }}</a>
                    @endcan
                </p>
            @endunless
        </div>

        <div class="rounded-2xl bg-white p-4 shadow-xs ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted dark:text-slate-400">{{ __('elfatoora.config.certificate') }}</p>
            @if ($config['certificatErreur'])
                <p class="mt-2 text-sm font-medium text-red-700 dark:text-red-300">{{ $config['certificatErreur'] }}</p>
            @elseif ($config['certificat'])
                <p class="mt-2 text-sm font-medium text-ink dark:text-slate-100">{{ $config['certificat']['sujet'] }}</p>
                <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('elfatoora.config.cert_issuer', ['emetteur' => $config['certificat']['emetteur'], 'fin' => $config['certificat']['fin']->format('d/m/Y')]) }}</p>
                @if ($config['certificat']['simulation'])
                    <p class="mt-1 text-xs text-amber-700 dark:text-amber-300">{{ __('elfatoora.config.cert_simulation') }}</p>
                @endif
            @else
                <p class="mt-2 text-sm font-medium text-ink dark:text-slate-100">{{ __('elfatoora.config.cert_none') }}</p>
                <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('elfatoora.config.cert_none_hint') }}</p>
            @endif
        </div>
    </section>

    {{-- Filtres par statut --}}
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('elfatoora.filter') }}">
        <button type="button" wire:click="$set('statut', '')" @class(['rounded-full px-3 py-1 text-sm font-medium ring-1 ring-inset transition duration-150', 'bg-primary-600 text-white ring-primary-600 dark:bg-primary-500 dark:text-primary-950' => $statut === '', 'bg-white text-ink ring-slate-200 hover:bg-slate-50 dark:bg-white/5 dark:text-slate-200 dark:ring-white/10' => $statut !== '']) aria-pressed="{{ $statut === '' ? 'true' : 'false' }}">
            {{ __('elfatoora.all') }} <span class="tabular opacity-75">{{ array_sum($compteurs) }}</span>
        </button>
        @foreach (StatutElFatoora::cases() as $s)
            @if (($compteurs[$s->value] ?? 0) > 0 || $statut === $s->value)
                <button type="button" wire:click="$set('statut', '{{ $s->value }}')" @class(['rounded-full px-3 py-1 text-sm font-medium ring-1 ring-inset transition duration-150', 'bg-primary-600 text-white ring-primary-600 dark:bg-primary-500 dark:text-primary-950' => $statut === $s->value, 'bg-white text-ink ring-slate-200 hover:bg-slate-50 dark:bg-white/5 dark:text-slate-200 dark:ring-white/10' => $statut !== $s->value]) aria-pressed="{{ $statut === $s->value ? 'true' : 'false' }}">
                    {{ $s->label() }} <span class="tabular opacity-75">{{ $compteurs[$s->value] ?? 0 }}</span>
                </button>
            @endif
        @endforeach
    </nav>

    <x-ui.table :paginator="$this->pieces">
        <x-slot:toolbar>
            <div class="w-full sm:w-80">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('elfatoora.search')" :aria-label="__('ui.search')" />
            </div>
            <div wire:loading.delay class="ml-auto text-xs text-ink-muted dark:text-slate-400">{{ __('ui.loading') }}</div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th>{{ __('elfatoora.columns.piece') }}</x-ui.th>
            <x-ui.th>{{ __('elfatoora.columns.client') }}</x-ui.th>
            <x-ui.th align="right">{{ __('elfatoora.columns.net') }}</x-ui.th>
            <x-ui.th>{{ __('elfatoora.columns.status') }}</x-ui.th>
            <x-ui.th class="hidden lg:table-cell">{{ __('elfatoora.columns.reference') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->pieces as $e)
            @php
                $source = $e->estAvoir() ? $e->avoir : $e->facture;
                $factureId = $e->estAvoir() ? $e->avoir?->facture_id : $e->facture_id;
                $client = $e->client();
            @endphp
            <tr wire:key="piece-{{ $e->id }}" class="align-top transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="whitespace-nowrap">
                    <a href="{{ route('factures.show', ['facture' => $factureId] + ($e->estAvoir() ? ['piece' => 'avoir'] : [])) }}" wire:navigate class="font-mono text-sm font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ $e->numero }}</a>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ $e->estAvoir() ? __('factures.credit_note') : __('factures.invoice') }} · @date($source?->date)</p>
                </x-ui.td>
                <x-ui.td class="min-w-44">
                    @if ($client)
                        <a href="{{ route('clients.show', $client) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $client->raison_sociale }}</a>
                        <p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ $client->compte_comptable }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">@if ($source) @money($source->net) @endif</x-ui.td>
                <x-ui.td class="max-w-80">
                    <x-ui.badge :color="$e->statut->color()" dot>{{ $e->statut->label() }}</x-ui.badge>
                    @if ($e->erreurs)
                        <p class="mt-1 text-xs text-amber-800 dark:text-amber-200">{{ $e->erreurs[0] }}@if (count($e->erreurs) > 1) {{ __('elfatoora.more_errors', ['count' => count($e->erreurs) - 1]) }}@endif</p>
                    @endif
                    @if ($e->statut === StatutElFatoora::ACompleter && $client)
                        <a href="{{ route('clients.show', $client) }}" wire:navigate class="mt-1 inline-block text-xs font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ __('elfatoora.complete_client', ['client' => $client->raison_sociale]) }}</a>
                    @endif
                </x-ui.td>
                <x-ui.td class="hidden lg:table-cell">
                    @if ($e->reference_ttn)
                        <p class="break-all font-mono text-xs text-ink dark:text-slate-100">{{ $e->reference_ttn }}</p>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ $e->reference_date?->format('d/m/Y H:i') }} · {{ __('elfatoora.modes.'.$e->mode) }}</p>
                    @else
                        <span class="text-xs text-ink-muted dark:text-slate-500">—</span>
                    @endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    <div class="flex justify-end gap-1">
                        @if ($canTtn && $e->statut->envoyable())
                            <x-ui.button size="sm" variant="soft" icon="paper-airplane" wire:click="envoyerTtn({{ $e->id }})" loading="envoyerTtn({{ $e->id }})">{{ $e->envoyee_le ? __('elfatoora.resend') : __('elfatoora.send') }}</x-ui.button>
                        @endif
                        @if ($canTtn && $e->statut === StatutElFatoora::Envoyee)
                            <x-ui.button size="sm" variant="soft" icon="arrow-path" wire:click="consulterTtn({{ $e->id }})">{{ __('elfatoora.check') }}</x-ui.button>
                        @endif
                        @if ($canTtn && $e->statut === StatutElFatoora::ASigner)
                            <x-ui.button size="sm" variant="ghost" icon="arrow-up-tray" wire:click="ouvrirImport({{ $e->id }})" :aria-label="__('elfatoora.import.button')" />
                        @endif
                        @if ($e->xml_ttn || $e->xml)
                            <x-ui.button size="sm" variant="ghost" icon="code-bracket" :href="route('elfatoora.xml', ['piece' => $e->id, 'version' => $e->xml_ttn ? 'ttn' : 'depose'])" :aria-label="__('elfatoora.download_xml').' '.$e->numero" />
                        @endif
                    </div>
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    <x-ui.empty-state :title="__('elfatoora.empty_title')" :description="$search !== '' || $statut !== '' ? __('elfatoora.empty_filtered') : __('elfatoora.empty_text')" :illustration="$search !== '' || $statut !== '' ? 'search' : 'invoice'" />
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    @if ($canTtn)
        @include('livewire.factures.partials.elfatoora-import')
    @endif
</div>
