{{-- Tableau de données : barre d'outils (recherche, filtres, export), en-tête, lignes et pagination. `blocs` : sur téléphone, chaque ligne devient un bloc. --}}
@props(['paginator' => null, 'blocs' => false])

<div {{ $attributes->merge(['class' => 'card overflow-hidden']) }}>
    @isset($toolbar)
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-4 py-3 dark:border-white/6">{{ $toolbar }}</div>
    @endisset
    <div class="relative overflow-x-auto">
        <table @class(['min-w-full text-sm', 'table-blocs' => $blocs])>
            <thead class="bg-slate-50/80 text-left text-xs font-semibold tracking-wide text-ink-muted uppercase dark:bg-white/3 dark:text-slate-400">
                <tr>{{ $head }}</tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                {{ $slot }}
            </tbody>
        </table>
    </div>
    @if ($paginator && $paginator->hasPages())
        <div class="border-t border-slate-100 px-4 py-3 dark:border-white/6">{{ $paginator->links() }}</div>
    @endif
</div>
