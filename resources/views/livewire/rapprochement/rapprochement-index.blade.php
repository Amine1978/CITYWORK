<div>
    <x-ui.page-header :title="__('rapprochement.title')" :description="__('rapprochement.description')" icon="arrows-right-left" />

    <div class="grid gap-6 xl:grid-cols-5">
        {{-- Import --}}
        <div class="min-w-0 xl:col-span-2">
            <x-ui.card :title="__('rapprochement.import.title')" :description="__('rapprochement.import.hint', ['prefixe' => $prefixe])">
                <form wire:submit="importer" class="space-y-5">
                    <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-white/6" role="radiogroup" aria-label="{{ __('rapprochement.import.source') }}">
                        @foreach (['fichier' => 'document-arrow-up', 'collage' => 'clipboard-document'] as $s => $icone)
                            <label @class(['flex cursor-pointer items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition duration-150 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/40',
                                'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $source === $s,
                                'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $source !== $s])>
                                <input type="radio" wire:model.live="source" value="{{ $s }}" class="sr-only">
                                <x-dynamic-component :component="'heroicon-o-'.$icone" class="size-4.5" aria-hidden="true" />
                                {{ __('rapprochement.import.sources.'.$s) }}
                            </label>
                        @endforeach
                    </div>

                    @if ($source === 'fichier')
                        <x-ui.field :label="__('rapprochement.import.file_label')" for="releve-fichier" error="fichier" required :hint="__('rapprochement.import.file_hint')">
                            <label for="releve-fichier" x-data="{ over: false }" x-on:dragover.prevent="over = true" x-on:dragleave="over = false" x-on:drop="over = false"
                                :class="over ? 'border-primary-500 bg-primary-50 dark:bg-primary-400/10' : 'border-slate-300 dark:border-white/15'"
                                class="relative flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed px-4 py-7 text-center transition duration-150 hover:border-primary-400 focus-within:ring-2 focus-within:ring-primary-500/40">
                                <x-heroicon-o-document-arrow-up class="size-8 text-primary-600 dark:text-primary-300" aria-hidden="true" />
                                @if ($fichier)
                                    <span class="text-sm font-semibold text-ink dark:text-white">{{ $fichier->getClientOriginalName() }}</span>
                                    <span class="text-xs text-ink-muted dark:text-slate-400">{{ __('rapprochement.import.change_file') }}</span>
                                @else
                                    <span class="text-sm font-semibold text-ink dark:text-white">{{ __('rapprochement.import.drop') }}</span>
                                    <span class="text-xs text-ink-muted dark:text-slate-400">{{ __('rapprochement.import.formats') }}</span>
                                @endif
                                <span wire:loading wire:target="fichier" class="text-xs font-medium text-primary-700 dark:text-primary-300">{{ __('rapprochement.import.uploading') }}</span>
                                <input id="releve-fichier" type="file" wire:model="fichier" accept=".xlsx,.xls,.csv,.txt" class="absolute inset-0 cursor-pointer opacity-0">
                            </label>
                        </x-ui.field>
                    @else
                        <x-ui.field :label="__('rapprochement.import.paste_label')" for="releve-collage" error="collage" required :hint="__('rapprochement.import.paste_hint')">
                            <x-ui.textarea id="releve-collage" wire:model="collage" rows="8" class="font-mono text-xs" :placeholder="__('rapprochement.import.paste_placeholder')" />
                        </x-ui.field>
                    @endif

                    <x-ui.button type="submit" icon="arrow-up-tray" class="w-full" loading="importer" wire:loading.attr="disabled" wire:target="fichier,importer">{{ __('rapprochement.import.submit') }}</x-ui.button>
                </form>

                <details class="mt-6 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4">
                    <summary class="cursor-pointer font-medium text-ink dark:text-slate-100">{{ __('rapprochement.rules.title') }}</summary>
                    <ul class="mt-3 list-disc space-y-1.5 pl-5 text-ink-muted dark:text-slate-400">
                        @foreach (__('rapprochement.rules.items', ['prefixe' => $prefixe]) as $regle)
                            <li>{{ $regle }}</li>
                        @endforeach
                    </ul>
                </details>
            </x-ui.card>
        </div>

        {{-- Historique --}}
        <div class="min-w-0 xl:col-span-3">
            <x-ui.table :paginator="$this->releves">
                <x-slot:head>
                    <x-ui.th>{{ __('rapprochement.history.statement') }}</x-ui.th>
                    <x-ui.th>{{ __('rapprochement.history.progress') }}</x-ui.th>
                    <x-ui.th align="right">{{ __('rapprochement.history.amount') }}</x-ui.th>
                </x-slot:head>

                @forelse ($this->releves as $r)
                    <tr wire:key="releve-{{ $r->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                        <x-ui.td class="min-w-52">
                            <a href="{{ route('rapprochement.show', $r) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $r->fichier }}</a>
                            <p class="text-xs text-ink-muted dark:text-slate-400">
                                {{ $r->importePar ? __('rapprochement.history.imported', ['date' => \App\Support\Fmt::dateTime($r->created_at), 'nom' => $r->importePar->name]) : __('rapprochement.history.imported_on', ['date' => \App\Support\Fmt::dateTime($r->created_at)]) }}
                            </p>
                            @if ($r->du)
                                <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('rapprochement.period', ['du' => \App\Support\Fmt::date($r->du), 'au' => \App\Support\Fmt::date($r->au)]) }}</p>
                            @endif
                        </x-ui.td>
                        <x-ui.td class="whitespace-nowrap">
                            @if ($r->a_traiter_count > 0)
                                <x-ui.badge color="warning" dot>{{ trans_choice('rapprochement.history.to_process', $r->a_traiter_count, ['count' => $r->a_traiter_count]) }}</x-ui.badge>
                            @else
                                <x-ui.badge color="success" dot>{{ __('rapprochement.history.done') }}</x-ui.badge>
                            @endif
                            <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ __('rapprochement.history.reconciled', ['n' => $r->rapprochees_count, 'total' => $r->lignes_count]) }}</p>
                        </x-ui.td>
                        <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ \App\Support\Money::ofMillimes((int) $r->montant_total)->format() }}</x-ui.td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3">
                            <x-ui.empty-state :title="__('rapprochement.history.empty_title')" :description="__('rapprochement.history.empty_text')" illustration="invoice" />
                        </td>
                    </tr>
                @endforelse
            </x-ui.table>
        </div>
    </div>
</div>
