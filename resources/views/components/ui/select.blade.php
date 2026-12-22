@props(['name' => null, 'placeholder' => null])

@php
    $id = $attributes->get('id', $name);
    $model = $attributes->wire('model')->value() ?: $name;
    $invalid = $model && $errors->has($model);
@endphp

<select id="{{ $id }}" @if ($name) name="{{ $name }}" @endif
    @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
    {{ $attributes->merge(['class' => 'field-input pr-10']) }}>
    @if ($placeholder)<option value="">{{ $placeholder }}</option>@endif
    {{ $slot }}
</select>
