{{-- Petites illustrations SVG pour les états vides (bureau, courrier, facture, recherche). --}}
@props(['name' => 'desk'])

<svg {{ $attributes->merge(['viewBox' => '0 0 200 140', 'fill' => 'none', 'aria-hidden' => 'true']) }} xmlns="http://www.w3.org/2000/svg">
    <ellipse cx="100" cy="128" rx="78" ry="8" class="fill-slate-200/80 dark:fill-white/5" />
    @switch($name)
        @case('mail')
            <rect x="46" y="40" width="108" height="72" rx="10" class="fill-white stroke-night-700 dark:fill-[#18303a] dark:stroke-night-300" stroke-width="3" />
            <path d="M50 46l50 36 50-36" class="stroke-night-700 dark:stroke-night-300" stroke-width="3" stroke-linejoin="round" />
            <circle cx="148" cy="40" r="14" style="fill: var(--color-accent-400)" />
            <path d="M143 40h10M148 35v10" stroke="#16252B" stroke-width="3" stroke-linecap="round" />
            @break
        @case('invoice')
            <rect x="62" y="18" width="76" height="98" rx="8" class="fill-white stroke-night-700 dark:fill-[#18303a] dark:stroke-night-300" stroke-width="3" />
            <path d="M76 40h48M76 54h48M76 68h30" class="stroke-slate-300 dark:stroke-white/20" stroke-width="4" stroke-linecap="round" />
            <rect x="76" y="84" width="48" height="16" rx="5" style="fill: var(--color-primary-600)" />
            <circle cx="140" cy="102" r="16" style="fill: var(--color-accent-400)" />
            <path d="M133 102l5 5 9-10" stroke="#16252B" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
            @break
        @case('search')
            <circle cx="90" cy="64" r="32" class="fill-white stroke-night-700 dark:fill-[#18303a] dark:stroke-night-300" stroke-width="4" />
            <path d="M113 87l24 24" class="stroke-night-700 dark:stroke-night-300" stroke-width="8" stroke-linecap="round" />
            <path d="M76 58a16 16 0 0 1 16-12" style="stroke: var(--color-primary-600)" stroke-width="4" stroke-linecap="round" />
            <circle cx="140" cy="36" r="6" style="fill: var(--color-accent-400)" />
            @break
        @default
            {{-- Bureau de coworking avec plante et lampe. --}}
            <rect x="34" y="78" width="132" height="8" rx="4" class="fill-night-700 dark:fill-night-300" />
            <path d="M46 86v38M154 86v38" class="stroke-night-700 dark:stroke-night-300" stroke-width="5" stroke-linecap="round" />
            <rect x="70" y="40" width="60" height="38" rx="5" class="fill-white stroke-night-700 dark:fill-[#18303a] dark:stroke-night-300" stroke-width="3" />
            <rect x="78" y="48" width="44" height="22" rx="3" style="fill: var(--color-primary-600)" fill-opacity=".18" />
            <path d="M84 63l8-7 7 5 10-9" style="stroke: var(--color-primary-600)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
            <rect x="140" y="62" width="14" height="16" rx="3" style="fill: var(--color-accent-400)" />
            <path d="M147 62c-6-10-12-14-16-14 2 6 6 11 16 14zM147 62c4-12 9-17 14-18-1 7-5 13-14 18z" style="fill: var(--color-primary-600)" />
            <path d="M52 78V52l14-8" class="stroke-night-700 dark:stroke-night-300" stroke-width="3" stroke-linecap="round" />
            <path d="M60 40l14 6-6 8z" style="fill: var(--color-accent-400)" />
    @endswitch
</svg>
