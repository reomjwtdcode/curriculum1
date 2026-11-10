<table class="checklist-table">
    <colgroup>
        <col style="width: 10%">
        <col style="width: 30%">
        <col style="width: 8%">
        <col style="width: 8%">
        <col style="width: 9%">
        <col style="width: 35%">
    </colgroup>
    <thead>
        <tr class="column-widths">
            @foreach ([10, 30, 8, 8, 9, 35] as $width)
                <td style="width: {{ $width }}%"></td>
            @endforeach
        </tr>
        @if ($yearLabel ?? null)
            <tr class="placement"><th colspan="6">{{ $yearLabel }}</th></tr>
            <tr class="placement"><th colspan="6">{{ $semesterLabel }}</th></tr>
        @elseif ($groupLabel ?? null)
            <tr class="placement"><th colspan="6" class="elective-group">{{ $groupLabel }}</th></tr>
        @endif
        <tr>
            <th rowspan="2" style="width: 10%">Catalogue<br>No.</th>
            <th rowspan="2" style="width: 30%">Descriptive Title</th>
            <th colspan="2" style="width: 16%">No. of Units</th>
            <th rowspan="2" style="width: 9%">Total<br>Units</th>
            <th rowspan="2" style="width: 35%">Prerequisite</th>
        </tr>
        <tr><th style="width: 8%">Lec</th><th style="width: 8%">Lab</th></tr>
    </thead>
    <tbody>
        @foreach ($items as $item)
            <tr>
                <td class="catalogue-code"><span class="source-value">{{ $item['code'] }}</span></td>
                <td><span class="source-value">{{ $item['title'] }}</span></td>
                @foreach (['lecture_units', 'laboratory_units', 'units'] as $field)
                    <td class="units">{{ $item[$field] ?? 'Not recorded' }}</td>
                @endforeach
                <td class="prerequisite"><span class="source-value">{{ $item['prerequisites'] ?? 'Not recorded' }}</span></td>
            </tr>
        @endforeach
        @if ($total !== null)
            <tr><td colspan="2"></td><td colspan="2" class="total">Total</td><td class="total">{{ $total['units'] }}</td><td>{{ $total['has_missing_units'] ? 'Some units not recorded' : '' }}</td></tr>
        @endif
    </tbody>
</table>
