@props(['field', 'id' => null])

@error($field)
    <p id="{{ $id ?? $field }}-error" class="form-error" role="alert">{{ $message }}</p>
@enderror
