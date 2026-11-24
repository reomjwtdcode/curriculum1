<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Program of Study - {{ $record['label'] }}</title>
    {{-- Laid out like the user's templates "Program of Study [For Submission to CHED]" and "[For Final Version]"
         (docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md). --}}
    <style>
        @page { margin: 140pt 68pt {{ $footerMargin ?? 78 }}pt 83pt; }
        body { font-family: "Libre Franklin", sans-serif; font-size: 10pt; color: #000; line-height: 1.2; }
        .document-heading { text-align: center; margin-bottom: 14pt; page-break-inside: avoid; page-break-after: avoid; }
        .document-heading p { margin: 0; }
        .office-name { font-size: 12pt; margin-bottom: 12pt !important; }
        .document-title { font-size: 14pt; font-weight: bold; }
        .heading-line { font-size: 11pt; }
        .noted-line { font-size: 10pt; font-style: italic; }
        .document-title + .heading-line { margin-top: 6pt; }
        table { border-collapse: collapse; width: 100%; table-layout: auto; margin-bottom: 12pt; }
        thead { display: table-header-group; page-break-inside: avoid; }
        thead tr { page-break-after: avoid; }
        tr { page-break-inside: avoid; }
        th, td { border: .75pt solid #000; padding: 1pt 3pt; vertical-align: top; overflow-wrap: break-word; }
        th { font-weight: bold; text-align: center; vertical-align: middle; }
        .column-widths td { border: 0; padding: 0; height: 0; font-size: 0; line-height: 0; }
        .units, .prerequisite { text-align: center; }
        .source-value { white-space: pre-wrap; }
        .total { text-align: center; font-weight: bold; }
        .group-label { font-weight: bold; }
    </style>
</head>
<body>
    @php
        $blank = '__________';
        $majorName = filled($record['major_name'] ?? null) ? $record['major_name'] : null;
    @endphp
    <div class="document-heading">
        <p class="office-name">OFFICE OF THE VICE PRESIDENT FOR ACADEMIC AFFAIRS</p>
        <p class="document-title">PROGRAM OF STUDY FOR</p>
        <p class="document-title">{{ mb_strtoupper($record['base_program_name'] ?? $record['program_name']) }}</p>
        @if ($majorName)
            <p class="document-title">MAJOR IN {{ mb_strtoupper($majorName) }}</p>
        @endif
        <p class="heading-line">BOR Res. No. {{ filled($bor) ? $bor : '__ - __' }}</p>
        @if ($isFinal)
            <p class="noted-line">Contents Duly Noted by the Commission on Higher Education (CHED) on {{ $chedNotedOn ?? $blank }},</p>
        @endif
        <p class="heading-line">Effective AY {{ filled($record['effective_year'] ?? null) ? $record['effective_year'] : $blank }}</p>
    </div>
    @foreach ($curriculumSubjects as $placement => $items)
        @php
            $year = (int) $items->first()['year_level'];
            $semester = (int) $items->first()['semester'];
            $yearLabel = ([1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', 5 => 'Fifth', 6 => 'Sixth'][$year] ?? null);
            $yearLabel = $yearLabel !== null ? $yearLabel.' Year' : 'Year '.$year;
            $semesterLabel = [1 => 'First Semester', 2 => 'Second Semester', 3 => 'Mid Year/Summer'][$semester] ?? 'Semester '.$semester;
        @endphp
        @include('curriculum.shared.catalog.program-of-study-table', [
            'bands' => [$yearLabel, $semesterLabel], 'total' => $semesterSummaries[$placement],
            // The Chair's comment for this semester (CHED version only; the Final Version passes none).
            'showNote' => true, 'note' => $notes[$year.'-'.$semester] ?? null,
        ])
    @endforeach
    @if ($electiveOptionCount)
        @include('curriculum.shared.catalog.program-of-study-table', [
            'bands' => ['ELECTIVE COURSES'], 'groups' => $electiveOptions, 'total' => null,
        ])
    @endif
</body>
</html>
