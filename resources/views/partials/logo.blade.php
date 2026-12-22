{{-- Logo texte CITYWORK (en attendant la charte définitive). --}}
<span class="flex items-center gap-2.5">
    <svg viewBox="0 0 32 32" class="size-8 shrink-0" aria-hidden="true">
        <rect width="32" height="32" rx="9" fill="#F5A524" />
        <path d="M9 22V12.5L16 8l7 4.5V22" fill="none" stroke="#16252B" stroke-width="2.4" stroke-linejoin="round" />
        <rect x="13.5" y="15" width="5" height="7" rx="1" fill="#16252B" />
    </svg>
    <span class="font-display text-[1.3rem] font-bold tracking-tight {{ $class ?? '' }}" @isset($hideable) x-show="! $store.sidebar.collapsed" @endisset>CITYWORK</span>
</span>
