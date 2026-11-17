<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Program of Study - {{ $record['label'] }}</title>
    <style>
        @page { margin: 140pt 68pt {{ $footerMargin ?? 78 }}pt 83pt; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #000; line-height: 1.2; }
        table { border-collapse: collapse; width: 100%; table-layout: auto; margin-bottom: 14pt; }
        thead { display: table-header-group; page-break-inside: avoid; }
        thead tr { page-break-after: avoid; }
        tr { page-break-inside: avoid; }
        th, td { border: .75pt solid #000; padding: 1pt 2pt; vertical-align: top; overflow-wrap: break-word; }
        th { text-align: center; vertical-align: middle; font-size: 8pt; }
        .placement th { border-color: #aaa; padding: 1pt; }
        .column-widths td { border: 0; padding: 0; height: 0; font-size: 0; line-height: 0; }
        .units, .prerequisite { text-align: center; }
        .catalogue-code { font-size: 6.5pt; }
        .source-value { white-space: pre-wrap; }
        .total { text-align: center; font-weight: bold; }
        .electives-title { font-size: 8pt; text-align: center; margin: 8pt 0 2pt; page-break-after: avoid; }
        .elective-group { text-align: left; text-transform: uppercase; font-size: 7pt; }
        .document-heading { text-align: center; page-break-inside: avoid; page-break-after: avoid; margin-bottom: 24pt; }
        .office-name { font-weight: bold; font-style: italic; margin: 0 0 32pt; }
        .document-title { font-size: 10pt; margin: 0 0 12pt; }
        .program-name { font-size: 10pt; font-weight: normal; margin: 0 0 12pt; }
        .effective-year { margin: 0; }
        .components-title { font-size: 10pt; margin: 0 0 18pt; page-break-after: avoid; }
        .outcome-heading { font-size: 10pt; font-weight: normal; margin: 16pt 0 12pt; page-break-after: avoid; word-wrap: break-word; }
        .outcome-subheading { margin: 12pt 0 2pt 36pt; font-style: italic; }
        .component-introduction { margin: 0 0 12pt 36pt; text-align: justify; }
        .objective-list { margin: 0 0 16pt 72pt; padding: 0; }
        .objective-list li { margin: 0; text-align: justify; }
        .outcome-statement { margin: 0 0 1pt 54pt; padding-left: 18pt; text-indent: -18pt; text-align: justify; }
        .outcome-label { display: inline-block; min-width: 18pt; text-indent: 0; }
        .relationship-section { page-break-before: always; }
        .relationship-table { font-size: 9pt; }
        .relationship-table th { font-size: 9pt; font-weight: normal; }
        .component-introduction .source-value, .objective-list .source-value,
        .outcome-statement .source-value, .relationship-table .source-value { white-space: normal; }
        .outcome-code { width: 4%; }
        .peo-column { width: 9%; text-align: center; white-space: nowrap; }
        .checklist-section { page-break-before: always; }
        .checklist-table { font-size: 8pt; line-height: 1.1; }
        .curriculum-map-section { page-break-before: always; }
        .curriculum-map-print { table-layout: fixed; font-size: 6.5pt; line-height: 1.15; }
        .curriculum-map-print th { font-size: 6.5pt; overflow-wrap: break-word; word-wrap: break-word; }
        .curriculum-map-print td { text-align: center; word-wrap: break-word; }
        .curriculum-map-print .map-subject-column { width: 34%; }
        .curriculum-map-print .map-subject-title { font-size: 7pt; text-align: left; font-weight: normal; }
        .curriculum-map-print .map-heading th { background: #eee; text-align: left; }
        .curriculum-map-print .map-heading th[scope="col"] { text-align: center; }
        .curriculum-map-print .map-subheading th { text-align: left; padding-left: 12pt; }
        .map-legend-print { font-size: 8pt; }
        .map-legend-print p { margin: 8pt 0 3pt; font-weight: bold; }
        .map-legend-print ul { margin: 0; padding-left: 16pt; }
    </style>
</head>
<body>
    <div class="document-heading">
        <p class="office-name">Office of the Vice President for Academic Affairs</p>
        <h1 class="document-title">Program of Study for CHED Notation</h1>
        <p class="program-name">{{ $record['base_program_name'] ?? $record['program_name'] }}@if ($record['major_name'] ?? null) - {{ $record['major_name'] }}@endif</p>
        @if (filled($record['effective_year'] ?? null))
            <p class="effective-year">Effective Academic Year {{ $record['effective_year'] }}</p>
        @endif
    </div>
    @php
        $hasOutcomes = collect($outcomeGroups)->contains(fn ($group) => count($group['rows']) > 0);
        $hasComponents = count($programObjectives['items']) > 0 || $hasOutcomes;
    @endphp
    @if ($hasComponents)
        <h2 class="components-title">The Program Components</h2>
    @endif
    @if ($programObjectives['items'])
        <h2 class="outcome-heading">{{ $programObjectives['heading'] }}</h2>
        @if ($programObjectives['introduction'] !== '')
            <p class="component-introduction"><span class="source-value">{{ $programObjectives['introduction'] }}</span></p>
        @endif
        <ol class="objective-list">
            @foreach ($programObjectives['items'] as $objective)
                <li><span class="source-value">{{ $objective['description'] }}</span></li>
            @endforeach
        </ol>
        <h2 class="outcome-heading">{{ $programObjectives['outcome_heading'] }}</h2>
        @if ($programObjectives['outcome_introduction'] !== '')
            <p class="component-introduction"><span class="source-value">{{ $programObjectives['outcome_introduction'] }}</span></p>
        @endif
        @foreach ($outcomeGroups as $group)
            @if ($group['rows'])
                <h3 class="outcome-heading outcome-subheading">{{ $group['label'] }}</h3>
                @foreach ($group['rows'] as $outcome)
                    <p class="outcome-statement"><span class="outcome-label">{{ $outcome['code'] }}@if (!str_ends_with($outcome['code'], '.')).@endif</span><span class="source-value">{{ $outcome['statement'] }}</span></p>
                @endforeach
            @endif
        @endforeach
    @endif
    @if ($hasOutcomes)
    <section @class(['relationship-section' => count($programObjectives['items']) > 0])>
        <h2 class="outcome-heading">Program Outcomes and their Relationship with the Program Educational Objectives</h2>
    @foreach ($outcomeGroups as $group)
        @if ($group['rows'])
            @foreach ($programObjectives['column_groups'] ?: [[]] as $columns)
            <h3 class="outcome-heading">{{ $group['label'] }}</h3>
            <table class="relationship-table">
                <thead>
                    <tr>
                        <th colspan="2">Program Outcomes</th>
                        @foreach ($columns as $objective)
                            <th class="peo-column">{{ $objective['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['rows'] as $outcome)
                        <tr>
                            <td class="outcome-code">{{ $outcome['code'] }}</td><td><span class="source-value">{{ $outcome['description'] }}</span></td>
                            @foreach ($columns as $objective)
                                <td class="peo-column">@if (in_array($objective['id'], $outcome['peo_ids'], true))&#10003;@endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @endforeach
        @endif
    @endforeach
    </section>
    @endif
    @if ($curriculumMap ?? null)
        <section class="curriculum-map-section">
            <h2 class="outcome-heading">{{ $curriculumMap['heading'] }}</h2>
            @include ('curriculum.shared.catalog.partials.curriculum-map-table', ['mapView' => $curriculumMap, 'printMap' => true])
        </section>
    @endif
    @if ($curriculumSubjects->isNotEmpty() || $electiveOptionCount)
    <section @class(['checklist-section' => $hasComponents || !empty($curriculumMap)])>
    <h2 class="outcome-heading">Program of Study</h2>
    @foreach ($curriculumSubjects as $placement => $items)
        @php
            $year = (int) $items->first()['year_level'];
            $semester = (int) $items->first()['semester'];
            $yearLabel = ([1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', 5 => 'Fifth', 6 => 'Sixth'][$year] ?? 'Year '.$year);
            $yearLabel = $year <= 6 && $year >= 1 ? $yearLabel.' Year' : $yearLabel;
            $semesterLabel = [1 => 'First Semester', 2 => 'Second Semester', 3 => 'Mid Year/Summer'][$semester] ?? 'Semester '.$semester;
        @endphp
        @include('curriculum.shared.catalog.program-of-study-table', ['total' => $semesterSummaries[$placement], 'yearLabel' => $yearLabel, 'semesterLabel' => $semesterLabel, 'groupLabel' => null])
    @endforeach
    @if ($electiveOptionCount)
        <h2 class="electives-title">List of Electives / Specialization Choices</h2>
        @foreach ($electiveOptions as $group => $items)
            @include('curriculum.shared.catalog.program-of-study-table', ['total' => null, 'yearLabel' => null, 'groupLabel' => $group])
        @endforeach
    @endif
    </section>
    @endif
</body>
</html>
