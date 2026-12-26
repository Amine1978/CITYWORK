{{-- Onglets du module Dépenses. --}}
@php $onglets = ['index' => 'shopping-cart', 'recurrentes' => 'arrow-path', 'fournisseurs' => 'building-storefront', 'budgets' => 'chart-pie', 'retenues' => 'receipt-percent', 'tej' => 'cloud-arrow-up']; @endphp
<nav aria-label="{{ __('depenses.title') }}" class="-mx-1 mb-6 overflow-x-auto pb-1">
    <ul class="flex w-max gap-1 rounded-2xl bg-white p-1 shadow-sm ring-1 ring-slate-200/70 dark:bg-white/4 dark:ring-white/10">
        @foreach ($onglets as $cle => $icone)
            @php $actif = request()->routeIs('depenses.'.$cle); @endphp
            <li><a href="{{ route('depenses.'.$cle) }}" wire:navigate @if ($actif) aria-current="page" @endif @class([
                'inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-medium whitespace-nowrap transition duration-150',
                'bg-primary-600 text-white shadow-sm' => $actif,
                'text-ink-muted hover:bg-slate-100 hover:text-ink dark:text-slate-300 dark:hover:bg-white/8 dark:hover:text-white' => ! $actif,
            ])><x-dynamic-component :component="'heroicon-o-'.$icone" class="size-4.5" aria-hidden="true" />{{ __('depenses.tabs.'.$cle) }}</a></li>
        @endforeach
    </ul>
</nav>
