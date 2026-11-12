@foreach ($mapView['column_groups'] as $columnGroup)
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
            @foreach ($mapView['groups'] as $group)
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
            @endforeach
        </tbody>
    </table>
@endforeach
@if (!$mapView['column_groups'])
    <p>No program outcome columns recorded for this map.</p>
@endif
<div class="{{ $printMap ? 'map-legend-print' : 'mt-4' }}">
    <p class="{{ $printMap ? '' : 'font-semibold' }}">Legend</p>
    <ul class="{{ $printMap ? '' : 'mt-2 flex flex-wrap gap-x-6 gap-y-2 text-sm' }}">
        @foreach ($mapView['legend'] as $item)
            <li><strong>{{ $item['code'] }}</strong>: {{ $item['description'] }}</li>
        @endforeach
    </ul>
</div>
