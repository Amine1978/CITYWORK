<div>
    <a href="{{ route('depenses.index') }}" wire:navigate class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white">
        <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('depenses.title') }}
    </a>
    <x-ui.page-header :title="$d->libelle" :description="$d->piece().' · '.($d->fournisseur?->nom ?? __('depenses.no_supplier'))" icon="shopping-cart">
        @if ($peutGerer)
            <x-slot:actions>
                @if ($d->estBrouillon())
                    <x-ui.button variant="secondary" icon="pencil-square" wire:click="$dispatch('depense-modifier', { id: {{ $d->id }} })">{{ __('depenses.correct') }}</x-ui.button>
                    <x-ui.button icon="check" wire:click="confirmer">{{ __('depenses.confirm') }}</x-ui.button>
                @else
                    <x-ui.button variant="secondary" icon="pencil-square" wire:click="$dispatch('depense-modifier', { id: {{ $d->id }} })">{{ __('ui.edit') }}</x-ui.button>
                    @if ($d->estOuverte())<x-ui.button icon="banknotes" wire:click="$dispatch('depense-payer', { id: {{ $d->id }} })">{{ __('depenses.payment.button') }}</x-ui.button>@endif
                @endif
                @if ($d->paiements->isEmpty())
                    <x-ui.button variant="ghost" size="icon" icon="trash" wire:click="supprimer" wire:confirm="{{ __('depenses.delete_confirm', ['libelle' => $d->libelle]) }}" :aria-label="__('ui.delete')" />
                @endif
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <div class="grid gap-6 xl:grid-cols-[1fr_380px]">
        <div class="min-w-0 space-y-6">
            @php $prevue = $d->retenuePrevue(); @endphp
            @if ($prevue->isPositive())
                <p class="flex items-start gap-2 rounded-xl bg-night-50 p-4 text-sm text-night-700 dark:bg-night-400/15 dark:text-night-200"><x-heroicon-o-receipt-percent class="size-5 shrink-0" aria-hidden="true" />{{ __('tej.prevue', ['montant' => $prevue->format()]) }}</p>
            @endif
            <x-ui.table blocs>
                <x-slot:toolbar><h2 class="font-semibold text-ink dark:text-white">{{ __('depenses.payments') }}</h2></x-slot:toolbar>
                <x-slot:head>
                    <x-ui.th>{{ __('depenses.fields.date') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.mode') }}</x-ui.th>
                    <x-ui.th align="right">{{ __('depenses.fields.montant') }}</x-ui.th><x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
                </x-slot:head>
                @forelse ($d->paiements as $p)
                    <tr wire:key="paiement-{{ $p->id }}">
                        <x-ui.td class="whitespace-nowrap tabular">@date($p->date)</x-ui.td>
                        <x-ui.td>
                            <span class="inline-flex items-center gap-1.5 font-medium"><x-dynamic-component :component="'heroicon-o-'.$p->mode->icon()" class="size-4.5 text-slate-400" aria-hidden="true" />{{ $p->mode->label() }}</span>
                            @if ($p->detail())<p class="text-xs text-ink-muted dark:text-slate-400">{{ $p->detail() }}</p>@endif
                            @if ($p->estRetenue())
                                <p class="text-xs {{ $p->reverse_le ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300' }}">{{ $p->reverse_le ? __('depenses.payment.remitted', ['date' => \App\Support\Fmt::date($p->reverse_le)]) : __('depenses.payment.to_remit') }}</p>
                            @elseif ($p->rapproche_le)
                                <p class="text-xs text-emerald-700 dark:text-emerald-300">{{ __('depenses.payment.debited_on') }} @date($p->rapproche_le)</p>
                            @elseif ($p->mode->exigeNumero())
                                <p class="text-xs text-amber-700 dark:text-amber-300">{{ __('depenses.payment.pending_debit') }}</p>
                            @endif
                        </x-ui.td>
                        <x-ui.td align="right" class="font-semibold whitespace-nowrap">{{ $p->montant->format() }}</x-ui.td>
                        <x-ui.td align="right" class="whitespace-nowrap">
                            <div class="inline-flex gap-1">
                                @if ($p->estRetenue())<x-ui.button size="sm" variant="ghost" icon="document-text" :href="route('depenses.retenue-pdf', $p)" target="_blank">PDF</x-ui.button>@endif
                                @if ($peutGerer && $p->mode->exigeNumero() && ! $p->rapproche_le)<x-ui.button size="sm" variant="ghost" icon="check-badge" wire:click="ouvrirDebit({{ $p->id }})">{{ __('depenses.payment.mark_debited') }}</x-ui.button>@endif
                                @if ($peutGerer && ! $p->rapproche_le && ! $p->reverse_le)
                                    <x-ui.button size="sm" variant="ghost" icon="trash" wire:click="supprimerPaiement({{ $p->id }})" wire:confirm="{{ __('depenses.payment.delete_confirm', ['montant' => $p->montant->format()]) }}"><span class="sr-only">{{ __('ui.delete') }}</span></x-ui.button>
                                @endif
                            </div>
                        </x-ui.td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-sm text-ink-muted dark:text-slate-400">{{ __('depenses.payment.none') }}</td></tr>
                @endforelse
            </x-ui.table>

            <x-ui.card :title="__('depenses.files.title')">
                @if ($d->fichiers->isEmpty())
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('depenses.files.none') }}</p>
                @else
                    <ul class="grid gap-3 sm:grid-cols-2">
                        @foreach ($d->fichiers as $f)
                            <li wire:key="fichier-{{ $f->id }}" class="flex items-center gap-3 rounded-xl p-2 ring-1 ring-slate-200 dark:ring-white/10">
                                <a href="{{ route('depenses.fichier', $f) }}" target="_blank" rel="noopener" class="flex min-w-0 flex-1 items-center gap-3 rounded-lg text-sm font-medium text-ink hover:text-primary-700 dark:text-slate-200 dark:hover:text-primary-300">
                                    @if (str_starts_with($f->mime, 'image/'))
                                        <img src="{{ route('depenses.fichier', $f) }}" alt="" loading="lazy" class="size-12 rounded-lg object-cover">
                                    @else
                                        <span class="grid size-12 shrink-0 place-items-center rounded-lg bg-slate-100 dark:bg-white/8"><x-heroicon-o-document-text class="size-6 text-slate-500" aria-hidden="true" /></span>
                                    @endif
                                    <span class="truncate">{{ $f->nom_original }}</span>
                                </a>
                                @if ($peutGerer)<x-ui.button size="sm" variant="ghost" icon="trash" wire:click="supprimerFichier({{ $f->id }})" wire:confirm="{{ __('depenses.files.delete_confirm', ['nom' => $f->nom_original]) }}"><span class="sr-only">{{ __('ui.delete') }}</span></x-ui.button>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($peutGerer)
                    <form wire:submit="joindre" class="mt-5 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4 dark:border-white/8">
                        <x-ui.field class="min-w-0 flex-1" for="show-fichiers" error="fichiers" :label="__('depenses.files.add')" :hint="__('depenses.form.fichiers_hint')"><x-depenses.fichiers id="show-fichiers" /></x-ui.field>
                        <x-ui.button type="submit" variant="secondary" icon="paper-clip" loading="joindre">{{ __('depenses.files.add') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        </div>

        <x-ui.card class="self-start">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div><p class="text-sm text-ink-muted dark:text-slate-400">{{ __('depenses.fields.net') }}</p><p class="font-display text-2xl font-bold tabular text-ink dark:text-white">{{ $d->net->format() }}</p></div>
                <x-depenses.statut :d="$d" />
            </div>
            <dl class="divide-y divide-slate-100 text-sm dark:divide-white/6">
                @foreach (array_filter([
                    'total_ht' => $d->total_ht->format(), 'tva' => $d->tva->format(), 'timbre' => $d->timbre->isPositive() ? $d->timbre->format() : null,
                    'cout' => $d->cout->format(), 'regle' => $d->montant_regle->format(), 'reste' => $d->reste()->format(),
                    'date' => \App\Support\Fmt::date($d->date), 'echeance' => \App\Support\Fmt::date($d->echeance), 'numero_piece' => $d->numero_piece,
                    'categorie_id' => $d->categorie->nom.' ('.$d->categorie->compte.')', 'compte_comptable' => $d->fournisseur?->compte_comptable, 'note' => $d->note,
                ]) as $cle => $valeur)
                    <div class="flex justify-between gap-4 py-2.5"><dt class="text-ink-muted dark:text-slate-400">{{ __('depenses.fields.'.$cle) }}</dt><dd class="text-right font-medium tabular text-ink dark:text-slate-200">{{ $valeur }}</dd></div>
                    @if ($cle === 'tva' && count($d->ventilation()) > 1)
                        @foreach ($d->ventilation() as $l)
                            <div class="flex justify-between gap-4 py-2 pl-4 text-xs"><dt class="text-ink-muted dark:text-slate-400">{{ \App\Models\Depense::libelleTaux($l['taux']) }} · {{ __('depenses.form.sur_ht', ['ht' => $l['ht']->format(false)]) }}</dt><dd class="text-right tabular text-ink-muted dark:text-slate-400">{{ $l['tva']->format() }}</dd></div>
                        @endforeach
                    @endif
                @endforeach
            </dl>
        </x-ui.card>
    </div>

    @if ($peutGerer)
        <x-ui.modal wire:model="showDebit" :title="__('depenses.payment.mark_title')" icon="check-badge">
            <x-ui.field :label="__('depenses.payment.debited_on')" for="debiteLe" required><x-ui.input id="debiteLe" type="date" wire:model="debiteLe" /></x-ui.field>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="check" wire:click="marquerDebite" loading="marquerDebite">{{ __('ui.confirm') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
        <livewire:depenses.formulaire-depense />
        <livewire:depenses.formulaire-paiement />
    @endif
</div>
