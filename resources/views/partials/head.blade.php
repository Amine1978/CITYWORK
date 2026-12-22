<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ \App\Support\Charte\Charte::principale() }}">
<title>{{ filled($title ?? null) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
@php $logoFavicon = app(\App\Services\Marque::class)->url('logo'); @endphp
<link rel="icon" href="{{ $logoFavicon ?? asset('favicon.svg') }}" @unless ($logoFavicon) type="image/svg+xml" @endunless>
{{-- Thème appliqué avant le rendu pour éviter le flash clair/sombre. --}}
<script>
    (() => {
        const m = localStorage.getItem('citywork.theme') || 'system';
        const dark = m === 'dark' || (m === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- Charte du centre : remplace les couleurs du thème (hors couche Tailwind, donc prioritaire). --}}
@if ($charteCss = \App\Support\Charte\Charte::css())
    <style>{!! $charteCss !!}</style>
@endif
@livewireStyles
