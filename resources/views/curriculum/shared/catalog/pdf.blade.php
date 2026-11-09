<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Program of Study - {{ $record['label'] }}</title>
    <style>
        @page { margin: 24pt 36pt 48pt; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8pt; color: #000; line-height: 1.1; }
        table { border-collapse: collapse; width: 100%; table-layout: auto; margin-bottom: 14pt; }
        thead { display: table-header-group; page-break-inside: avoid; }
        thead tr { page-break-after: avoid; }
        tr { page-break-inside: avoid; }
        th, td { border: 1pt solid #000; padding: 1pt 2pt; vertical-align: top; overflow-wrap: break-word; }
        th { text-align: center; vertical-align: middle; font-size: 8pt; }
        .placement th { border-color: #aaa; padding: 1pt; }
        .column-widths td { border: 0; padding: 0; height: 0; font-size: 0; line-height: 0; }
        .units, .prerequisite { text-align: center; }
        .catalogue-code { font-size: 6.5pt; }
        .source-value { white-space: pre-wrap; }
        .total { text-align: center; font-weight: bold; }
        .electives-title { font-size: 8pt; text-align: center; margin: 8pt 0 2pt; page-break-after: avoid; }
        .elective-group { text-align: left; text-transform: uppercase; font-size: 7pt; }
        .program-name { font-size: 10pt; margin: 0 0 10pt; page-break-after: avoid; }
    </style>
</head>
<body>
    <h1 class="program-name">{{ $record['base_program_name'] ?? $record['program_name'] }}@if ($record['major_name'] ?? null) - {{ $record['major_name'] }}@endif</h1>
    @foreach ($curriculumSubjects as $placement => $items)
        @php
            $year = (int) $items->first()['year_level'];
            $semester = (int) $items->first()['semester'];
            $yearLabel = ([1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', 5 => 'Fifth', 6 => 'Sixth'][$year] ?? 'Year '.$year);
            $yearLabel = $year <= 6 && $year >= 1 ? $yearLabel.' Year' : $yearLabel;
            $semesterLabel = [1 => 'First Semester', 2 => 'Second Semester', 3 => 'Mid Year/Summer'][$semester] ?? 'Semester '.$semester;
        @endphp
        @include('curriculum.shared.catalog.pdf-table', ['total' => $semesterSummaries[$placement], 'yearLabel' => $yearLabel, 'semesterLabel' => $semesterLabel, 'groupLabel' => null])
    @endforeach
    @if ($electiveOptionCount)
        <h2 class="electives-title">List of Electives / Specialization Choices</h2>
        @foreach ($electiveOptions as $group => $items)
            @include('curriculum.shared.catalog.pdf-table', ['total' => null, 'yearLabel' => null, 'groupLabel' => $group])
        @endforeach
    @endif
</body>
</html>
