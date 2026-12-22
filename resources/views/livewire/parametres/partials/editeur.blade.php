{{--
    Zone de texte d'un modèle avec barre d'outils (gras, italique, liste, champ, condition).
    $id, $modele (propriété Livewire), $label, $erreurs, $lignes.
--}}
<div class="mt-4" x-data="editeurModele(@js($id))">
    <div class="mb-1.5 flex flex-wrap items-end justify-between gap-2">
        <label for="{{ $id }}" class="block text-sm font-medium text-ink dark:text-slate-200">{{ $label }}<span class="text-red-600 dark:text-red-400" aria-hidden="true"> *</span></label>
        <div class="flex flex-wrap items-center gap-1" role="toolbar" aria-label="{{ __('modeles.toolbar.label') }}" aria-controls="{{ $id }}">
            <button type="button" class="editeur-bouton font-bold" x-on:click="envelopper('**', '**')" title="{{ __('modeles.toolbar.bold') }}" aria-label="{{ __('modeles.toolbar.bold') }}">G</button>
            <button type="button" class="editeur-bouton italic" x-on:click="envelopper('*', '*')" title="{{ __('modeles.toolbar.italic') }}" aria-label="{{ __('modeles.toolbar.italic') }}">I</button>
            <button type="button" class="editeur-bouton" x-on:click="liste()" title="{{ __('modeles.toolbar.list') }}" aria-label="{{ __('modeles.toolbar.list') }}"><x-heroicon-m-list-bullet class="size-4" aria-hidden="true" /></button>
            <label class="sr-only" for="{{ $id }}-champ">{{ __('modeles.toolbar.field') }}</label>
            <select id="{{ $id }}-champ" class="editeur-select" x-on:change="inserer('{' + $event.target.value + '}'); $event.target.selectedIndex = 0">
                <option value="">{{ __('modeles.toolbar.field') }}…</option>
                @foreach ($champs as $champ)
                    <option value="{{ $champ }}">{{ '{'.$champ.'}' }} — {{ __('modeles.champs.'.$champ) }}</option>
                @endforeach
            </select>
            <label class="sr-only" for="{{ $id }}-condition">{{ __('modeles.toolbar.condition') }}</label>
            <select id="{{ $id }}-condition" class="editeur-select" title="{{ __('modeles.toolbar.condition_hint') }}" x-on:change="condition($event.target.value); $event.target.selectedIndex = 0">
                <option value="">{{ __('modeles.toolbar.condition') }}</option>
                @foreach ($champs as $champ)
                    <option value="{{ $champ }}">[si {{ $champ }}]</option>
                @endforeach
            </select>
        </div>
    </div>
    <x-ui.textarea id="{{ $id }}" x-ref="zone" wire:model.live.debounce.500ms="{{ $modele }}" rows="{{ $lignes }}" class="font-mono text-[13px] leading-relaxed"
        aria-describedby="{{ $id }}-aide {{ ! empty($erreurs) ? $id.'-erreurs' : '' }}" :aria-invalid="! empty($erreurs) ? 'true' : null" spellcheck="true" lang="fr" />
    <details id="{{ $id }}-aide" class="mt-1 text-xs text-ink-muted dark:text-slate-400">
        <summary class="cursor-pointer select-none">{{ __('modeles.syntax.title') }}</summary>
        <ul class="mt-1 list-disc space-y-0.5 pl-5">
            <li>{{ __('modeles.syntax.field') }}</li>
            <li>{{ __('modeles.syntax.condition') }}</li>
            <li>{{ __('modeles.syntax.format') }}</li>
        </ul>
    </details>
    @include('livewire.parametres.partials.erreurs', ['id' => $id, 'erreurs' => $erreurs])
</div>
