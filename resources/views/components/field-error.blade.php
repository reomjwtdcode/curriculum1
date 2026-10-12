@props(['field'])

<p id="{{ $field }}-error" data-error="{{ $field }}" class="mt-2 text-xs text-brand-brown" role="alert" @if (! $errors->has($field)) hidden @endif>{{ $errors->first($field) }}</p>
