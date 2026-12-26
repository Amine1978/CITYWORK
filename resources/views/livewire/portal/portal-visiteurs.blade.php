<div>
    <x-ui.page-header :title="__('visiteurs.portal.title')" :description="__('visiteurs.portal.description')" icon="identification" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-ui.card :title="__('visiteurs.portal.a_venir')" :padding="false">
                @if ($aVenir->isEmpty())
                    <x-ui.empty-state :title="__('visiteurs.portal.aucun_a_venir')" illustration="desk" />
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach ($aVenir as $v)
                            <li wire:key="pv-{{ $v->id }}" class="flex flex-wrap items-center gap-3 px-5 py-4">
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold">{{ $v->nom }}@if ($v->societe) <span class="font-normal text-ink-muted dark:text-slate-400">· {{ $v->societe }}</span>@endif</p>
                                    <p class="text-xs text-ink-muted dark:text-slate-400">
                                        {{ $v->statut === 'present' ? __('visiteurs.fields.arrive_le').' '.$v->arrive_le?->format('d/m/Y H:i') : $v->attendu_le?->format('d/m/Y à H:i') }}@if ($v->motif) · {{ $v->motif }}@endif
                                    </p>
                                </div>
                                <x-ui.badge :color="$v->statutColor()" dot>{{ $v->statutLabel() }}</x-ui.badge>
                                @if ($v->statut === 'annonce')
                                    <x-ui.button variant="ghost" size="sm" icon="x-mark" wire:click="annuler({{ $v->id }})" wire:confirm="{{ __('visiteurs.portal.annuler_confirm', ['nom' => $v->nom]) }}">{{ __('visiteurs.actions.annuler') }}</x-ui.button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('visiteurs.portal.passes')" :padding="false">
                @if ($passes->isEmpty())
                    <x-ui.empty-state :title="__('visiteurs.portal.aucun_passe')" illustration="desk" />
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach ($passes as $v)
                            <li wire:key="pvp-{{ $v->id }}" class="flex flex-wrap items-center gap-3 px-5 py-3">
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium">{{ $v->nom }}@if ($v->societe) <span class="text-ink-muted dark:text-slate-400">· {{ $v->societe }}</span>@endif</p>
                                    <p class="text-xs text-ink-muted tabular dark:text-slate-400">
                                        @if ($v->arrive_le){{ $v->arrive_le->format('d/m/Y') }} · {{ $v->arrive_le->format('H:i') }}@if ($v->parti_le) – {{ $v->parti_le->format('H:i') }}@endif @else{{ $v->attendu_le?->format('d/m/Y H:i') }}@endif
                                    </p>
                                </div>
                                <x-ui.badge :color="$v->statutColor()">{{ $v->statutLabel() }}</x-ui.badge>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>

        <div class="min-w-0">
            <x-ui.card :title="__('visiteurs.portal.annoncer')">
                <form wire:submit="annoncer" class="space-y-4">
                    <x-ui.field :label="__('visiteurs.fields.nom')" for="pv-nom" error="nom" required>
                        <x-ui.input id="pv-nom" wire:model="nom" maxlength="120" autocomplete="off" />
                    </x-ui.field>
                    <x-ui.field :label="__('visiteurs.fields.societe')" for="pv-societe" error="societe">
                        <x-ui.input id="pv-societe" wire:model="societe" maxlength="120" autocomplete="off" />
                    </x-ui.field>
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.field :label="__('visiteurs.fields.attendu_le')" for="pv-date" error="date" required>
                            <x-ui.input id="pv-date" type="date" wire:model="date" :min="today()->toDateString()" />
                        </x-ui.field>
                        <x-ui.field :label="__('visiteurs.fields.heure')" for="pv-heure" error="heure" required>
                            <x-ui.input id="pv-heure" type="time" wire:model="heure" step="300" />
                        </x-ui.field>
                    </div>
                    <x-ui.field :label="__('visiteurs.fields.telephone')" for="pv-tel" error="telephone">
                        <x-ui.input id="pv-tel" type="tel" wire:model="telephone" maxlength="30" autocomplete="off" />
                    </x-ui.field>
                    <x-ui.field :label="__('visiteurs.fields.motif')" for="pv-motif" error="motif">
                        <x-ui.input id="pv-motif" wire:model="motif" maxlength="200" :placeholder="__('visiteurs.placeholders.motif')" />
                    </x-ui.field>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('visiteurs.portal.confidentialite', ['mois' => $conservation]) }}</p>
                    <x-ui.button type="submit" icon="paper-airplane" class="w-full" loading="annoncer">{{ __('visiteurs.portal.annoncer_button') }}</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
</div>
