@php $mobile = $mobile ?? false; @endphp

<div class="flex h-16 shrink-0 items-center justify-between gap-2 px-5">
    <a href="{{ route('home') }}" class="rounded-lg">
        @include('partials.logo', ['class' => 'text-white', 'hideable' => ! $mobile, 'fond' => 'sombre'])
    </a>
    @if ($mobile)
        <button type="button" class="rounded-lg p-1.5 text-primary-100 hover:bg-white/10" x-on:click="$store.sidebar.mobileOpen = false">
            <span class="sr-only">{{ __('ui.close_menu') }}</span><x-heroicon-o-x-mark class="size-5" aria-hidden="true" />
        </button>
    @endif
</div>

<nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4" aria-label="{{ __('nav.main') }}">
    @foreach ($menu as $group)
        <div>
            <p class="mb-1.5 px-3 text-[0.7rem] font-semibold tracking-[0.12em] text-primary-200/70 uppercase"
                @unless ($mobile) x-show="! $store.sidebar.collapsed" @endunless>{{ $group['section'] }}</p>
            <ul class="space-y-0.5">
                @foreach ($group['items'] as $item)
                    @php $current = request()->routeIs($item['active']); @endphp
                    <li>
                        <a href="{{ route($item['route']) }}" wire:navigate class="nav-link" @if ($current) aria-current="page" @endif
                            @unless ($mobile) :class="$store.sidebar.collapsed && 'justify-center px-0'" :title="$store.sidebar.collapsed ? @js($item['label']) : null" @endunless>
                            <x-dynamic-component :component="'heroicon-o-'.$item['icon']" class="size-5 shrink-0" aria-hidden="true" />
                            <span @unless ($mobile) x-show="! $store.sidebar.collapsed" @endunless class="truncate">{{ $item['label'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>

@unless ($mobile)
    <div class="border-t border-white/10 p-3">
        <button type="button" x-on:click="$store.sidebar.toggle()" class="nav-link w-full" :class="$store.sidebar.collapsed && 'justify-center px-0'"
            :aria-label="$store.sidebar.collapsed ? @js(__('ui.expand_sidebar')) : @js(__('ui.collapse_sidebar'))">
            <x-heroicon-o-chevron-double-left class="size-5 shrink-0 transition-transform duration-200" ::class="$store.sidebar.collapsed && 'rotate-180'" aria-hidden="true" />
            <span x-show="! $store.sidebar.collapsed">{{ __('ui.collapse_sidebar') }}</span>
        </button>
    </div>
@endunless
