@props(['field'])

@error($field)
    <p id="{{ $field }}-error" class="mt-2 text-xs text-brand-brown" role="alert">{{ $message }}</p>
@enderror
