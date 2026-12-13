@props(['name', 'label', 'type' => 'text', 'model' => null, 'errorKey' => null, 'hint' => null])

@php
    $errorKey ??= $model ?? $name;
    $id = $attributes->get('id', str_replace('.', '_', $model ?? $name));
@endphp

<div>
    <label for="{{ $id }}" class="field-label">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
        @if ($model) wire:model="{{ $model }}" @elseif ($type !== 'password') value="{{ old($name) }}" @endif
        @error($errorKey) aria-invalid="true" aria-describedby="{{ $id }}_error" @enderror
        {{ $attributes->except('id')->class(['field-input', 'field-input-error' => $errors->has($errorKey)]) }}>
    @if ($hint)
        <p class="mt-1.5 text-xs text-slate-500">{{ $hint }}</p>
    @endif
    @error($errorKey)
        <p id="{{ $id }}_error" class="field-error">{{ $message }}</p>
    @enderror
</div>
