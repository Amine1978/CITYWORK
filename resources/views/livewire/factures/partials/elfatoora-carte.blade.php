{{-- Suivi El Fatoora d'une facture et de son avoir (fiche facture). --}}
@if ($electroniques->isNotEmpty())
    <x-ui.card :title="__('elfatoora.title')" :padding="false">
        <ul class="divide-y divide-slate-100 dark:divide-white/6">
            @foreach ($electroniques as $e)
                <li class="space-y-3 px-5 py-4" wire:key="ttn-{{ $e->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-ink dark:text-slate-100">{{ $e->estAvoir() ? __('factures.credit_note') : __('factures.invoice') }} {{ $e->numero }}</span>
                        <x-ui.badge :color="$e->statut->color()" dot>{{ $e->statut->label() }}</x-ui.badge>
                    </div>

                    @if ($e->reference_ttn)
                        <div class="flex items-start gap-3">
                            @if ($e->qrDataUri())
                                <img src="{{ $e->qrDataUri() }}" alt="{{ __('elfatoora.pdf.qr_alt') }}" class="size-20 shrink-0 rounded-lg bg-white p-1 ring-1 ring-slate-200">
                            @endif
                            <dl class="min-w-0 text-xs text-ink-muted dark:text-slate-400">
                                <dt>{{ __('elfatoora.pdf.reference') }}</dt>
                                <dd class="break-all font-mono text-sm text-ink dark:text-slate-100">{{ $e->reference_ttn }}</dd>
                                @if ($e->reference_date)
                                    <dd class="mt-1">{{ __('elfatoora.validated_on', ['date' => $e->reference_date->format('d/m/Y H:i')]) }}</dd>
                                @endif
                            </dl>
                        </div>
                    @elseif ($e->statut === \App\Enums\StatutElFatoora::Envoyee)
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('elfatoora.sent_on', ['date' => $e->envoyee_le?->format('d/m/Y H:i'), 'depot' => $e->id_depot]) }}</p>
                    @elseif ($e->statut === \App\Enums\StatutElFatoora::ASigner)
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('elfatoora.a_signer_hint') }}</p>
                    @endif

                    @if ($e->erreurs)
                        <ul class="space-y-1 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-400/10 dark:text-amber-100" role="status">
                            @foreach ($e->erreurs as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                        @if ($e->statut === \App\Enums\StatutElFatoora::ACompleter && ($client = $e->client()))
                            <a href="{{ route('clients.show', $client) }}" wire:navigate class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:underline dark:text-primary-300">
                                <x-heroicon-m-pencil-square class="size-4" aria-hidden="true" />{{ __('elfatoora.complete_client', ['client' => $client->raison_sociale]) }}
                            </a>
                        @endif
                    @endif

                    @if ($canTtn || $e->xml)
                        <div class="flex flex-wrap gap-2">
                            @if ($canTtn && $e->statut->envoyable())
                                <x-ui.button size="xs" icon="paper-airplane" wire:click="envoyerTtn({{ $e->id }})" loading="envoyerTtn">{{ $e->envoyee_le ? __('elfatoora.resend') : __('elfatoora.send') }}</x-ui.button>
                            @endif
                            @if ($canTtn && $e->statut === \App\Enums\StatutElFatoora::Envoyee)
                                <x-ui.button size="xs" variant="secondary" icon="arrow-path" wire:click="consulterTtn({{ $e->id }})" loading="consulterTtn">{{ __('elfatoora.check') }}</x-ui.button>
                            @endif
                            @if ($canTtn && in_array($e->statut, [\App\Enums\StatutElFatoora::ASigner, \App\Enums\StatutElFatoora::Rejetee, \App\Enums\StatutElFatoora::Erreur], true) && $e->xml)
                                <x-ui.button size="xs" variant="secondary" icon="arrow-up-tray" wire:click="ouvrirImport({{ $e->id }})">{{ __('elfatoora.import.button') }}</x-ui.button>
                            @endif
                            @if ($e->xml)
                                <x-ui.button size="xs" variant="ghost" icon="code-bracket" :href="route('elfatoora.xml', ['piece' => $e->id, 'version' => 'depose'])">{{ __('elfatoora.download_xml') }}</x-ui.button>
                            @endif
                            @if ($e->xml_ttn)
                                <x-ui.button size="xs" variant="ghost" icon="shield-check" :href="route('elfatoora.xml', ['piece' => $e->id, 'version' => 'ttn'])">{{ __('elfatoora.download_ttn') }}</x-ui.button>
                            @endif
                        </div>
                    @endif

                    @if ($e->mode === 'simulation')
                        <p class="text-[11px] text-ink-muted dark:text-slate-500">{{ __('elfatoora.pdf.simulation') }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-ui.card>
@endif
