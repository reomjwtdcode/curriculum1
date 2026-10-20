@props (['field'])

<p id="{{ $field }}-error" data-error="{{ $field }}" class="text-brand-brown mt-2 text-xs" role="alert" @if (! $errors->has($field)) hidden @endif>{{ $errors->first($field) }}</p>
