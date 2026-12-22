@props(['name' => null, 'rows' => 4])

@php
    $id = $attributes->get('id', $name);
    $model = $attributes->wire('model')->value() ?: $name;
    $invalid = $model && $errors->has($model);
@endphp

<textarea id="{{ $id }}" rows="{{ $rows }}" @if ($name) name="{{ $name }}" @endif
    @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
    {{ $attributes->merge(['class' => 'field-input']) }}>{{ $slot }}</textarea>
