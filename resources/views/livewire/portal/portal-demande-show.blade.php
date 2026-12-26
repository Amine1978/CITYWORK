@php $d = $demande; @endphp
<div>
    <a href="{{ route('portal.demandes') }}" wire:navigate class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-primary-700 dark:text-slate-400 dark:hover:text-primary-300">
        <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('demandes.portal.back') }}
    </a>

    <x-ui.page-header :title="$d->titre" :description="$d->reference().' · '.$d->categorie->nom" icon="wrench-screwdriver">
        <x-slot:actions>
            <x-ui.badge :color="$d->statutColor()" dot>{{ $d->statutLabel() }}</x-ui.badge>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($d->estOuverte())
        <p class="mb-4 flex items-center gap-2 rounded-xl bg-primary-50 px-4 py-3 text-sm text-primary-900 dark:bg-primary-400/10 dark:text-primary-100">
            <x-heroicon-o-clock class="size-5 shrink-0" aria-hidden="true" />{{ __('demandes.portal.delai', ['date' => $d->echeance->setTimezone('Africa/Tunis')->format('d/m/Y à H:i')]) }}
        </p>
    @endif

    @if ($d->statut === 'resolue')
        <x-ui.card class="mb-6 ring-2 ring-emerald-400/60">
            <p class="font-semibold">{{ __('demandes.portal.resolue_titre') }}</p>
            <p class="mt-1 text-sm text-ink-muted dark:text-slate-300">{{ __('demandes.portal.resolue_texte') }}</p>
            @if (! $showRouvrir)
                <form wire:submit="confirmer" class="mt-4 space-y-3">
                    <fieldset>
                        <legend class="mb-1.5 text-sm font-medium">{{ __('demandes.portal.noter') }}</legend>
                        <div class="flex gap-1" x-data="{ survol: 0 }">
                            @for ($i = 1; $i <= 5; $i++)
                                <label class="cursor-pointer" x-on:mouseenter="survol = {{ $i }}" x-on:mouseleave="survol = 0">
                                    <input type="radio" wire:model.live="note" value="{{ $i }}" class="peer sr-only">
                                    <span class="sr-only">{{ $i }} / 5</span>
                                    <x-heroicon-s-star aria-hidden="true" class="size-8 rounded transition duration-150 peer-focus-visible:ring-2 peer-focus-visible:ring-primary-500"
                                        x-bind:class="(survol || {{ (int) $note }}) >= {{ $i }} ? 'text-amber-400' : 'text-slate-300 dark:text-slate-600'" />
                                </label>
                            @endfor
                        </div>
                    </fieldset>
                    <x-ui.field :label="__('demandes.portal.commentaire')" for="pd-commentaire" error="commentaire">
                        <x-ui.input id="pd-commentaire" wire:model="commentaire" maxlength="500" />
                    </x-ui.field>
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button type="submit" icon="check" loading="confirmer">{{ __('demandes.portal.confirmer') }}</x-ui.button>
                        <x-ui.button variant="secondary" icon="arrow-uturn-left" wire:click="$set('showRouvrir', true)">{{ __('demandes.portal.persiste') }}</x-ui.button>
                    </div>
                </form>
            @else
                <form wire:submit="rouvrir" class="mt-4 space-y-3">
                    <x-ui.field :label="__('demandes.portal.motif')" for="pd-motif" error="motif" required>
                        <x-ui.textarea id="pd-motif" wire:model="motif" rows="3" maxlength="2000" />
                    </x-ui.field>
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button type="submit" icon="arrow-uturn-left" loading="rouvrir">{{ __('demandes.portal.persiste') }}</x-ui.button>
                        <x-ui.button variant="secondary" wire:click="$set('showRouvrir', false)">{{ __('ui.cancel') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </x-ui.card>
    @elseif ($d->statut === 'fermee' && $d->note)
        <p class="mb-4 text-sm text-ink-muted dark:text-slate-300">{{ __('demandes.note_client', ['note' => $d->note]) }} <span class="text-amber-500" aria-hidden="true">{{ str_repeat('★', $d->note) }}</span></p>
    @endif

    <x-ui.card :title="__('demandes.fil')">
        <ol class="space-y-4">
            <li class="ml-6 rounded-xl bg-primary-50 p-4 dark:bg-primary-400/10">
                <p class="mb-1 text-xs font-semibold text-ink-muted dark:text-slate-400">{{ $d->created_at->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}@if ($d->lieu) · {{ $d->lieu }}@endif</p>
                <p class="text-sm whitespace-pre-line">{{ $d->description }}</p>
            </li>
            @foreach ($d->messages as $m)
                <li wire:key="pmsg-{{ $m->id }}" @class(['rounded-xl p-4', 'ml-6 bg-primary-50 dark:bg-primary-400/10' => $m->du_client, 'bg-slate-50 dark:bg-white/5' => ! $m->du_client])>
                    <p class="mb-1 text-xs font-semibold text-ink-muted dark:text-slate-400">{{ $m->du_client ? '' : __('demandes.portal.centre').' · ' }}{{ $m->created_at->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}</p>
                    <p class="text-sm whitespace-pre-line">{{ $m->contenu }}</p>
                </li>
            @endforeach
        </ol>

        @if ($d->estOuverte())
            <form wire:submit="envoyer" class="mt-6 space-y-3 border-t border-slate-100 pt-5 dark:border-white/5">
                <x-ui.field :label="__('demandes.portal.message')" for="pd-message" error="message">
                    <x-ui.textarea id="pd-message" wire:model="message" rows="3" maxlength="5000" :placeholder="__('demandes.portal.message_placeholder')" />
                </x-ui.field>
                <div class="flex justify-end"><x-ui.button type="submit" icon="paper-airplane" loading="envoyer">{{ __('demandes.repondre.envoyer') }}</x-ui.button></div>
            </form>
        @endif
    </x-ui.card>
</div>
