@props(['title' => null, 'description' => null, 'padding' => true])

<section {{ $attributes->merge(['class' => 'card']) }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-white/6">
            <div>
                @if ($title)
                    <h2 class="text-base font-semibold text-ink dark:text-white">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="mt-0.5 text-sm text-ink-muted dark:text-slate-400">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif
    <div @class(['p-5' => $padding])>
        {{ $slot }}
    </div>
    @isset($footer)
        <footer class="flex flex-wrap items-center justify-end gap-2 rounded-b-[var(--radius-card)] border-t border-slate-100 bg-slate-50/60 px-5 py-3 dark:border-white/6 dark:bg-white/2">
            {{ $footer }}
        </footer>
    @endisset
</section>
