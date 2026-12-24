{{-- Frais d'annulation : règle du préavis, choix avec/sans frais (accueil), pièces à annuler.
     Variables : $devis (DevisAnnulation), $type (salle|bureau), $modifiable (bool), $avertissement (?string). --}}
@php use App\Support\Fmt; @endphp
<div class="mt-4 space-y-3">
    @if (! $devis->possible())
        <p class="flex items-start gap-2 rounded-xl bg-red-50 px-3 py-2.5 text-sm font-medium text-red-800 dark:bg-red-400/10 dark:text-red-200" role="alert">
            <x-heroicon-m-exclamation-triangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{ $devis->blocage }}
        </p>
    @else
        <div class="rounded-xl bg-slate-50 px-4 py-3 text-sm dark:bg-white/5">
            <div class="flex items-center justify-between gap-3">
                <span class="text-ink-muted dark:text-slate-400">{{ $type === 'bureau' ? __('annulations.reference_bureau') : __('annulations.reference_salle') }}</span>
                <span class="font-semibold tabular">{{ Fmt::money($devis->reference) }}</span>
            </div>
            <p class="mt-2 flex items-start gap-2 {{ $devis->gratuit || $devis->reference->isZero() ? 'text-emerald-800 dark:text-emerald-200' : 'text-amber-800 dark:text-amber-200' }}">
                <x-dynamic-component :component="$devis->gratuit || $devis->reference->isZero() ? 'heroicon-m-check-circle' : 'heroicon-m-clock'" class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                @if ($devis->reference->isZero())
                    {{ $type === 'bureau' ? __('annulations.no_contract') : __('annulations.nothing_to_charge') }}
                @elseif ($devis->gratuit)
                    {{ __('annulations.free') }}
                @else
                    {{ __('annulations.late', ['limite' => $type === 'bureau' ? Fmt::date($devis->limite) : Fmt::dateTime($devis->limite), 'taux' => $devis->taux]) }}
                @endif
            </p>
        </div>

        @if ($modifiable)
            <fieldset class="space-y-2">
                <legend class="mb-1.5 text-sm font-medium text-ink dark:text-slate-200">{{ __('annulations.fees') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50/60 dark:border-white/10 dark:has-[:checked]:bg-primary-400/10">
                        <input type="radio" wire:model.live="avecFrais" value="1" class="text-primary-600 focus:ring-primary-500/30">{{ __('annulations.with_fees') }}
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50/60 dark:border-white/10 dark:has-[:checked]:bg-primary-400/10">
                        <input type="radio" wire:model.live="avecFrais" value="0" class="text-primary-600 focus:ring-primary-500/30">{{ __('annulations.without_fees') }}
                    </label>
                </div>
                @if ($avecFrais)
                    <x-ui.field :label="__('annulations.fees_amount')" for="fraisMontant" error="fraisMontant" :hint="__('annulations.fees_hint')">
                        <x-ui.input id="fraisMontant" wire:model="fraisMontant" inputmode="decimal" suffix="TND" placeholder="0,000" />
                    </x-ui.field>
                @endif
            </fieldset>
        @else
            <p class="text-sm font-semibold {{ $devis->frais->isZero() ? 'text-emerald-800 dark:text-emerald-200' : 'text-amber-800 dark:text-amber-200' }}">
                {{ $devis->frais->isZero() ? __('annulations.portal_free') : __('annulations.portal_fees', ['montant' => Fmt::money($devis->frais)]) }}
            </p>
        @endif

        @if ($devis->pieces->isNotEmpty())
            <p class="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">
                <x-heroicon-m-document-minus class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{ __('annulations.pieces_warning', ['pieces' => $devis->pieces->pluck('numero')->implode(', ')]) }}
            </p>
        @endif
        @if (! empty($avertissement))
            <p class="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">
                <x-heroicon-m-exclamation-triangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{ $avertissement }}
            </p>
        @endif
    @endif
</div>
