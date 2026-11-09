<table>
    <thead>
        <tr>
            <th style="width: 16%">Catalog code</th>
            <th style="width: 32%">Descriptive title</th>
            <th class="units" style="width: 8%">Lec</th>
            <th class="units" style="width: 8%">Lab</th>
            <th class="units" style="width: 8%">Units</th>
            <th style="width: 28%">Prerequisites</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($items as $item)
            <tr>
                <td><span class="source-value">{{ $item['code'] }}</span></td>
                <td><span class="source-value">{{ $item['title'] }}</span>@if (($item['entry_type'] ?? '') === 'Elective slot')<br><small>Elective slot</small>@endif</td>
                @foreach (['lecture_units', 'laboratory_units', 'units'] as $field)
                    <td class="units">{{ $item[$field] ?? 'Not recorded' }}</td>
                @endforeach
                <td><span class="source-value">{{ $item['prerequisites'] ?? 'Not recorded' }}</span></td>
            </tr>
        @endforeach
        @if ($total !== null)
            <tr><td colspan="6" class="total">Semester total: {{ $total['units'] }} units{{ $total['has_missing_units'] ? ' (some units not recorded)' : '' }}</td></tr>
        @endif
    </tbody>
</table>
