@php use App\Enums\EnvoiAvis; @endphp
<div>
    <x-ui.page-header :title="__('avis.title')" :description="__('avis.description')" icon="calendar-days">
        @if ($canCreate)
            <x-slot:actions>
                <x-ui.button icon="paper-airplane" wire:click="ouvrirEmission">{{ __('avis.issue_button') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <p class="mb-5 flex flex-wrap items-center gap-2 rounded-2xl bg-white px-4 py-3 text-sm text-ink-muted shadow-xs ring-1 ring-slate-200 dark:bg-white/5 dark:text-slate-400 dark:ring-white/10">
        <x-heroicon-m-clock class="size-5 shrink-0 text-primary-600 dark:text-primary-300" aria-hidden="true" />
        @if ($auto['actif'])
            <span>{{ __('avis.auto_on', ['mois' => $auto['mois'], 'date' => $auto['date'], 'jours' => $auto['jours']]) }}</span>
        @else
            <span>{{ __('avis.auto_off') }}</span>
        @endif
        @can(\App\Enums\Permission::ParametresGerer->value)
            <a href="{{ route('parametres', ['onglet' => 'relances']) }}" wire:navigate class="font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ __('avis.auto_settings') }}</a>
        @endcan
    </p>

    @if ($stats)
        <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="{{ __('avis.stats_label') }}">
            <x-ui.stat :label="__('avis.stats.to_issue')" :value="$stats['a_emettre']" icon="document-plus" tone="amber" :hint="__('avis.stats.to_issue_hint')" />
            <x-ui.stat :label="__('avis.stats.issued')" :value="$stats['emis']" icon="calendar-days" :hint="__('avis.stats.issued_hint')" />
            <x-ui.stat :label="__('avis.stats.sent')" :value="$stats['envoyes']" icon="envelope" tone="success" :hint="__('avis.stats.sent_hint')" />
            <x-ui.stat :label="__('avis.stats.amount')" :value="$stats['net']" icon="banknotes" tone="night" :hint="__('avis.stats.amount_hint')" />
        </section>
    @endif

    <x-ui.table :paginator="$this->avis">
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('avis.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-48">
                <x-ui.select wire:model.live="mois" :aria-label="__('avis.fields.month')">
                    <option value="">{{ __('avis.all_months') }}</option>
                    @foreach ($moisOptions as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-48">
                <x-ui.select wire:model.live="etat" :aria-label="__('avis.columns.status')">
                    <option value="">{{ __('avis.all_states') }}</option>
                    @foreach (['a_envoyer', 'envoye', 'annule'] as $e)
                        <option value="{{ $e }}">{{ __('avis.states.'.$e) }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div wire:loading.delay class="ml-auto text-xs text-ink-muted dark:text-slate-400">{{ __('ui.loading') }}</div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th>{{ __('avis.columns.numero') }}</x-ui.th>
            <x-ui.th>{{ __('avis.columns.client') }}</x-ui.th>
            <x-ui.th class="hidden lg:table-cell">{{ __('avis.columns.period') }}</x-ui.th>
            <x-ui.th align="right">{{ __('avis.columns.net') }}</x-ui.th>
            <x-ui.th>{{ __('avis.columns.due') }}</x-ui.th>
            <x-ui.th>{{ __('avis.columns.status') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->avis as $a)
            @php $piece = $pieces[$a->id] ?? null; @endphp
            <tr wire:key="avis-{{ $a->id }}" @class(['align-top transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2', 'opacity-60' => $a->estAnnule()])>
                <x-ui.td class="whitespace-nowrap">
                    <p @class(['font-mono text-sm font-semibold text-primary-700 dark:text-primary-300', 'line-through' => $a->estAnnule()])>{{ $a->numero }}</p>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('avis.issued_on', ['date' => \App\Support\Fmt::date($a->date)]) }}</p>
                </x-ui.td>
                <x-ui.td class="min-w-44">
                    <a href="{{ route('clients.show', $a->client_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $a->client->raison_sociale }}</a>
                    <p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ $a->client->compte_comptable }}</p>
                </x-ui.td>
                <x-ui.td class="hidden lg:table-cell">
                    <p class="text-sm font-medium">{{ $a->moisLabel() }}</p>
                    <p class="text-xs text-ink-muted dark:text-slate-400">@date($a->periode_du) – @date($a->periode_au)</p>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">@money($a->net)</x-ui.td>
                <x-ui.td class="whitespace-nowrap tabular">@date($a->echeance)</x-ui.td>
                <x-ui.td class="max-w-64">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @if ($a->estAnnule())
                            <x-ui.badge color="neutral">{{ __('avis.states.annule') }}</x-ui.badge>
                        @elseif ($a->envoi)
                            <x-ui.badge :color="$a->envoi->color()" dot>{{ $a->envoi->label() }}</x-ui.badge>
                        @else
                            <x-ui.badge color="warning" dot>{{ __('avis.states.a_envoyer') }}</x-ui.badge>
                        @endif
                        @if ($piece)
                            <a href="{{ route('factures.show', $piece->id) }}" wire:navigate title="{{ __('avis.billed_by', ['numero' => $piece->numero]) }}">
                                <x-ui.badge :color="$piece->estMemoire() ? 'info' : 'primary'">{{ $piece->numero }}</x-ui.badge>
                            </a>
                        @endif
                    </div>
                    @if ($a->estAnnule() && $a->motif_annulation)
                        <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ $a->motif_annulation }}</p>
                    @elseif ($a->envoi === EnvoiAvis::Envoye)
                        <p class="mt-1 truncate text-xs text-ink-muted dark:text-slate-400" title="{{ $a->destinataire }}">{{ $a->envoye_le?->format('d/m/Y H:i') }} · {{ $a->destinataire }}</p>
                    @elseif ($a->envoi === EnvoiAvis::Echec)
                        <p class="mt-1 text-xs text-red-700 dark:text-red-300">{{ $a->envoi_erreur }}</p>
                    @elseif ($a->envoi === EnvoiAvis::SansEmail)
                        <a href="{{ route('clients.show', $a->client_id) }}" wire:navigate class="mt-1 inline-block text-xs font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ __('avis.add_email') }}</a>
                    @endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    <div class="flex justify-end gap-1">
                        @if ($canCreate && ! $a->estAnnule())
                            <x-ui.button size="sm" variant="soft" icon="paper-airplane" wire:click="envoyerAvis({{ $a->id }})">{{ $a->envoi ? __('avis.resend') : __('avis.send') }}</x-ui.button>
                        @endif
                        <x-ui.button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('avis.download', ['avis' => $a->id, 'format' => 'pdf'])" target="_blank" :aria-label="__('avis.pdf', ['numero' => $a->numero])" />
                        <x-ui.button size="sm" variant="ghost" icon="document-text" :href="route('avis.download', ['avis' => $a->id, 'format' => 'docx'])" :aria-label="__('avis.word', ['numero' => $a->numero])" />
                        @if ($canCreate && ! $a->estAnnule())
                            <x-ui.button size="sm" variant="ghost" icon="x-circle" wire:click="confirmerAnnulation({{ $a->id }})" :aria-label="__('avis.cancel', ['numero' => $a->numero])" />
                        @endif
                    </div>
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    @if ($search !== '' || $etat !== '')
                        <x-ui.empty-state :title="__('avis.empty_title')" :description="__('avis.empty_filtered')" illustration="search" />
                    @else
                        <x-ui.empty-state :title="__('avis.empty_title')" :description="$stats && $stats['a_emettre'] > 0 ? trans_choice('avis.empty_to_issue', $stats['a_emettre'], ['count' => $stats['a_emettre']]) : __('avis.empty_text')" illustration="invoice">
                            @if ($canCreate && $stats && $stats['a_emettre'] > 0)
                                <x-ui.button icon="paper-airplane" wire:click="ouvrirEmission">{{ __('avis.issue_button') }}</x-ui.button>
                            @endif
                        </x-ui.empty-state>
                    @endif
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    @if ($canCreate)
        <x-ui.modal wire:model="showEmettreModal" :title="__('avis.issue_title')" :description="__('avis.issue_text')" icon="paper-airplane" width="max-w-lg">
            <div class="space-y-4">
                <x-ui.field :label="__('avis.fields.month')" for="avis-mois" error="moisEmission" required>
                    <x-ui.select id="avis-mois" wire:model.live="moisEmission">
                        @foreach ($moisOptions as $val => $label)
                            <option value="{{ $val }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.checkbox id="avis-envoyer" wire:model="envoyer" :label="__('avis.fields.send')" :description="__('avis.fields.send_hint')" />
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="paper-airplane" wire:click="emettre" loading="emettre">{{ __('avis.issue_confirm') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>

        <x-ui.modal wire:model="showCancelModal" :title="__('avis.cancel_title', ['numero' => $annulant?->numero])" :description="__('avis.cancel_text')" icon="x-circle" tone="warning" width="max-w-lg">
            <x-ui.field :label="__('avis.fields.motif')" for="avis-motif" error="motif" required>
                <x-ui.input id="avis-motif" wire:model="motif" maxlength="255" wire:keydown.enter="annuler" />
            </x-ui.field>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button variant="danger" icon="x-circle" wire:click="annuler" loading="annuler">{{ __('avis.cancel_confirm') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
