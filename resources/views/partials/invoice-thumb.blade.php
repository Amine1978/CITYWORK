{{-- Vignette schématique d'un modèle de facture. --}}
<span class="block h-16 w-12 shrink-0 overflow-hidden rounded-md border border-slate-200 bg-white p-1.5 shadow-xs" aria-hidden="true">
    @switch($modele)
        @case('moderne')
            <span class="block h-2.5 rounded-sm bg-primary-600"></span>
            <span class="mt-1 block h-1 w-6 rounded-full bg-slate-200"></span>
            <span class="mt-1.5 block h-1.5 rounded-sm bg-primary-100"></span>
            @break
        @case('sobre')
            <span class="block h-1 w-7 rounded-full bg-slate-800"></span>
            <span class="mt-0.5 block h-px bg-slate-800"></span>
            <span class="mt-1.5 block h-1 w-6 rounded-full bg-slate-200"></span>
            <span class="mt-1.5 block h-px bg-slate-500"></span>
            @break
        @default
            <span class="block h-1.5 w-7 rounded-full bg-night-700"></span>
            <span class="mt-0.5 block h-0.5 bg-night-700"></span>
            <span class="mt-1.5 block h-1 w-6 rounded-full bg-slate-200"></span>
            <span class="mt-1.5 block h-1.5 rounded-sm bg-night-700"></span>
    @endswitch
    <span class="mt-1 block h-0.5 rounded-full bg-slate-200"></span>
    <span class="mt-0.5 block h-0.5 rounded-full bg-slate-200"></span>
    <span class="mt-0.5 block h-0.5 w-5 rounded-full bg-slate-200"></span>
</span>
