@props(['actif', 'erreurs' => [], 'local' => false])
@php
    $user = auth()->user();
    $onglets = [];
    if ($user->can('update', \App\Models\Centre::current())) {
        foreach (\App\Livewire\Centre\EditCentre::ONGLETS as $cle => $icone) {
            $onglets[] = ['cle' => $cle, 'icone' => $icone, 'url' => route('parametres', $cle === 'centre' ? [] : ['onglet' => $cle]), 'local' => $local];
        }
    }
    foreach ([
        'charte' => ['swatch', 'charte.edit', \App\Enums\Permission::CharteGerer],
        'modeles' => ['document-text', 'modeles.edit', \App\Enums\Permission::ModelesGerer],
        'comptabilite' => ['calculator', 'comptabilite.export', \App\Enums\Permission::ComptabiliteExporter],
        'sauvegardes' => ['server-stack', 'sauvegardes.index', \App\Enums\Permission::SauvegardesGerer],
    ] as $cle => [$icone, $route, $permission]) {
        if ($user->can($permission->value)) {
            $onglets[] = ['cle' => $cle, 'icone' => $icone, 'url' => route($route, $cle === 'comptabilite' ? ['reglages' => 1] : []), 'local' => false];
        }
    }
@endphp
<nav aria-label="{{ __('parametres.title') }}" class="-mx-1 mb-6 overflow-x-auto pb-1">
    <ul class="flex min-w-max gap-1 rounded-2xl bg-white p-1 shadow-sm ring-1 ring-slate-200/70 dark:bg-white/4 dark:ring-white/10">
        @foreach ($onglets as $o)
            <li>
                <a href="{{ $o['url'] }}" @if ($o['local']) wire:click.prevent="$set('onglet', '{{ $o['cle'] }}')" @else wire:navigate @endif @if ($actif === $o['cle']) aria-current="page" @endif
                    @class([
                        'inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-medium transition duration-150',
                        'bg-primary-600 text-white shadow-sm' => $actif === $o['cle'],
                        'text-ink-muted hover:bg-slate-100 hover:text-ink dark:text-slate-300 dark:hover:bg-white/8 dark:hover:text-white' => $actif !== $o['cle'],
                    ])>
                    <x-dynamic-component :component="'heroicon-o-'.$o['icone']" class="size-4.5" aria-hidden="true" />
                    {{ __('parametres.tabs.'.$o['cle']) }}
                    @if (in_array($o['cle'], $erreurs, true))
                        <span class="size-2 rounded-full bg-red-500" aria-label="{{ __('parametres.tab_errors') }}"></span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
</nav>
