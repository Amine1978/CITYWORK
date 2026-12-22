@props(['align' => 'left'])

<td {{ $attributes->merge(['class' => 'px-4 py-3 align-middle text-ink dark:text-slate-200 '.($align === 'right' ? 'text-right tabular' : '')]) }}>{{ $slot }}</td>
