@props(['name', 'label', 'options', 'value' => '', 'restoreOld' => true])

@php
    $selected = $restoreOld ? old($name, $value) : $value;
    $invalid = $errors->has($name);
@endphp

<div class="form-field">
    <label for="{{ $name }}">{{ $label }}@if ($attributes->has('required')) <span class="required-marker" aria-hidden="true">*</span>@endif</label>
    <select id="{{ $name }}" name="{{ $name }}" {{ $attributes->class('form-input') }}
        @if ($invalid) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif>
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected(is_scalar($selected) && (string) $selected === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
    @error($name)
        <p class="form-error" id="{{ $name }}-error">{{ $message }}</p>
    @enderror
</div>
