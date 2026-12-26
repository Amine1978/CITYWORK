<div>
    <x-ui.page-header :title="__('courrier.portal.title')" :description="__('courrier.portal.description')" icon="envelope" />
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="min-w-0 lg:col-span-2">
            <x-ui.card :padding="false">
                @if ($courriers->isEmpty())
                    <x-ui.empty-state :title="__('courrier.portal.empty')" illustration="mail" />
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach ($courriers as $m)
                            <li wire:key="pc-{{ $m->id }}" class="flex flex-wrap items-center gap-3 px-5 py-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-200">
                                    <x-dynamic-component :component="'heroicon-o-'.$m->type->icon()" class="size-5" aria-hidden="true" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold">{{ $m->type->label() }}@if ($m->expediteur) <span class="font-normal text-ink-muted dark:text-slate-400">· {{ __('courrier.from', ['expediteur' => $m->expediteur]) }}</span>@endif</p>
                                    <p class="text-xs text-ink-muted dark:text-slate-400">
                                        @date($m->recu_le) ·
                                        {{ $m->statut->label() }}@if ($m->remis_le) @date($m->remis_le)@endif
                                    </p>
                                    @if ($m->fichiers->isNotEmpty())
                                        <div class="mt-1.5 flex flex-wrap gap-2">
                                            @foreach ($m->fichiers as $f)
                                                <a href="{{ route('portal.courrier.fichier', $f) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 rounded-lg bg-primary-50 px-2 py-1 text-xs font-medium text-primary-700 hover:bg-primary-100 dark:bg-primary-400/10 dark:text-primary-200">
                                                    <x-heroicon-m-paper-clip class="size-3.5" aria-hidden="true" />{{ $f->nom_original }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                                <div class="flex items-center gap-2 max-sm:w-full max-sm:pl-13">
                                    @if ($m->estNumerise())
                                        <x-ui.badge color="success" dot>{{ __('courrier.scan.states.fait') }}</x-ui.badge>
                                    @elseif ($m->scanDemande())
                                        <x-ui.badge color="warning" dot>{{ __('courrier.scan.requested') }}</x-ui.badge>
                                    @elseif ($m->estARemettre())
                                        <x-ui.button variant="soft" size="sm" icon="document-magnifying-glass" wire:click="demanderScan({{ $m->id }})"
                                            wire:confirm="{{ $incluse ? __('courrier.scan.included') : __('courrier.scan.price', ['montant' => $prix->format()]) }}">{{ __('courrier.scan.request') }}</x-ui.button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @if ($courriers->hasPages())
                        <div class="border-t border-slate-100 px-5 py-3 dark:border-white/5">{{ $courriers->links() }}</div>
                    @endif
                @endif
            </x-ui.card>
        </div>
        <div class="min-w-0">
            <livewire:courrier.preferences-avis :client="$client" />
        </div>
    </div>
</div>
