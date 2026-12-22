{{-- En-tête de colonne, triable si `sort` est fourni (Livewire : sortBy / sortField / sortDirection). --}}
@props(['sort' => null, 'field' => null, 'direction' => 'asc', 'align' => 'left'])

<th scope="col" @if ($sort) aria-sort="{{ $field === $sort ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif
    {{ $attributes->merge(['class' => 'px-4 py-3 whitespace-nowrap '.($align === 'right' ? 'text-right' : 'text-left')]) }}>
    @if ($sort)
        <button type="button" wire:click="sortBy('{{ $sort }}')" class="group inline-flex items-center gap-1 uppercase hover:text-ink dark:hover:text-white">
            {{ $slot }}
            <span class="{{ $field === $sort ? 'text-primary-600 dark:text-primary-300' : 'text-slate-300 group-hover:text-slate-400 dark:text-slate-600' }}">
                @if ($field === $sort && $direction === 'desc')
                    <x-heroicon-m-chevron-down class="size-4" aria-hidden="true" />
                @else
                    <x-heroicon-m-chevron-up class="size-4" aria-hidden="true" />
                @endif
            </span>
        </button>
    @else
        {{ $slot }}
    @endif
</th>
