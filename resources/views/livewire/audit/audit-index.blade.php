<div>
    <x-ui.page-header :title="__('audit.title')" :description="__('audit.description')" icon="finger-print" />

    <x-ui.table :paginator="$this->activites">
        <x-slot:toolbar>
            <div class="w-full sm:w-56">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('audit.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="journal" :aria-label="__('audit.columns.journal')">
                    <option value="">{{ __('audit.all_logs') }}</option>
                    @foreach ($this->journaux as $j)
                        <option value="{{ $j }}">{{ __('audit.logs.'.$j) === 'audit.logs.'.$j ? ucfirst($j) : __('audit.logs.'.$j) }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-48">
                <x-ui.select wire:model.live="auteur" :aria-label="__('audit.columns.auteur')">
                    <option value="">{{ __('audit.all_users') }}</option>
                    <option value="systeme">{{ __('audit.system') }}</option>
                    @foreach ($this->auteurs as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="flex w-full items-center gap-2 sm:w-auto">
                <x-ui.input type="date" wire:model.live="du" :aria-label="__('audit.from')" class="sm:w-40" />
                <span class="text-ink-muted" aria-hidden="true">–</span>
                <x-ui.input type="date" wire:model.live="au" :aria-label="__('audit.to')" class="sm:w-40" />
            </div>
            @if ($search !== '' || $journal !== '' || $auteur !== '' || $du !== '' || $au !== '')
                <x-ui.button variant="ghost" size="sm" icon="x-mark" wire:click="reinitialiser">{{ __('audit.reset') }}</x-ui.button>
            @endif
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th>{{ __('audit.columns.date') }}</x-ui.th>
            <x-ui.th>{{ __('audit.columns.auteur') }}</x-ui.th>
            <x-ui.th>{{ __('audit.columns.action') }}</x-ui.th>
            <x-ui.th class="hidden lg:table-cell">{{ __('audit.columns.objet') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->activites as $a)
            <tr wire:key="act-{{ $a->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="whitespace-nowrap tabular">{{ \App\Support\Fmt::dateTime(\Carbon\CarbonImmutable::instance($a->created_at)) }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap">{{ $a->causer?->name ?? __('audit.system') }}</x-ui.td>
                <x-ui.td class="min-w-56">
                    <p>{{ \App\Livewire\Audit\AuditIndex::libelle($a) }}</p>
                    <div class="mt-1 flex flex-wrap gap-1">
                        <x-ui.badge color="neutral">{{ __('audit.logs.'.$a->log_name) === 'audit.logs.'.$a->log_name ? ucfirst((string) $a->log_name) : __('audit.logs.'.$a->log_name) }}</x-ui.badge>
                        @if ($a->event && $a->event !== $a->description)<x-ui.badge :color="['created' => 'success', 'updated' => 'info', 'deleted' => 'danger'][$a->event] ?? 'neutral'">{{ __('audit.events.'.$a->event) }}</x-ui.badge>@endif
                    </div>
                </x-ui.td>
                <x-ui.td class="hidden max-w-64 truncate lg:table-cell">
                    @if ($a->subject_type)
                        {{ __('audit.subjects.'.class_basename($a->subject_type)) === 'audit.subjects.'.class_basename($a->subject_type) ? class_basename($a->subject_type) : __('audit.subjects.'.class_basename($a->subject_type)) }}
                        <span class="text-ink-muted dark:text-slate-400">{{ $a->subject?->numero ?? $a->subject?->raison_sociale ?? $a->subject?->name ?? $a->subject?->intitule ?? $a->subject?->nom ?? '#'.$a->subject_id }}</span>
                    @else — @endif
                </x-ui.td>
                <x-ui.td align="right">
                    <x-ui.button variant="ghost" size="sm" icon="eye" wire:click="voir({{ $a->id }})" :title="__('audit.details')"><span class="sr-only">{{ __('audit.details') }}</span></x-ui.button>
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="5"><x-ui.empty-state :title="__('audit.empty')" illustration="search" /></td></tr>
        @endforelse
    </x-ui.table>

    <x-ui.modal wire:model="showDetail" :title="__('audit.details')" icon="finger-print" width="max-w-2xl">
        @if ($a = $this->detail)
            <dl class="mb-4 grid gap-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-2 dark:bg-white/4">
                <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('audit.columns.date') }}</dt><dd>{{ \App\Support\Fmt::dateTime(\Carbon\CarbonImmutable::instance($a->created_at)) }}</dd></div>
                <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('audit.columns.auteur') }}</dt><dd>{{ $a->causer?->name ?? __('audit.system') }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('audit.columns.action') }}</dt><dd>{{ \App\Livewire\Audit\AuditIndex::libelle($a) }}</dd></div>
            </dl>
            @php $changements = \App\Livewire\Audit\AuditIndex::changements($a); @endphp
            @if ($changements)
                <div class="overflow-x-auto rounded-xl ring-1 ring-slate-200 dark:ring-white/10">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold tracking-wide text-ink-muted uppercase dark:bg-white/4 dark:text-slate-400">
                            <tr><th class="px-3 py-2">{{ __('audit.field') }}</th><th class="px-3 py-2">{{ __('audit.before') }}</th><th class="px-3 py-2">{{ __('audit.after') }}</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                            @foreach ($changements as [$champ, $avant, $apres])
                                <tr>
                                    <td class="px-3 py-2 font-mono text-xs">{{ $champ }}</td>
                                    <td class="px-3 py-2 break-all text-red-700 dark:text-red-300">{{ $avant ?? '—' }}</td>
                                    <td class="px-3 py-2 break-all text-emerald-700 dark:text-emerald-300">{{ $apres ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('audit.no_detail') }}</p>
            @endif
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.close') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
