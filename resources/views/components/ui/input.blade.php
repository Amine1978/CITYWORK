@props(['name' => null, 'type' => 'text', 'icon' => null, 'suffix' => null])

@php
    $id = $attributes->get('id', $name);
    $model = $attributes->wire('model')->value() ?: $name;
    $invalid = $model && $errors->has($model);
@endphp

<div class="relative">
    @if ($icon)
        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
            <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-4.5" aria-hidden="true" />
        </div>
    @endif
    <input type="{{ $type }}" id="{{ $id }}" @if ($name) name="{{ $name }}" @endif
        @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->merge(['class' => 'field-input'.($icon ? ' pl-10' : '').($suffix ? ' pr-14' : '')]) }} />
    @if ($suffix)
        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-sm text-ink-muted dark:text-slate-400">{{ $suffix }}</div>
    @endif
</div>
