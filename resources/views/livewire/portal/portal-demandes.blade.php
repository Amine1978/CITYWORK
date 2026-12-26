<div>
    <x-ui.page-header :title="__('demandes.portal.title')" :description="__('demandes.portal.description')" icon="wrench-screwdriver" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="min-w-0 lg:col-span-2">
            <x-ui.card :padding="false">
                @if ($liste->isEmpty())
                    <x-ui.empty-state :title="__('demandes.portal.empty')" :description="__('demandes.portal.empty_hint')" illustration="desk" />
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach ($liste as $d)
                            <li wire:key="pdm-{{ $d->id }}">
                                <a href="{{ route('portal.demandes.show', $d) }}" wire:navigate class="flex flex-wrap items-center gap-3 px-5 py-4 transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                                    <div class="min-w-0 flex-1">
                                        <p class="font-semibold">{{ $d->titre }}</p>
                                        <p class="text-xs text-ink-muted dark:text-slate-400"><span class="font-mono">{{ $d->reference() }}</span> · {{ $d->categorie->nom }} · {{ $d->created_at->setTimezone('Africa/Tunis')->format('d/m/Y') }}
                                            @if ($d->messages_count) · {{ trans_choice('{1} :count message|[2,*] :count messages', $d->messages_count, ['count' => $d->messages_count]) }}@endif</p>
                                    </div>
                                    <x-ui.badge :color="$d->statutColor()" dot>{{ $d->statutLabel() }}</x-ui.badge>
                                    <x-heroicon-m-chevron-right class="size-4 text-ink-muted" aria-hidden="true" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($liste->hasPages())<div class="border-t border-slate-100 px-5 py-3 dark:border-white/5">{{ $liste->links() }}</div>@endif
                @endif
            </x-ui.card>
        </div>

        <div class="min-w-0">
            <x-ui.card :title="__('demandes.portal.nouvelle')">
                <form wire:submit="envoyer" class="space-y-4">
                    <x-ui.field :label="__('demandes.fields.categorie_id')" for="pd-categorie" error="categorie_id" required>
                        <x-ui.select id="pd-categorie" wire:model="categorie_id">
                            <option value="">—</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}">{{ $c->nom }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                    <x-ui.field :label="__('demandes.fields.titre')" for="pd-titre" error="titre" required>
                        <x-ui.input id="pd-titre" wire:model="titre" maxlength="150" :placeholder="__('demandes.placeholders.titre')" />
                    </x-ui.field>
                    <x-ui.field :label="__('demandes.fields.lieu')" for="pd-lieu" error="lieu">
                        <x-ui.input id="pd-lieu" wire:model="lieu" maxlength="120" :placeholder="__('demandes.placeholders.lieu')" />
                    </x-ui.field>
                    <x-ui.field :label="__('demandes.fields.description')" for="pd-description" error="description" required>
                        <x-ui.textarea id="pd-description" wire:model="description" rows="5" maxlength="5000" :placeholder="__('demandes.placeholders.description')" />
                    </x-ui.field>
                    <x-ui.button type="submit" icon="paper-airplane" class="w-full" loading="envoyer">{{ __('demandes.portal.envoyer') }}</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
</div>
