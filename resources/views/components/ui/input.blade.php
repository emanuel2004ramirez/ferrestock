@props(['name', 'label', 'id' => null, 'type' => 'text', 'value' => null, 'errorKey' => null])

@php
    $id ??= $name;
    $errorKey ??= $name;
    $type = strtolower($type);
    $isInvalid = $errors->has($errorKey);
    $inputValue = old($errorKey, $value);
@endphp

<div class="form-field">
    <label for="{{ $id }}">{{ $label }}@if ($attributes->has('required')) <span class="required-marker" aria-hidden="true">*</span>@endif</label>
    @if ($type === 'search') <div class="search-field"> @endif
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
        @unless (in_array($type, ['password', 'file'], true))
            value="{{ is_scalar($inputValue) ? $inputValue : '' }}"
        @endunless
        @if ($isInvalid)
            aria-invalid="true"
            aria-describedby="{{ trim($attributes->get('aria-describedby').' '.$id.'-error') }}"
        @endif
        {{ $attributes->except($isInvalid ? ['aria-invalid', 'aria-describedby'] : [])->class('form-input') }}>
    @if ($type === 'search') </div> @endif
    @error($errorKey)
        <p id="{{ $id }}-error" class="form-error">{{ $message }}</p>
    @enderror
</div>
