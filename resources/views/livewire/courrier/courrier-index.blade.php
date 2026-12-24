@php $stats = $this->stats; @endphp
<div>
    <x-ui.page-header :title="__('courrier.title')" :description="__('courrier.description')" icon="envelope" />

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Saisie rapide d'une réception --}}
        @if ($canManage)
            <div class="min-w-0 xl:col-span-1">
                <x-ui.card :title="__('courrier.register_title')" :description="__('courrier.register_hint')" class="xl:sticky xl:top-20">
                    <form wire:submit="enregistrer" class="space-y-5">
                        <x-ui.field :label="__('courrier.fields.client_id')" for="client_id" required>
                            <x-ui.select id="client_id" wire:model.live="client_id">
                                <option value="">{{ __('bureaux.choose_client') }}</option>
                                @foreach ($this->clients as $c)
                                    <option value="{{ $c->id }}">{{ $c->raison_sociale }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>

                        <fieldset>
                            <legend class="mb-1.5 text-sm font-medium text-ink dark:text-slate-200">{{ __('courrier.fields.typeRecu') }} <span class="text-red-600" aria-hidden="true">*</span></legend>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach ($types as $t)
                                    <label class="flex cursor-pointer flex-col items-center gap-1.5 rounded-xl border border-slate-200 px-2 py-3 text-sm font-medium transition duration-150 hover:border-slate-300 has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 has-[:checked]:text-primary-800 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/40 dark:border-white/10 dark:has-[:checked]:bg-primary-400/10 dark:has-[:checked]:text-primary-200">
                                        <input type="radio" wire:model="typeRecu" value="{{ $t->value }}" class="sr-only">
                                        <x-dynamic-component :component="'heroicon-o-'.$t->icon()" class="size-6" aria-hidden="true" />
                                        {{ $t->label() }}
                                    </label>
                                @endforeach
                            </div>
                            @error('typeRecu')<p class="mt-1 text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                        </fieldset>

                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2">
                            <x-ui.field :label="__('courrier.fields.recu_le')" for="recu_le" required>
                                <x-ui.input id="recu_le" type="date" wire:model="recu_le" :max="today()->toDateString()" />
                            </x-ui.field>
                            <x-ui.field :label="__('courrier.fields.expediteur')" for="expediteur">
                                <x-ui.input id="expediteur" wire:model="expediteur" maxlength="120" :placeholder="__('courrier.sender_placeholder')" />
                            </x-ui.field>
                        </div>

                        @php $choisi = $this->clientChoisi(); $canauxChoisi = $choisi?->canauxAvis() ?? []; @endphp
                        <x-ui.field :label="__('courrier.scan.files_at_reception')" for="scans" error="scans"
                            :hint="$choisi?->numerisation_auto ? __('courrier.portal.auto_hint') : __('courrier.scan.files')">
                            <input id="scans" type="file" multiple wire:model="scans" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                                class="block w-full text-sm text-ink-muted file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-700 hover:file:bg-primary-100 dark:text-slate-300 dark:file:bg-primary-400/10 dark:file:text-primary-200" />
                            <div wire:loading wire:target="scans" class="mt-1 text-xs text-ink-muted">…</div>
                            @error('scans.*')<p class="mt-1 text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                        </x-ui.field>
                        @if ($choisi?->numerisation_auto)
                            <x-ui.badge color="primary" dot>{{ __('courrier.scan.auto_badge') }}</x-ui.badge>
                        @endif

                        <x-ui.checkbox id="notifier" wire:model="notifier" :disabled="$choisi && $canauxChoisi === []"
                            :label="__('courrier.notify')"
                            :description="$choisi ? ($canauxChoisi !== [] ? __('courrier.avis.will_notify', ['canaux' => collect($canauxChoisi)->map(fn ($c) => __('courrier.avis.canal.'.$c))->join(', ', ' et ')]) : __('courrier.avis.no_channel')) : __('courrier.notify_hint')" />

                        <x-ui.button type="submit" icon="inbox-arrow-down" class="w-full" loading="enregistrer">{{ __('courrier.register') }}</x-ui.button>
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div @class(['min-w-0 space-y-5', 'xl:col-span-2' => $canManage, 'xl:col-span-3' => ! $canManage])>
            <div class="flex justify-end">
                <x-ui.button variant="ghost" size="sm" icon="chat-bubble-left-right" :href="route('courrier.envois')" wire:navigate>{{ __('courrier.envois.link') }}</x-ui.button>
            </div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-ui.stat :label="__('courrier.stats.to_hand_over')" :value="$stats['a_remettre']" icon="inbox-stack" tone="amber" />
                <x-ui.stat :label="__('courrier.scan.kpi')" :value="$stats['a_numeriser']" icon="document-magnifying-glass" :tone="$stats['a_numeriser'] > 0 ? 'amber' : 'primary'" />
                <x-ui.stat :label="__('courrier.stats.today')" :value="$stats['aujourdhui']" icon="inbox-arrow-down" tone="primary" />
                <x-ui.stat :label="__('courrier.stats.handed_month')" :value="$stats['remis_mois']" icon="check-circle" tone="success" />
            </div>

            <x-ui.table :paginator="$this->courriers">
                <x-slot:toolbar>
                    <div class="w-full sm:w-64">
                        <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('courrier.search')" :aria-label="__('ui.search')" />
                    </div>
                    <div class="w-full sm:w-40">
                        <x-ui.select wire:model.live="statut" :aria-label="__('courrier.fields.statut')">
                            <option value="recu">{{ __('courrier.filters.recu') }}</option>
                            <option value="remis">{{ __('courrier.filters.remis') }}</option>
                            <option value="a_numeriser">{{ __('courrier.scan.filter') }}</option>
                            <option value="tous">{{ __('courrier.filters.tous') }}</option>
                        </x-ui.select>
                    </div>
                    <div class="w-full sm:w-40">
                        <x-ui.select wire:model.live="type" :aria-label="__('courrier.fields.typeRecu')">
                            <option value="">{{ __('courrier.all_types') }}</option>
                            @foreach ($types as $t)
                                <option value="{{ $t->value }}">{{ $t->label() }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    @if ($canManage && count($selection) > 0)
                        <x-ui.button size="sm" icon="check" class="sm:ml-auto" wire:click="remettreSelection" loading="remettreSelection">
                            {{ trans_choice('courrier.hand_over_selection', count($selection), ['count' => count($selection)]) }}
                        </x-ui.button>
                    @endif
                </x-slot:toolbar>

                <x-slot:head>
                    @if ($canManage && $statut !== 'remis')
                        <th class="w-10 px-4 py-3"><span class="sr-only">{{ __('courrier.select') }}</span></th>
                    @endif
                    <x-ui.th>{{ __('courrier.fields.recu_le') }}</x-ui.th>
                    <x-ui.th>{{ __('courrier.fields.client_id') }}</x-ui.th>
                    <x-ui.th>{{ __('courrier.fields.typeRecu') }}</x-ui.th>
                    <x-ui.th>{{ __('courrier.fields.statut') }}</x-ui.th>
                    <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
                </x-slot:head>

                @forelse ($this->courriers as $m)
                    <tr wire:key="courrier-{{ $m->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                        @if ($canManage && $statut !== 'remis')
                            <td class="px-4 py-3">
                                @if ($m->estARemettre())
                                    <input type="checkbox" wire:model.live="selection" value="{{ $m->id }}" class="size-4.5 rounded-md border-slate-300 text-primary-600 focus:ring-primary-500/30 dark:border-white/20 dark:bg-white/5" aria-label="{{ __('courrier.select_one', ['client' => $m->client->raison_sociale]) }}">
                                @endif
                            </td>
                        @endif
                        <x-ui.td class="whitespace-nowrap tabular">@date($m->recu_le)</x-ui.td>
                        <x-ui.td class="min-w-52">
                            <a href="{{ route('clients.show', $m->client_id) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $m->client->raison_sociale }}</a>
                            @if ($m->expediteur)<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('courrier.from', ['expediteur' => $m->expediteur]) }}</p>@endif
                        </x-ui.td>
                        <x-ui.td class="whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5"><x-dynamic-component :component="'heroicon-o-'.$m->type->icon()" class="size-4.5 text-slate-400" aria-hidden="true" />{{ $m->type->label() }}</span>
                        </x-ui.td>
                        <x-ui.td class="whitespace-nowrap">
                            <x-ui.badge :color="$m->statut->color()" dot>{{ $m->statut->label() }}</x-ui.badge>
                            @if ($m->remis_le)<span class="ml-1 text-xs text-ink-muted dark:text-slate-400">@date($m->remis_le)</span>@endif
                            @if ($m->scan_statut)
                                <x-ui.badge :color="$m->estNumerise() ? 'success' : 'warning'" class="ml-1" :icon="$m->scan_par_client ? 'user' : null" :title="$m->scan_par_client ? __('courrier.scan.by_client') : null">{{ __('courrier.scan.states.'.$m->scan_statut) }}</x-ui.badge>
                            @endif
                            @foreach ($m->fichiers as $f)
                                <a href="{{ route('courrier.fichier', $f) }}" target="_blank" rel="noopener" class="ml-1 inline-flex align-middle text-primary-600 hover:text-primary-800 dark:text-primary-300" title="{{ __('courrier.scan.view') }} · {{ $f->nom_original }}">
                                    <x-heroicon-m-paper-clip class="size-4" aria-hidden="true" /><span class="sr-only">{{ __('courrier.scan.view') }} {{ $f->nom_original }}</span>
                                </a>
                            @endforeach
                            @if ($m->notifie_le)
                                <span class="ml-1 inline-flex align-middle text-primary-600 dark:text-primary-300" title="{{ __('courrier.notified_at', ['date' => \App\Support\Fmt::dateTime($m->notifie_le)]) }}">
                                    <x-heroicon-m-bell-alert class="size-4" aria-hidden="true" /><span class="sr-only">{{ __('courrier.notified_at', ['date' => \App\Support\Fmt::dateTime($m->notifie_le)]) }}</span>
                                </span>
                            @endif
                        </x-ui.td>
                        <x-ui.td align="right" class="whitespace-nowrap">
                            @if ($canManage)
                                @if ($m->estARemettre() && ! $m->estNumerise())
                                    <x-ui.button variant="ghost" size="sm" icon="document-arrow-up" wire:click="openScan({{ $m->id }})" :title="__('courrier.scan.attach')"><span class="max-2xl:sr-only">{{ __('courrier.scan.attach') }}</span></x-ui.button>
                                @elseif ($m->estNumerise())
                                    <x-ui.button variant="ghost" size="sm" icon="document-minus" wire:click="retirerScan({{ $m->id }})" wire:confirm="{{ __('courrier.scan.remove') }} ?" :title="__('courrier.scan.remove')"><span class="sr-only">{{ __('courrier.scan.remove') }}</span></x-ui.button>
                                @endif
                                @if ($m->estARemettre())
                                    <x-ui.button variant="soft" size="sm" icon="check" wire:click="remettre({{ $m->id }})" :title="__('courrier.hand_over')"><span class="max-xl:sr-only">{{ __('courrier.hand_over') }}</span></x-ui.button>
                                @else
                                    <x-ui.button variant="ghost" size="sm" icon="arrow-uturn-left" wire:click="annulerRemise({{ $m->id }})" :title="__('courrier.undo')"><span class="max-xl:sr-only">{{ __('courrier.undo') }}</span></x-ui.button>
                                @endif
                            @endif
                        </x-ui.td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-ui.empty-state :title="$statut === 'recu' && $search === '' ? __('courrier.empty_title') : __('courrier.empty_search')" :description="$statut === 'recu' && $search === '' ? __('courrier.empty_text') : null" :illustration="$statut === 'recu' && $search === '' ? 'mail' : 'search'" />
                        </td>
                    </tr>
                @endforelse
            </x-ui.table>
        </div>
    </div>

    @if ($canManage)
        <x-ui.modal wire:model="showScan" :title="__('courrier.scan.attach_title')" icon="document-arrow-up" width="max-w-lg">
            @if ($scanCourrier)
                <p class="mb-4 text-sm text-ink-muted dark:text-slate-400">{{ $scanCourrier->client->raison_sociale }} · {{ $scanCourrier->type->label() }} · @date($scanCourrier->recu_le)@if ($scanCourrier->expediteur) · {{ __('courrier.from', ['expediteur' => $scanCourrier->expediteur]) }}@endif</p>
            @endif
            <x-ui.field :label="__('courrier.scan.files')" for="scanFichiers" error="scanFichiers" required>
                <input id="scanFichiers" type="file" multiple wire:model="scanFichiers" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                    class="block w-full text-sm text-ink-muted file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-700 hover:file:bg-primary-100 dark:text-slate-300 dark:file:bg-primary-400/10 dark:file:text-primary-200" />
                <div wire:loading wire:target="scanFichiers" class="mt-1 text-xs text-ink-muted">…</div>
                @error('scanFichiers.*')<p class="mt-1 text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
            </x-ui.field>
            <fieldset class="mt-4 flex flex-wrap gap-4 text-sm">
                <label class="inline-flex items-center gap-2"><input type="radio" wire:model="scanContenu" value="1" class="text-primary-600"> {{ __('courrier.scan.content') }}</label>
                <label class="inline-flex items-center gap-2"><input type="radio" wire:model="scanContenu" value="0" class="text-primary-600"> {{ __('courrier.scan.envelope') }}</label>
            </fieldset>
            <div class="mt-4">
                <x-ui.checkbox id="scan-notifier" wire:model="notifier" :label="__('courrier.notify')" :description="__('courrier.mail.scan')" />
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="document-arrow-up" wire:click="joindreScan" loading="joindreScan">{{ __('courrier.scan.attach') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
