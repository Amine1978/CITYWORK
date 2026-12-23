@php $stats = $this->stats; @endphp
<div>
    <x-ui.page-header :title="__('relances.title')" :description="__('relances.description')" icon="bell-alert" />

    <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat :label="__('relances.kpi.late')" :value="$stats['retard']" icon="exclamation-triangle" :tone="$stats['retard'] > 0 ? 'danger' : 'success'"
            :hint="trans_choice('relances.kpi.late_hint', $stats['retard'], ['count' => $stats['retard']])" />
        <x-ui.stat :label="__('relances.kpi.amount')" :value="$stats['montant']->format()" icon="banknotes" tone="amber" :hint="__('relances.kpi.amount_hint')" />
        <x-ui.stat :label="__('relances.kpi.sent')" :value="$stats['mois']" icon="paper-airplane" tone="primary"
            :hint="trans_choice('relances.kpi.sent_hint', $stats['mois'], ['count' => $stats['mois']])" />
        <x-ui.stat :label="__('relances.kpi.final')" :value="$stats['derniers']" icon="no-symbol" tone="night" :hint="__('relances.kpi.final_hint')" />
    </div>

    <p class="mb-4 flex items-start gap-2 text-sm text-ink-muted dark:text-slate-400">
        <x-heroicon-o-clock class="mt-0.5 size-4.5 shrink-0" aria-hidden="true" />
        {{ $auto ? __('relances.auto_on', ['heure' => $heure, 'jours' => $intervalle]) : __('relances.auto_off') }}
    </p>

    <x-ui.table :paginator="$onglet === 'journal' ? $this->journal : $this->retards">
        <x-slot:toolbar>
            <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 dark:bg-white/6" role="tablist" aria-label="{{ __('relances.title') }}">
                @foreach (['retards', 'journal'] as $o)
                    <button type="button" role="tab" wire:click="$set('onglet', '{{ $o }}')" aria-selected="{{ $onglet === $o ? 'true' : 'false' }}"
                        @class(['rounded-lg px-3 py-1.5 text-sm font-medium transition duration-150 focus-visible:outline-2 focus-visible:outline-primary-600',
                            'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $onglet === $o,
                            'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $onglet !== $o])>
                        {{ __('relances.tabs.'.$o) }}
                    </button>
                @endforeach
            </div>
            <div class="w-full sm:ml-auto sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('relances.search')" :aria-label="__('ui.search')" />
            </div>
        </x-slot:toolbar>

        @if ($onglet === 'journal')
            <x-slot:head>
                <x-ui.th>{{ __('relances.columns.date') }}</x-ui.th>
                <x-ui.th>{{ __('relances.columns.facture') }}</x-ui.th>
                <x-ui.th>{{ __('relances.columns.niveau') }}</x-ui.th>
                <x-ui.th class="hidden lg:table-cell">{{ __('relances.columns.destinataire') }}</x-ui.th>
                <x-ui.th align="right">{{ __('relances.columns.montant') }}</x-ui.th>
                <x-ui.th>{{ __('relances.columns.statut') }}</x-ui.th>
            </x-slot:head>

            @forelse ($this->journal as $r)
                <tr wire:key="relance-{{ $r->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                    <x-ui.td class="whitespace-nowrap">
                        <span class="tabular">{{ \App\Support\Fmt::dateTime($r->created_at) }}</span>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ $r->automatique ? __('relances.auto') : __('relances.by', ['nom' => $r->envoyePar?->name ?? '—']) }}</p>
                    </x-ui.td>
                    <x-ui.td class="min-w-48">
                        <a href="{{ route('factures.show', $r->facture_id) }}" class="font-mono text-sm font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $r->facture->numero }}</a>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ $r->facture->client->raison_sociale }}</p>
                    </x-ui.td>
                    <x-ui.td class="whitespace-nowrap"><x-ui.badge :color="$r->niveau->color()">{{ $r->niveau->label() }}</x-ui.badge></x-ui.td>
                    <x-ui.td class="hidden max-w-56 truncate lg:table-cell">{{ $r->destinataire }}</x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ $r->montant->format() }}</x-ui.td>
                    <x-ui.td class="whitespace-nowrap">
                        <x-ui.badge :color="$r->statut->color()" dot>{{ $r->statut->label() }}</x-ui.badge>
                        @if ($r->erreur)<p class="mt-1 max-w-56 truncate text-xs text-red-700 dark:text-red-300" title="{{ $r->erreur }}">{{ $r->erreur }}</p>@endif
                    </x-ui.td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state :title="__('relances.journal_empty')" illustration="mail" /></td></tr>
            @endforelse
        @else
            <x-slot:head>
                <x-ui.th>{{ __('relances.columns.facture') }}</x-ui.th>
                <x-ui.th>{{ __('relances.columns.echeance') }}</x-ui.th>
                <x-ui.th align="right">{{ __('relances.columns.reste') }}</x-ui.th>
                <x-ui.th class="hidden lg:table-cell">{{ __('relances.columns.relances') }}</x-ui.th>
                <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
            </x-slot:head>

            @forelse ($this->retards as $f)
                @php $niveau = $relances->niveau($f); $jours = $f->joursDeRetard(); @endphp
                <tr wire:key="retard-{{ $f->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                    <x-ui.td class="min-w-52">
                        <a href="{{ route('factures.show', $f) }}" class="font-mono text-sm font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $f->numero }}</a>@if ($f->estMemoire()) <x-ui.badge color="info">{{ __('factures.memoire.short') }}</x-ui.badge>@endif
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ $f->client->raison_sociale }} · {{ $f->client->compte_comptable }}</p>
                        @if (blank($f->client->email))
                            <x-ui.badge color="neutral" class="mt-1">{{ __('relances.no_email') }}</x-ui.badge>
                        @endif
                    </x-ui.td>
                    <x-ui.td class="whitespace-nowrap">
                        <span class="tabular">@date($f->echeance)</span>
                        <div class="mt-1"><x-ui.badge color="danger" dot>{{ trans_choice('relances.late_days', $jours, ['count' => $jours]) }}</x-ui.badge></div>
                    </x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ $f->reste()->format() }}</x-ui.td>
                    <x-ui.td class="hidden whitespace-nowrap lg:table-cell">
                        <p class="text-sm">{{ trans_choice('relances.count', $f->relances_envoyees, ['count' => $f->relances_envoyees]) }}</p>
                        @if ($f->derniere_relance)
                            <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('relances.last', ['date' => \App\Support\Fmt::date(\Carbon\CarbonImmutable::parse($f->derniere_relance))]) }}</p>
                        @endif
                    </x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap">
                        <div class="inline-flex flex-col items-end gap-1.5">
                            <x-ui.badge :color="$niveau->color()">{{ $niveau->label() }}</x-ui.badge>
                            <x-ui.button variant="soft" size="sm" icon="envelope" wire:click="preparer({{ $f->id }})" :disabled="blank($f->client->email)">
                                {{ __('relances.prepare') }}
                            </x-ui.button>
                        </div>
                    </x-ui.td>
                </tr>
            @empty
                <tr><td colspan="5"><x-ui.empty-state :title="$search === '' ? __('relances.empty_title') : __('relances.empty_title')" :description="$search === '' ? __('relances.empty_text') : null" :illustration="$search === '' ? 'invoice' : 'search'" /></td></tr>
            @endforelse
        @endif
    </x-ui.table>

    <x-ui.modal wire:model="showApercu" :title="$this->facture ? __('relances.preview_title', ['niveau' => $relances->niveau($this->facture)->label(), 'numero' => $this->facture->numero]) : __('relances.prepare')"
        :description="__('relances.preview_hint')" icon="envelope" width="max-w-2xl">
        @if ($f = $this->facture)
            <div class="space-y-4">
                <div class="grid gap-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-3 dark:bg-white/4">
                    <div><p class="text-xs text-ink-muted dark:text-slate-400">{{ __('relances.fields.destinataire') }}</p><p class="truncate font-medium">{{ $f->client->email }}</p></div>
                    <div><p class="text-xs text-ink-muted dark:text-slate-400">{{ __('relances.columns.reste') }}</p><p class="tabular font-semibold">{{ $f->reste()->format() }}</p></div>
                    <div><p class="text-xs text-ink-muted dark:text-slate-400">{{ __('relances.columns.echeance') }}</p><p class="tabular">@date($f->echeance)</p></div>
                </div>
                <x-ui.field :label="__('relances.fields.objet')" for="relance-objet" error="objet" required>
                    <x-ui.input id="relance-objet" wire:model="objet" maxlength="190" />
                </x-ui.field>
                <x-ui.field :label="__('relances.fields.message')" for="relance-message" error="message" required>
                    <x-ui.textarea id="relance-message" wire:model="message" rows="12" class="text-sm leading-relaxed" />
                </x-ui.field>
            </div>
        @endif
        <x-slot:footer>
            <x-ui.button variant="ghost" icon="arrow-path" class="mr-auto" wire:click="retablirTexte">{{ __('relances.reset_text') }}</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="paper-airplane" wire:click="envoyer" loading="envoyer">{{ __('relances.send') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
