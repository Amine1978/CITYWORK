<div class="mx-auto max-w-2xl">
    @if ($envoye)
        <x-ui.card>
            <div class="py-6 text-center" role="status">
                <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                    <x-heroicon-o-check class="size-7" aria-hidden="true" />
                </span>
                <h1 class="mt-4 font-display text-2xl font-semibold text-ink dark:text-white">{{ __('prospects.public.merci') }}</h1>
                <p class="mt-2 text-ink-muted dark:text-slate-400">{{ __('prospects.public.merci_text', ['centre' => $centre->nom]) }}</p>
                @if ($centre->telephone)
                    <p class="mt-4 text-sm text-ink-muted dark:text-slate-400">{{ __('prospects.public.urgent', ['tel' => $centre->telephone]) }}</p>
                @endif
            </div>
        </x-ui.card>
    @else
        <div class="mb-6">
            <h1 class="font-display text-3xl font-semibold text-ink dark:text-white">{{ __('prospects.public.title') }}</h1>
            <p class="mt-2 text-ink-muted dark:text-slate-400">{{ __('prospects.public.intro', ['centre' => $centre->nom]) }}</p>
        </div>
        <x-ui.card>
            <form wire:submit="envoyer" class="space-y-5" novalidate>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('prospects.public.fields.nom')" for="dv-nom" error="nom" required>
                        <x-ui.input id="dv-nom" wire:model="nom" autocomplete="name" required />
                    </x-ui.field>
                    <x-ui.field :label="__('prospects.public.fields.societe')" for="dv-societe" error="societe">
                        <x-ui.input id="dv-societe" wire:model="societe" autocomplete="organization" />
                    </x-ui.field>
                    <x-ui.field :label="__('prospects.public.fields.email')" for="dv-email" error="email" required>
                        <x-ui.input type="email" id="dv-email" wire:model="email" autocomplete="email" required />
                    </x-ui.field>
                    <x-ui.field :label="__('prospects.public.fields.telephone')" for="dv-tel" error="telephone" required>
                        <x-ui.input type="tel" id="dv-tel" wire:model="telephone" autocomplete="tel" required />
                    </x-ui.field>
                    <x-ui.field :label="__('prospects.public.fields.formule_id')" for="dv-formule" error="formule_id">
                        <x-ui.select id="dv-formule" wire:model="formule_id">
                            <option value="">{{ __('prospects.public.formule_indifferente') }}</option>
                            @foreach ($this->formules() as $f)
                                <option value="{{ $f->id }}">{{ $f->nom }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                    <x-ui.field :label="__('prospects.public.fields.postes')" for="dv-postes" error="postes">
                        <x-ui.input type="number" min="1" max="500" id="dv-postes" wire:model="postes" />
                    </x-ui.field>
                </div>

                <fieldset class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
                    <legend class="px-1 text-sm font-semibold text-ink dark:text-white">{{ __('prospects.public.visite_legend') }}</legend>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field :label="__('prospects.public.fields.date_visite')" for="dv-date" error="date_visite">
                            <x-ui.input type="date" id="dv-date" wire:model="date_visite" min="{{ today()->toDateString() }}" />
                        </x-ui.field>
                        <x-ui.field :label="__('prospects.public.fields.creneau')" for="dv-creneau" error="creneau">
                            <x-ui.select id="dv-creneau" wire:model="creneau">
                                <option value="">{{ __('prospects.public.creneaux.indifferent') }}</option>
                                <option value="matin">{{ __('prospects.public.creneaux.matin') }}</option>
                                <option value="apres_midi">{{ __('prospects.public.creneaux.apres_midi') }}</option>
                            </x-ui.select>
                        </x-ui.field>
                    </div>
                    <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('prospects.public.visite_hint') }}</p>
                </fieldset>

                <x-ui.field :label="__('prospects.public.fields.demande')" for="dv-demande" error="demande">
                    <x-ui.textarea id="dv-demande" wire:model="demande" rows="4" />
                </x-ui.field>

                {{-- Champ piège pour les robots : masqué aux personnes et aux lecteurs d'écran. --}}
                <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                    <label for="dv-site">Site</label>
                    <input type="text" id="dv-site" wire:model="site" tabindex="-1" autocomplete="off">
                </div>

                <div>
                    <x-ui.checkbox id="dv-consentement" wire:model="consentement" :label="__('prospects.public.consentement', ['centre' => $centre->nom])" />
                    @error('consentement')<p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
                </div>

                <div class="flex justify-end">
                    <x-ui.button type="submit" icon="paper-airplane" loading="envoyer">{{ __('prospects.public.submit') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @endif
</div>
