{{--
    One table of the Program of Study PDF (both versions).
    - $bands: header rows above the column headers, e.g. ["First Year", "First Semester"] or ["ELECTIVE COURSES"].
    - $items: the rows; or $groups (label => rows), each group under its own label row (elective groups).
    - $total: the semester total row, or null (electives).
    - $showNote / $note: the NOTE row at the bottom (semesters only); $note is the Chair's comment, if any.
--}}
@php
    $bands = $bands ?? [];
    $groups = $groups ?? ['' => $items];
    $showNote = $showNote ?? false;
@endphp
<table class="checklist-table">
    {{-- Widths measured in Libre Franklin 10pt: a code like "ITELEC 4111" fits on one line; so does "No. of Units". --}}
    <colgroup>
        <col style="width: 16%">
        <col style="width: 32%">
        <col style="width: 8%">
        <col style="width: 8%">
        <col style="width: 9%">
        <col style="width: 27%">
    </colgroup>
    <thead>
        <tr class="column-widths">
            @foreach ([16, 32, 8, 8, 9, 27] as $width)
                <td style="width: {{ $width }}%"></td>
            @endforeach
        </tr>
        @foreach ($bands as $band)
            <tr class="band"><th colspan="6">{{ $band }}</th></tr>
        @endforeach
        <tr>
            <th rowspan="2">Catalogue<br>No.</th>
            <th rowspan="2">Descriptive Title</th>
            <th colspan="2">No. of Units</th>
            <th rowspan="2">Total<br>Units</th>
            <th rowspan="2">Prerequisite</th>
        </tr>
        <tr><th>Lec</th><th>Lab</th></tr>
    </thead>
    <tbody>
        @foreach ($groups as $groupLabel => $groupItems)
            @if ((string) $groupLabel !== '')
                <tr><td colspan="6" class="group-label">{{ mb_strtoupper((string) $groupLabel) }}</td></tr>
            @endif
            @foreach ($groupItems as $item)
                <tr>
                    <td class="catalogue-code"><span class="source-value">{{ $item['code'] }}</span></td>
                    <td><span class="source-value">{{ $item['title'] }}</span></td>
                    @foreach (['lecture_units', 'laboratory_units', 'units'] as $field)
                        <td class="units">{{ $item[$field] ?? 'Not recorded' }}</td>
                    @endforeach
                    <td class="prerequisite"><span class="source-value">{{ $item['prerequisites'] ?? 'Not recorded' }}</span></td>
                </tr>
            @endforeach
        @endforeach
        @if ($total !== null)
            <tr><td colspan="2"></td><td colspan="2" class="total">Total</td><td class="total">{{ $total['units'] }}</td><td>{{ $total['has_missing_units'] ? 'Some units not recorded' : '' }}</td></tr>
        @endif
        @if ($showNote)
            <tr><td colspan="6" class="note">NOTE:@if (filled($note ?? null)) <span class="source-value">{{ $note }}</span>@endif</td></tr>
        @endif
    </tbody>
</table>
