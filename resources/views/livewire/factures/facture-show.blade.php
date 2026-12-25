@php
    $f = $facture;
    $pct = $f->net->isPositive() ? min(100, intdiv($f->montant_regle->millimes * 100, $f->net->millimes)) : 0;
@endphp
<div>
    <div class="no-print">
        <a href="{{ route('factures.index') }}" wire:navigate class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-primary-700 dark:text-slate-400 dark:hover:text-primary-300">
            <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('factures.back') }}
        </a>

        <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h1 class="font-display text-2xl font-bold text-ink sm:text-3xl dark:text-white">{{ $f->titre() }}</h1>
                <div class="mt-1.5 flex flex-wrap items-center gap-2 text-sm text-ink-muted dark:text-slate-400">
                    <x-ui.badge :color="$f->statutColor()" dot>{{ $f->statutLabel() }}</x-ui.badge>
                    <a href="{{ route('clients.show', $f->client_id) }}" wire:navigate class="font-medium text-ink hover:text-primary-700 dark:text-slate-200 dark:hover:text-primary-300">{{ $f->client->raison_sociale }}</a>
                    <span aria-hidden="true">·</span>
                    <span>{{ __($f->estMemoire() ? 'factures.memoire.issued_on' : 'factures.issued_on', ['date' => \App\Support\Fmt::date($f->date)]) }}</span>
                    @if ($f->vientDUnMemoire())
                        <span aria-hidden="true">·</span>
                        <span>{{ __('factures.memoire.from', ['numero' => $f->memoire_numero, 'date' => \App\Support\Fmt::date($f->memoire_date)]) }}</span>
                    @endif
                    @if ($f->devis)
                        <span aria-hidden="true">·</span>
                        <a href="{{ route('devis.show', $f->devis_id) }}" wire:navigate class="hover:text-primary-700 dark:hover:text-primary-300">{{ __('factures.from_quote', ['numero' => $f->devis->numero]) }}</a>
                    @endif
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($canPay)
                    <x-ui.button icon="banknotes" wire:click="openPayment">{{ __('factures.add_payment') }}</x-ui.button>
                @endif
                @if ($canEditer)
                    <x-ui.button variant="{{ $canPay ? 'secondary' : 'primary' }}" icon="document-check" wire:click="confirmEditer">{{ __('factures.memoire.edit') }}</x-ui.button>
                @endif
                @if ($canCancel)
                    <x-ui.button variant="secondary" :icon="$f->estMemoire() ? 'x-circle' : 'receipt-refund'" wire:click="confirmCancel">{{ $f->estMemoire() ? __('factures.memoire.cancel') : __('factures.cancel') }}</x-ui.button>
                @endif
                @if ($canSupprimer)
                    <x-ui.button variant="danger-soft" icon="trash" wire:click="confirmSupprimer">{{ $piece === 'avoir' && $f->avoir ? __('factures.suppression.button_avoir') : __('factures.suppression.button') }}</x-ui.button>
                @endif
            </div>
        </header>
    </div>

    <div class="grid gap-6 lg:grid-cols-3 print:block">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            @if ($f->avoir)
                <div class="no-print inline-flex rounded-xl bg-white p-1 shadow-xs ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10" role="tablist">
                    @foreach (['facture' => __('factures.invoice').' '.$f->numero, 'avoir' => __('factures.credit_note').' '.$f->avoir->numero] as $key => $label)
                        <button type="button" role="tab" aria-selected="{{ $piece === $key ? 'true' : 'false' }}" wire:click="$set('piece', '{{ $key }}')"
                            @class([
                                'rounded-lg px-3 py-1.5 text-sm font-semibold transition duration-150',
                                'bg-primary-600 text-white dark:bg-primary-500 dark:text-primary-950' => $piece === $key,
                                'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $piece !== $key,
                            ])>{{ $label }}</button>
                    @endforeach
                </div>
            @endif

            @include('livewire.factures.partials.doc-preview')
        </div>

        <aside class="no-print min-w-0 space-y-6">
            {{-- Situation --}}
            <x-ui.card :title="__('factures.summary')">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('factures.net') }}</dt><dd class="font-semibold tabular">@money($f->net)</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('factures.paid') }}</dt><dd class="tabular text-emerald-700 dark:text-emerald-300">@money($f->montant_regle)</dd></div>
                    @if ($f->montant_credite->isPositive())
                        <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('factures.credited') }}</dt><dd class="tabular">@money($f->montant_credite)</dd></div>
                        @if ($f->avoir?->a_rembourser->isPositive())
                            <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ $f->avoir->rembourse_le ? __('factures.refunded') : __('factures.to_refund') }}</dt><dd class="tabular font-semibold text-amber-700 dark:text-amber-300">@money($f->avoir->a_rembourser)</dd></div>
                        @endif
                    @endif
                    <div class="flex justify-between gap-3 border-t border-slate-100 pt-2 dark:border-white/6">
                        <dt class="font-semibold">{{ __('factures.rest') }}</dt>
                        <dd @class(['font-display text-lg font-bold tabular', 'text-red-700 dark:text-red-300' => $f->estEnRetard(), 'text-ink dark:text-white' => ! $f->estEnRetard()])>@money($f->reste())</dd>
                    </div>
                </dl>
                @if ($f->statut !== \App\Enums\StatutFacture::Annulee)
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-white/8" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="{{ __('factures.paid') }}">
                        <div class="h-full rounded-full bg-emerald-500 transition-[width] duration-200" style="width: {{ $pct }}%"></div>
                    </div>
                @endif
                @if ($f->statut !== \App\Enums\StatutFacture::Annulee)
                    <p class="mt-3 flex items-center gap-1.5 text-xs text-ink-muted dark:text-slate-400">
                        <x-heroicon-m-calendar class="size-4" aria-hidden="true" />{{ __('factures.due_on', ['date' => $echeanceLabel]) }}
                    </p>
                @endif
                @if ($f->estMemoire() && $f->statut !== \App\Enums\StatutFacture::Annulee && $f->montant_regle->isZero())
                    <p class="mt-3 flex items-start gap-1.5 text-xs text-ink-muted dark:text-slate-400">
                        <x-heroicon-m-information-circle class="size-4 shrink-0" aria-hidden="true" />{{ __('factures.memoire.edit_hint') }}
                    </p>
                @endif
                @if ($f->estMemoire() && $f->motif_annulation)
                    <p class="mt-3 rounded-lg bg-slate-100 px-3 py-2 text-xs text-ink-muted dark:bg-white/5 dark:text-slate-300">
                        {{ __('factures.memoire.cancelled_note', ['date' => \App\Support\Fmt::date($f->updated_at), 'motif' => $f->motif_annulation]) }}
                    </p>
                @endif
                @if ($f->avoir)
                    <p class="mt-3 rounded-lg bg-slate-100 px-3 py-2 text-xs text-ink-muted dark:bg-white/5 dark:text-slate-300">
                        {{ $f->avoir->partiel
                            ? __('factures.partial_credit', ['numero' => $f->avoir->numero, 'montant' => $f->avoir->net->format(), 'date' => \App\Support\Fmt::date($f->avoir->date)])
                            : __('factures.cancelled_by', ['numero' => $f->avoir->numero, 'date' => \App\Support\Fmt::date($f->avoir->date)]) }}
                        <span class="mt-0.5 block italic">« {{ $f->avoir->motif }} »</span>
                    </p>
                @endif
            </x-ui.card>

            {{-- Règlements --}}
            <x-ui.card :title="__('factures.payments')" :padding="false">
                @if ($canPay || $lienPaiement)
                    <x-slot:actions>
                        @if ($lienPaiement)
                            <x-ui.button variant="ghost" size="sm" icon="link" :title="__('paiements.link_hint', ['jours' => config('citywork.paiement.validite_lien_jours')])"
                                data-lien="{{ $lienPaiement }}" data-ok="{{ __('paiements.link_copied') }}"
                                x-data x-on:click="navigator.clipboard.writeText($el.dataset.lien).then(() => $store.toasts.push({ type: 'success', title: $el.dataset.ok, message: '' }))">{{ __('paiements.copy_link') }}</x-ui.button>
                        @endif
                        @if ($canPay)
                            <x-ui.button variant="soft" size="sm" icon="plus" wire:click="openPayment">{{ __('factures.pay') }}</x-ui.button>
                        @endif
                    </x-slot:actions>
                @endif
                @if ($f->reglements->isEmpty())
                    <p class="p-5 text-sm text-ink-muted dark:text-slate-400">{{ __('factures.payments_none') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/6">
                        @foreach ($f->reglements as $r)
                            <li wire:key="reg-{{ $r->id }}" class="flex items-start justify-between gap-3 px-5 py-3 text-sm">
                                <div class="flex min-w-0 gap-3">
                                    <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300">
                                        <x-dynamic-component :component="'heroicon-o-'.$r->mode->icon()" class="size-4.5" aria-hidden="true" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="font-medium">{{ $r->mode->label() }}@if ($r->tauxRetenueLabel()) <span class="font-normal">({{ $r->tauxRetenueLabel() }})</span>@endif <span class="font-normal text-ink-muted dark:text-slate-400">· @date($r->date)</span></p>
                                        @if ($r->referenceComplete())<p class="truncate text-xs text-ink-muted dark:text-slate-400">{{ $r->referenceComplete() }}</p>@endif
                                        @if ($r->echeance)<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('factures.payment.echeance') }} : @date($r->echeance)</p>@endif
                                        @if ($r->estRetenue())
                                            <x-ui.badge :color="$r->certificat_recu_le ? 'success' : 'warning'" class="mt-1">{{ $r->certificat_recu_le ? __('factures.retenue.certificat_recu') : __('factures.retenue.certificat_a_recevoir') }}</x-ui.badge>
                                        @endif
                                        @if ($r->rapproche_le)
                                            <x-ui.badge color="success" class="mt-1">{{ __('factures.payment.reconciled', ['date' => \App\Support\Fmt::date($r->rapproche_le)]) }}</x-ui.badge>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex shrink-0 items-center gap-1">
                                    <span class="font-semibold tabular">@money($r->montant)</span>
                                    @if ($canManagePayments && ! $r->rapproche_le)
                                        <x-ui.button variant="ghost" size="icon" icon="trash" wire:click="confirmDeletePayment({{ $r->id }})" :aria-label="__('factures.payment.delete')" :title="__('factures.payment.delete')" />
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            @include('livewire.factures.partials.elfatoora-carte')

            <p class="flex gap-2 px-1 text-xs text-ink-muted dark:text-slate-400">
                <x-heroicon-m-lock-closed class="size-4 shrink-0" aria-hidden="true" />
                <span>{{ $cancelBlocked ? __('factures.cancel_blocked_paid') : __($f->estMemoire() ? 'factures.memoire.immutable_note' : 'factures.immutable_note') }}</span>
            </p>
        </aside>
    </div>

    {{-- Tiroir : règlement --}}
    @if ($canPay)
        <x-ui.drawer wire:model="showPaymentDrawer" :title="__('factures.payment_title', ['numero' => $f->numero])" :description="__('factures.payment_hint', ['reste' => $f->reste()->format()])">
            <form wire:submit="savePayment" id="payment-form" class="space-y-5">
                <fieldset>
                    <legend class="mb-1.5 block text-sm font-medium text-ink dark:text-slate-200">{{ __('factures.payment.mode') }}<span class="text-red-600 dark:text-red-400" aria-hidden="true"> *</span></legend>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach (\App\Enums\ModeReglement::saisissables() as $mode)
                            <label wire:key="mode-{{ $mode->value }}" @class([
                                'flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-medium ring-1 transition duration-150 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-primary-600',
                                'bg-primary-50 text-primary-800 ring-primary-500 dark:bg-primary-400/10 dark:text-primary-200 dark:ring-primary-400' => $reglement->mode === $mode->value,
                                'ring-slate-200 hover:bg-slate-50 dark:ring-white/10 dark:hover:bg-white/5' => $reglement->mode !== $mode->value,
                            ])>
                                <input type="radio" class="sr-only" value="{{ $mode->value }}" wire:model.live="reglement.mode">
                                <x-dynamic-component :component="'heroicon-o-'.$mode->icon()" class="size-4.5 shrink-0" aria-hidden="true" />
                                {{ $mode->label() }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                @if ($reglement->modeEnum()->estRetenue())
                    @php($choixRetenue = $reglement->tauxRetenue())
                    <x-ui.field :label="__('factures.retenue.rate')" for="reg-retenue"
                        :hint="$choixRetenue ? __('factures.retenue.base_hint', ['base' => __('factures.retenue.base_'.$choixRetenue['base']), 'montant' => \App\Support\RetenueSource::base($f, $choixRetenue['base'])->format()]) : null">
                        <x-ui.select id="reg-retenue" wire:model.live="reglement.retenue">
                            @foreach (\App\Support\RetenueSource::options() as $cle => $libelle)
                                <option value="{{ $cle }}">{{ $libelle }}</option>
                            @endforeach
                            <option value="">{{ __('factures.retenue.free') }}</option>
                        </x-ui.select>
                    </x-ui.field>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('factures.payment.date')" for="reg-date" error="reglement.date" required>
                        <x-ui.input type="date" id="reg-date" wire:model="reglement.date" max="{{ today()->toDateString() }}" />
                    </x-ui.field>
                    <x-ui.field :label="__('factures.payment.montant')" for="reg-montant" error="reglement.montant" required>
                        <x-ui.input id="reg-montant" wire:model="reglement.montant" inputmode="decimal" suffix="TND" class="tabular" />
                    </x-ui.field>
                </div>
                @if ($reglement->montant !== $f->reste()->toInput())
                    <button type="button" wire:click="solder" class="-mt-3 text-xs font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ __('factures.payment.fill_rest', ['reste' => $f->reste()->format()]) }}</button>
                @endif

                @if ($reglement->modeEnum()->exigeNumero())
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field :label="__('factures.payment.numero')" for="reg-numero" error="reglement.numero" required>
                            <x-ui.input id="reg-numero" wire:model="reglement.numero" maxlength="30" class="font-mono" />
                        </x-ui.field>
                        <x-ui.field :label="__('factures.payment.banque')" for="reg-banque" error="reglement.banque">
                            <x-ui.input id="reg-banque" wire:model="reglement.banque" maxlength="60" list="banques" />
                        </x-ui.field>
                    </div>
                    <datalist id="banques">
                        @foreach (['BIAT', 'STB', 'BNA', 'Attijari Bank', 'Amen Bank', 'BH Bank', 'UIB', 'UBCI', 'BT', 'ATB', 'Zitouna', 'QNB', 'La Poste'] as $b)
                            <option value="{{ $b }}"></option>
                        @endforeach
                    </datalist>
                @endif
                @if ($reglement->modeEnum()->estRetenue())
                    <x-ui.field :label="__('factures.retenue.certificat')" for="reg-certificat" error="reglement.numero" :hint="__('factures.retenue.certificat_hint')">
                        <x-ui.input id="reg-certificat" wire:model="reglement.numero" maxlength="30" class="font-mono" />
                    </x-ui.field>
                @endif
                @if ($reglement->modeEnum()->exigeEcheance())
                    <x-ui.field :label="__('factures.payment.echeance')" for="reg-echeance" error="reglement.echeance" required class="sm:max-w-[50%]">
                        <x-ui.input type="date" id="reg-echeance" wire:model="reglement.echeance" />
                    </x-ui.field>
                @endif

                <x-ui.field :label="__('factures.payment.reference')" for="reg-ref" error="reglement.reference" :hint="__('factures.payment.reference_hint')">
                    <x-ui.input id="reg-ref" wire:model="reglement.reference" maxlength="60" />
                </x-ui.field>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="payment-form" icon="check" loading="savePayment">{{ __('factures.payment.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif

    {{-- Suppression d'un règlement --}}
    @if ($canManagePayments)
        <x-ui.modal wire:model="showDeletePaymentModal" :title="__('factures.payment.delete_title')" icon="trash" tone="danger">
            @if ($deleting)
                <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('factures.payment.delete_text', ['montant' => $deleting->montant->format(), 'date' => \App\Support\Fmt::date($deleting->date)]) }}</p>
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button variant="danger" icon="trash" wire:click="deletePayment" loading="deletePayment">{{ __('factures.payment.delete') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    @if ($canTtn)
        @include('livewire.factures.partials.elfatoora-import')
    @endif

    {{-- Édition de la facture d'un mémoire --}}
    @if ($canEditer)
        <x-ui.modal wire:model="showEditerModal" :title="__('factures.memoire.edit_title')" :description="__('factures.memoire.edit_text', ['memoire' => $f->numero, 'date' => \App\Support\Fmt::date(today())])" icon="document-check" width="max-w-lg">
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="document-check" wire:click="editer" loading="editer">{{ __('factures.memoire.edit') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    {{-- Annulation : par avoir pour une facture, sans avoir pour un mémoire --}}
    @if ($canCancel)
        <x-ui.modal wire:model="showCancelModal" :title="$f->estMemoire() ? __('factures.memoire.cancel_title') : __('factures.cancel_title', ['numero' => $f->numero])" :description="$f->estMemoire() ? __('factures.memoire.cancel_text') : __('factures.cancel_text', ['montant' => $f->net->format()])" :icon="$f->estMemoire() ? 'x-circle' : 'receipt-refund'" tone="warning" width="max-w-lg">
            <x-ui.field :label="__('factures.cancel_motif')" for="avoir-motif" error="motif" :hint="__('factures.cancel_motif_hint')" required>
                <x-ui.input id="avoir-motif" wire:model="motif" maxlength="255" wire:keydown.enter="cancel" />
            </x-ui.field>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button variant="danger" :icon="$f->estMemoire() ? 'x-circle' : 'receipt-refund'" wire:click="cancel" loading="cancel">{{ $f->estMemoire() ? __('factures.memoire.cancel') : __('factures.cancel_confirm') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    {{-- Suppression d'une pièce émise par erreur : administrateur, mot de passe + « erreur » --}}
    @if ($canSupprimer)
        <x-ui.modal wire:model="showSupprimerModal" :title="__('factures.suppression.title', ['numero' => $piece === 'avoir' && $f->avoir ? $f->avoir->numero : $f->numero])"
            :description="$piece === 'avoir' && $f->avoir ? __('factures.suppression.text_avoir', ['facture' => $f->numero]) : __('factures.suppression.text')" icon="trash" tone="danger" width="max-w-lg">
            @if ($refusSuppression)
                <div class="rounded-xl bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200 dark:bg-red-500/10 dark:text-red-200 dark:ring-red-500/30" role="alert">
                    <p class="font-semibold">{{ __('factures.suppression.impossible') }}</p>
                    <p class="mt-1">{{ $refusSuppression }}</p>
                </div>
            @else
                <div class="space-y-4">
                    <x-ui.field :label="__('factures.suppression.password')" for="supp-password" error="suppressionMotDePasse" required>
                        <x-ui.input id="supp-password" type="password" wire:model="suppressionMotDePasse" autocomplete="current-password" />
                    </x-ui.field>
                    <x-ui.field :label="__('factures.suppression.confirmation')" for="supp-confirmation" error="suppressionConfirmation" :hint="__('factures.suppression.confirmation_hint')" required>
                        <x-ui.input id="supp-confirmation" wire:model="suppressionConfirmation" autocomplete="off" placeholder="erreur" wire:keydown.enter="supprimer" />
                    </x-ui.field>
                </div>
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                @if (! $refusSuppression)
                    <x-ui.button variant="danger" icon="trash" wire:click="supprimer" loading="supprimer">{{ __('factures.suppression.confirm') }}</x-ui.button>
                @endif
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
