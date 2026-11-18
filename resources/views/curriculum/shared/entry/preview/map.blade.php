{{-- Live preview of the curriculum map (EntryPreview::map). Empty when the map is off: the pane is hidden then. --}}
@if ($mapView)
    <h4 id="preview-map-heading" class="break-words font-semibold text-ink">{{ $mapView['heading'] }}</h4>
    <div class="curriculum-map-scroll mt-3" role="region" aria-labelledby="preview-map-heading" tabindex="0">
        @include ('curriculum.shared.catalog.partials.curriculum-map-table', ['mapView' => $mapView, 'printMap' => false, 'preview' => true])
    </div>
@endif
