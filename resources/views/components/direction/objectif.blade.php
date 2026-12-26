{{-- Avancement vers un objectif. $valeur et $cible : nombres (même unité) ; $texte : « réalisé sur objectif ». --}}
@props(['label', 'valeur', 'cible', 'texte'])
@php
    $taux = $cible > 0 ? (int) floor($valeur * 100 / $cible) : null;
    $atteint = $taux !== null && $taux >= 100;
@endphp

<div>
    <div class="flex items-baseline justify-between gap-3 text-sm">
        <span class="font-medium text-ink dark:text-slate-200">{{ $label }}</span>
        @if ($taux !== null)
            <span class="inline-flex items-center gap-1 font-semibold tabular {{ $atteint ? 'text-emerald-700 dark:text-emerald-300' : 'text-ink dark:text-white' }}">
                @if ($atteint)<x-heroicon-m-check-circle class="size-4" aria-hidden="true" />@endif{{ $taux }} %
            </span>
        @endif
    </div>
    @if ($taux !== null)
        <div class="mt-1.5 h-2 rounded-full bg-slate-100 dark:bg-white/8" role="progressbar" aria-valuenow="{{ max(0, min(100, $taux)) }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $label }}">
            <div class="h-2 rounded-full {{ $atteint ? 'bg-emerald-600' : 'bg-primary-600 dark:bg-primary-400' }}" style="width: {{ max(0, min(100, $taux)) }}%"></div>
        </div>
    @endif
    <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ $texte }}</p>
</div>
