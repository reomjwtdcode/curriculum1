@foreach (\Illuminate\Support\Arr::only($state ?? [], \App\Http\Requests\Curriculum\RemovalRequest::RETURN_FILTERS) as $filter => $value)
    @if ($value !== '')
        <input type="hidden" name="return_filters[{{ $filter }}]" value="{{ is_bool($value) ? (int) $value : $value }}" />
    @endif
@endforeach
