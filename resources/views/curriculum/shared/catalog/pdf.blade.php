<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Program of Study - {{ $record['label'] }}</title>
    <style>
        @page { margin: 36pt 36pt 48pt; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #26352d; line-height: 1.4; }
        h1 { font-size: 18pt; margin: 0 0 8pt; }
        h2 { font-size: 12pt; margin: 18pt 0 6pt; page-break-after: avoid; }
        p { margin: 4pt 0; }
        .metadata { margin-bottom: 14pt; }
        table { border-collapse: collapse; width: 100%; table-layout: fixed; margin-bottom: 12pt; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border: 0.5pt solid #87958b; padding: 5pt; vertical-align: top; overflow-wrap: break-word; }
        th { background: #eaf4ee; text-align: left; font-size: 8pt; }
        .units { text-align: center; }
        .source-value { white-space: pre-wrap; }
        .total { text-align: right; font-weight: bold; }
        .note { font-size: 8pt; }
    </style>
</head>
<body>
    <h1>Program of Study</h1>
    <div class="metadata">
        <p><strong>Central Luzon State University</strong></p>
        <p>{{ $record['college_name'] }}</p>
        <p><strong>{{ $record['base_program_name'] ?? $record['program_name'] }}</strong></p>
        @if ($record['major_name'] ?? null)
            <p>Major / Track: {{ $record['major_name'] }}</p>
        @endif
        <p>{{ $record['label'] }} | Approved</p>
        <p>Effective year: {{ $record['effective_year'] ?: 'Not recorded' }}</p>
        <p>Checklist total: {{ $record['total_units'] }} units</p>
    </div>
    @foreach ($curriculumSubjects as $placement => $items)
        <h2>{{ $placement }}</h2>
        @include('curriculum.shared.catalog.pdf-table', ['total' => $semesterSummaries[$placement]])
    @endforeach
    @if ($electiveOptionCount)
        <h2>Elective / specialization choices</h2>
        <p class="note">These choices are not added to the checklist total.</p>
        @foreach ($electiveOptions as $group => $items)
            <h2>{{ $group }}</h2>
            @include('curriculum.shared.catalog.pdf-table', ['total' => null])
        @endforeach
    @endif
    <p class="note">Blank cells and dashes retain their recorded values. Not recorded indicates a missing value.</p>
</body>
</html>
