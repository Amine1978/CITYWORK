@php
    $type = $this->typeActe;
    $champs = $type->champs();
    $erreurs = $this->erreurs;
@endphp
<div>
    <x-ui.page-header :title="__('modeles.title')" :description="__('modeles.description')" icon="document-text" />

    <x-parametres.onglets actif="modeles" />

    <p class="mb-5 flex items-start gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">
        <x-heroicon-o-scale class="mt-0.5 size-5 shrink-0" aria-hidden="true" />{{ __('modeles.legal') }}
    </p>

    {{-- Choix du modèle --}}
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex flex-wrap rounded-xl bg-slate-100 p-1 dark:bg-white/6" role="tablist" aria-label="{{ __('modeles.title') }}">
            @foreach ($types as $t)
                <button type="button" role="tab" wire:click="$set('type', '{{ $t->value }}')" aria-selected="{{ $t === $type ? 'true' : 'false' }}"
                    @class(['rounded-lg px-3.5 py-2 text-sm font-medium transition duration-150',
                        'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $t === $type,
                        'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $t !== $type])>{{ $t->label() }}</button>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge color="neutral">{{ $version === 0 ? __('modeles.origin') : __('modeles.version', ['version' => $version]) }} · {{ __('modeles.in_force') }}</x-ui.badge>
            @if ($this->modifie)
                <x-ui.badge color="warning" dot>{{ __('modeles.unsaved') }}</x-ui.badge>
            @endif
        </div>
    </div>

    <div class="grid gap-6 2xl:grid-cols-2">
        {{-- Édition --}}
        <div class="min-w-0 space-y-5">
            <x-ui.card>
                <x-ui.field :label="__('modeles.fields.titre')" for="modele-titre" required>
                    <x-ui.input id="modele-titre" wire:model.live.debounce.500ms="contenu.titre" maxlength="150" />
                </x-ui.field>
                @include('livewire.parametres.partials.erreurs', ['id' => 'modele-titre', 'erreurs' => $erreurs['titre'] ?? []])
                <p class="mt-3 text-xs text-ink-muted dark:text-slate-400">{{ $type->aDesArticles() ? __('modeles.fixed') : __('modeles.fixed_attestation') }}</p>
            </x-ui.card>

            @if ($type->aDesArticles())
                @foreach ($contenu['articles'] ?? [] as $i => $article)
                    <x-ui.card wire:key="article-{{ $type->value }}-{{ $i }}">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <h2 class="text-sm font-semibold tracking-wide text-primary-700 uppercase dark:text-primary-300">{{ __('modeles.article', ['n' => $i + 1]) }}</h2>
                            <div class="flex items-center gap-1">
                                <x-ui.button variant="ghost" size="sm" icon="arrow-up" wire:click="deplacerArticle({{ $i }}, -1)" :disabled="$i === 0"><span class="sr-only">{{ __('modeles.move_up', ['n' => $i + 1]) }}</span></x-ui.button>
                                <x-ui.button variant="ghost" size="sm" icon="arrow-down" wire:click="deplacerArticle({{ $i }}, 1)" :disabled="$loop->last"><span class="sr-only">{{ __('modeles.move_down', ['n' => $i + 1]) }}</span></x-ui.button>
                                <x-ui.button variant="ghost" size="sm" icon="trash" wire:click="supprimerArticle({{ $i }})" wire:confirm="{{ __('modeles.remove_confirm') }}" :disabled="count($contenu['articles']) === 1"><span class="sr-only">{{ __('modeles.remove_article', ['n' => $i + 1]) }}</span></x-ui.button>
                            </div>
                        </div>
                        <x-ui.field :label="__('modeles.fields.article_titre')" for="article-{{ $i }}-titre" required>
                            <x-ui.input id="article-{{ $i }}-titre" wire:model.live.debounce.500ms="contenu.articles.{{ $i }}.titre" maxlength="150" />
                        </x-ui.field>
                        @include('livewire.parametres.partials.erreurs', ['id' => 'article-'.$i.'-titre', 'erreurs' => $erreurs['articles.'.$i.'.titre'] ?? []])
                        @include('livewire.parametres.partials.editeur', [
                            'id' => 'article-'.$i.'-texte',
                            'modele' => 'contenu.articles.'.$i.'.texte',
                            'label' => __('modeles.fields.article_texte', ['n' => $i + 1]),
                            'erreurs' => $erreurs['articles.'.$i.'.texte'] ?? [],
                            'lignes' => 6,
                        ])
                    </x-ui.card>
                @endforeach
                @if (isset($erreurs['articles']))<p class="text-sm text-red-700 dark:text-red-300" role="alert">{{ implode(' ', $erreurs['articles']) }}</p>@endif
                <x-ui.button variant="soft" icon="plus" wire:click="ajouterArticle" class="w-full">{{ __('modeles.add_article') }}</x-ui.button>
            @else
                <x-ui.card>
                    @include('livewire.parametres.partials.editeur', [
                        'id' => 'attestation-texte',
                        'modele' => 'contenu.texte',
                        'label' => __('modeles.fields.texte'),
                        'erreurs' => $erreurs['texte'] ?? [],
                        'lignes' => 12,
                    ])
                </x-ui.card>
            @endif

            {{-- Enregistrement --}}
            <div class="card sticky bottom-3 z-10 flex flex-wrap items-end gap-3 p-4 shadow-lg">
                <x-ui.field class="min-w-56 flex-1" :label="__('modeles.fields.note')" for="modele-note" :hint="__('modeles.fields.note_hint')">
                    <x-ui.input id="modele-note" wire:model="note" maxlength="190" />
                </x-ui.field>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button variant="secondary" wire:click="annuler" :disabled="! $this->modifie">{{ __('modeles.reset') }}</x-ui.button>
                    <x-ui.button icon="check" wire:click="enregistrer" loading="enregistrer">{{ __('modeles.save') }}</x-ui.button>
                </div>
            </div>
        </div>

        {{-- Aperçu et historique --}}
        <div class="min-w-0 space-y-5 2xl:sticky 2xl:top-20 2xl:self-start">
            <x-ui.card :title="__('modeles.preview')">
                @if ($this->contratsApercu->isNotEmpty())
                    <x-slot:actions>
                        <label for="apercu-contrat" class="sr-only">{{ __('modeles.preview_with') }}</label>
                        <x-ui.select id="apercu-contrat" wire:model.live="contratId" class="max-w-64 text-sm">
                            @foreach ($this->contratsApercu as $c)
                                <option value="{{ $c->id }}">{{ $c->client->raison_sociale }} — {{ $c->formule->nom }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-slot:actions>
                @endif
                @if ($html = $this->apercu)
                    <div class="max-h-[75vh] overflow-y-auto rounded-xl border border-slate-200 bg-white px-6 py-6 text-ink sm:px-8 dark:border-white/10" tabindex="0" aria-label="{{ __('modeles.preview') }}"
                        wire:loading.class="opacity-60">
                        {!! $html !!}
                    </div>
                @else
                    <x-ui.empty-state :title="__('modeles.preview_none')" illustration="desk" />
                @endif
            </x-ui.card>

            <x-ui.card :title="__('modeles.history')">
                <x-slot:actions>
                    @if ($version !== 0)
                        <x-ui.button variant="ghost" size="sm" icon="arrow-uturn-left" wire:click="revenirOrigine" wire:confirm="{{ __('modeles.origin_confirm') }}">{{ __('modeles.origin_restore') }}</x-ui.button>
                    @endif
                </x-slot:actions>
                @if ($this->versions->isEmpty())
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('modeles.history_empty') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/6">
                        @foreach ($this->versions as $v)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2.5" wire:key="version-{{ $v->id }}">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold">
                                        {{ __('modeles.version', ['version' => $v->version]) }}
                                        @if ($v->version === $version)<x-ui.badge color="success" class="ml-1">{{ __('modeles.in_force') }}</x-ui.badge>@endif
                                    </p>
                                    <p class="text-xs text-ink-muted dark:text-slate-400">
                                        {{ $v->created_at?->setTimezone(config('app.timezone'))->format('d/m/Y H:i') }}@if ($v->auteur) · {{ __('modeles.by', ['nom' => $v->auteur->name]) }}@endif
                                        @if ($v->note)<span class="block truncate italic">{{ $v->note }}</span>@endif
                                    </p>
                                </div>
                                @if ($v->version !== $version)
                                    <x-ui.button variant="ghost" size="sm" icon="arrows-right-left" wire:click="comparer({{ $v->id }})">{{ __('modeles.compare') }}</x-ui.button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>
    </div>

    {{-- Comparaison avec la version en vigueur --}}
    <x-ui.modal wire:model="showCompare" :title="$this->comparaison ? __('modeles.compare_title', ['version' => $this->comparaison['version']]) : __('modeles.compare')" icon="arrows-right-left" width="max-w-3xl">
        @if ($cmp = $this->comparaison)
            @if ($cmp['identique'])
                <p class="text-sm">{{ __('modeles.identical') }}</p>
            @else
                <p class="mb-3 text-xs text-ink-muted dark:text-slate-400">{{ __('modeles.compare_legend') }}</p>
                <div class="diff-texte max-h-[60vh] overflow-y-auto rounded-xl border border-slate-200 p-4 text-sm leading-relaxed dark:border-white/10">{!! $cmp['html'] !!}</div>
            @endif
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.close') }}</x-ui.button>
            @if ($cmp = $this->comparaison)
                <x-ui.button icon="arrow-uturn-left" wire:click="restaurer({{ $comparerId }})" wire:confirm="{{ __('modeles.restore_confirm', ['version' => $cmp['version']]) }}">{{ __('modeles.restore') }}</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
