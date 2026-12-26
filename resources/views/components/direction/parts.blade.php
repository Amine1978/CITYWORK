{{-- Répartition : une barre horizontale par ligne, montant et part affichés en clair. --}}
@props(['lignes', 'nom' => 'libelle', 'lien' => false])
@php $max = max([0.1, ...array_column($lignes, 'part')]); @endphp

<ul {{ $attributes->merge(['class' => 'space-y-3.5']) }}>
    @foreach ($lignes as $l)
        <li>
            <div class="flex items-baseline justify-between gap-3 text-sm">
                @if ($lien && isset($l['id']))
                    <a href="{{ route('clients.show', $l['id']) }}" wire:navigate class="min-w-0 truncate font-medium text-ink hover:text-primary-700 dark:text-slate-200 dark:hover:text-primary-300">{{ $l[$nom] }}</a>
                @else
                    <span class="min-w-0 truncate font-medium text-ink dark:text-slate-200">{{ $l[$nom] }}</span>
                @endif
                <span class="shrink-0 whitespace-nowrap text-ink-muted tabular dark:text-slate-400"><span class="font-semibold text-ink dark:text-white">{{ $l['montant']->format() }}</span> · {{ str_replace('.', ',', (string) $l['part']) }} %</span>
            </div>
            <div class="mt-1.5 h-2 rounded-full bg-slate-100 dark:bg-white/8" aria-hidden="true">
                <div class="h-2 rounded-full bg-primary-600 dark:bg-primary-400" style="width: {{ max(0, min(100, round($l['part'] * 100 / $max, 1))) }}%"></div>
            </div>
        </li>
    @endforeach
</ul>
