@php
    // $preview: the entry page's live preview (EntryPreview::map). Shows hints where content is still missing, and
    // draws the headings even before any outcome columns exist. Without it, the page and PDF render as before.
    $isPreview = $preview ?? false;
    $columnGroups = $mapView['column_groups'] ?: ($isPreview ? [['columns' => [], 'sections' => []]] : []);
@endphp
@foreach ($columnGroups as $columnGroup)
    <table class="{{ $printMap ? 'curriculum-map-print' : 'curriculum-map-table' }}">
        <thead>
            <tr>
                <th scope="col" class="map-subject-column">Subjects</th>
                @foreach ($columnGroup['sections'] as $section)
                    <th scope="colgroup" colspan="{{ $section['span'] }}">{{ $section['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($mapView['groups'] as $index => $group)
                <tr class="{{ $group['subheading'] ? 'map-subheading' : 'map-heading' }}">
                    <th scope="rowgroup" @if ($group['subheading']) colspan="{{ count($columnGroup['columns']) + 1 }}" @endif>{{ $group['label'] }}</th>
                    @if (!$group['subheading'])
                        @foreach ($columnGroup['columns'] as $column)
                            <th scope="col">{{ $column['code'] }}</th>
                        @endforeach
                    @endif
                </tr>
                @foreach ($group['rows'] as $row)
                    <tr>
                        <th scope="row" class="map-subject-title">{{ $row['title'] }}</th>
                        @foreach ($columnGroup['columns'] as $column)
                            <td>{{ $row['values'][$column['id']] ?? '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
                {{-- A main heading followed by subheadings holds its subjects there, so it needs no hint. --}}
                @php($hasSubheadings = !$group['subheading'] && ($mapView['groups'][$index + 1]['subheading'] ?? false))
                @if ($isPreview && !$group['rows'] && !$hasSubheadings)
                    <tr><td colspan="{{ count($columnGroup['columns']) + 1 }}" class="text-muted">Subjects you add in step 3 appear under this heading.</td></tr>
                @endif
            @endforeach
            @if ($isPreview && !$mapView['groups'])
                <tr><td colspan="{{ count($columnGroup['columns']) + 1 }}" class="text-muted">Headings you create in step 2 appear here.</td></tr>
            @endif
        </tbody>
    </table>
@endforeach
@if (!$mapView['column_groups'])
    <p @class(['mt-3 text-sm text-muted' => $isPreview])>{{ $isPreview ? 'Outcome columns come from Program components above.' : 'No program outcome columns recorded for this map.' }}</p>
@endif
<div class="{{ $printMap ? 'map-legend-print' : 'mt-4' }}">
    <p class="{{ $printMap ? '' : 'font-semibold' }}">Legend</p>
    @if ($isPreview && !$mapView['legend'])
        <p class="mt-2 text-sm text-muted">Legend symbols you define in step 1 appear here.</p>
    @else
        <ul class="{{ $printMap ? '' : 'mt-2 flex flex-wrap gap-x-6 gap-y-2 text-sm' }}">
            @foreach ($mapView['legend'] as $item)
                <li><strong>{{ $item['code'] }}</strong>: {{ $item['description'] }}</li>
            @endforeach
        </ul>
    @endif
</div>
