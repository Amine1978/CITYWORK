{{--
    Logo du centre. Paramètres : $fond = 'sombre' (menu, panneau de marque) ou 'auto'
    (suit le mode clair/sombre), $class (couleur du texte du logo provisoire), $hideable (menu repliable).
    Sans logo téléversé : logo provisoire CITYWORK.
--}}
@php
    $marque = app(\App\Services\Marque::class);
    $logo = $marque->url('logo');
    $logoSombre = $marque->url('logo_sombre');
    $fond ??= 'auto';
    $nom = \App\Models\Centre::current()->nom;
    $replie = isset($hideable) && $hideable;
    $hauteur = ($grand ?? false) ? 'h-20 max-w-[240px]' : 'h-11 max-w-[180px]';
    $taille = $replie ? "\$store.sidebar.collapsed ? 'h-8 max-w-10' : 'h-10 max-w-[180px]'" : null;
    $tailleCartouche = $replie ? "\$store.sidebar.collapsed ? 'h-7 max-w-9' : 'h-11 max-w-[170px]'" : null;
@endphp
@if ($logo)
    @php
        $cartouche = fn (string $classes) => '<span class="rounded-xl bg-white px-2 py-1.5 '.($classes !== '' ? $classes : 'inline-flex').'"><img src="'.e($logo).'" alt="'.e(__('charte.logo_alt', ['centre' => $nom])).'" class="w-auto object-contain '.($tailleCartouche ? '' : $hauteur).'"'.($tailleCartouche ? ' :class="'.e($tailleCartouche).'"' : '').'></span>';
        $image = fn (string $src, string $classes) => '<img src="'.e($src).'" alt="'.e(__('charte.logo_alt', ['centre' => $nom])).'" class="w-auto object-contain '.($taille ? '' : $hauteur.' ').$classes.'"'.($taille ? ' :class="'.e($taille).'"' : '').'>';
    @endphp
    <span class="flex items-center">
        @if ($fond === 'sombre')
            {!! $logoSombre ? $image($logoSombre, '') : $cartouche('') !!}
        @else
            {!! $image($logo, 'dark:hidden') !!}
            {!! $logoSombre ? $image($logoSombre, 'hidden dark:block') : $cartouche('hidden dark:inline-flex') !!}
        @endif
    </span>
@else
<span class="flex items-center gap-2.5">
    <svg viewBox="0 0 32 32" class="size-8 shrink-0" aria-hidden="true">
        <rect width="32" height="32" rx="9" style="fill: var(--color-accent-400)" />
        <path d="M9 22V12.5L16 8l7 4.5V22" fill="none" stroke="#16252B" stroke-width="2.4" stroke-linejoin="round" />
        <rect x="13.5" y="15" width="5" height="7" rx="1" fill="#16252B" />
    </svg>
    <span class="font-display text-[1.3rem] font-bold tracking-tight {{ $class ?? '' }}" @isset($hideable) x-show="! $store.sidebar.collapsed" @endisset>{{ $nom }}</span>
</span>
@endif
