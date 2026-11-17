@php($blank = '________')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>OAD Checklist - {{ $record['label'] }}</title>
    <style>
        @page { margin: 32pt {{ \App\Services\Curriculum\Export\OadPageFrame::MARGIN_X }}pt {{ $footerMargin ?? 52 }}pt {{ \App\Services\Curriculum\Export\OadPageFrame::MARGIN_X }}pt; }
        /* Page 1 keeps room at the bottom for the Name / Prepared by block. */
        @page :first { margin-bottom: {{ $firstPageMargin ?? 108 }}pt; }
        body { font-family: "{{ \App\Services\Curriculum\Export\OadPageFrame::FONT }}", sans-serif; font-size: 7.5pt; color: #000; line-height: 1.2; }
        /* Fixed layout + widths on the first row keep every semester's columns aligned. */
        table { border-collapse: collapse; width: 100%; table-layout: fixed; }
        .elective-block { page-break-inside: avoid; }
        td, th { padding: .6pt 2pt; vertical-align: top; text-align: left; }
        /* Seal sits just left of the first three lines, as on the official form; the text stays page-centered. */
        .letterhead td { vertical-align: middle; }
        .seal-cell { text-align: right; padding-right: 4pt; }
        .seal { width: 44pt; height: 44pt; }
        .letterhead-text, .heading { text-align: center; font-size: 8.5pt; line-height: 1.25; }
        .university { font-weight: bold; font-size: 9.5pt; }
        .office { margin-top: 8pt; }
        .title { margin-top: 8pt; font-weight: bold; font-size: 9pt; }
        .year { text-align: center; font-weight: bold; font-size: 8pt; margin: 6pt 0 0; page-break-after: avoid; }
        .semester { margin-bottom: 4pt; page-break-inside: avoid; }
        .semester th { font-weight: bold; }
        .center { text-align: center; }
        .grade { border-bottom: .5pt solid #000; }
        .total td { font-weight: bold; }
        .closing { margin-top: 12pt; page-break-inside: avoid; }
        .line { border-bottom: .5pt solid #000; }
        .label { font-weight: bold; font-size: 8pt; }
        .electives { page-break-inside: auto; margin-top: 14pt; }
        .electives-title { text-align: center; font-weight: bold; font-size: 8pt; margin: 0 0 3pt; page-break-after: avoid; }
        .elective-group { font-weight: bold; font-size: 7.5pt; margin: 6pt 0 1pt; page-break-after: avoid; }
        .note { font-size: 6.5pt; font-weight: normal; }
    </style>
</head>
<body>
    <table class="letterhead">
        <tr>
            <td class="seal-cell" style="width: 28%"><img class="seal" src="{{ public_path('images/clsu-seal.png') }}" alt=""></td>
            <td class="letterhead-text" style="width: 44%">
                <div>Republic of the Philippines</div>
                <div class="university">CENTRAL LUZON STATE UNIVERSITY</div>
                <div>Science City of Muñoz, Nueva Ecija</div>
            </td>
            <td style="width: 28%"></td>
        </tr>
    </table>
    <div class="heading">
        <div class="office">OFFICE OF ADMISSIONS</div>
        <div class="title">CHECKLIST - {{ mb_strtoupper($record['base_program_name'] ?? $record['program_name']) }}</div>
        @if (filled($record['major_name'] ?? null))
            <div class="title" style="margin-top: 0">MAJOR IN {{ mb_strtoupper($record['major_name']) }}</div>
        @endif
        <div>(BOR Res. No. {{ $oad['bor_resolution'] ?? $blank }}; Effective SY {{ filled($record['effective_year'] ?? null) ? $record['effective_year'] : $blank }})</div>
    </div>

    @foreach ($checklist['years'] as $year)
        <p class="year">{{ $year['label'] }}</p>
        @foreach ($year['semesters'] as $semester)
            <table class="semester">
                <tr>
                    <th style="width: 13%"></th>
                    <th style="width: 43%">{{ $semester['label'] }}</th>
                    <th style="width: 7%" class="center">Units</th>
                    <th style="width: 10%" class="center">Grade</th>
                    <th style="width: 27%">Prerequisite</th>
                </tr>
                @foreach ($semester['rows'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['title'] }}</td>
                        <td class="center">{{ $row['units'] }}</td>
                        <td class="grade"></td>
                        <td>{{ $row['prerequisites'] }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td></td>
                    <td></td>
                    <td class="center">{{ $semester['total'] }}</td>
                    <td colspan="2">@if ($semester['has_missing_units'])<span class="note">Some units not recorded</span>@endif</td>
                </tr>
            </table>
        @endforeach
    @endforeach

    {{-- Name / Total No. of Units / Prepared by is drawn at the bottom of page 1 by OadPageFrame. --}}
    <table class="closing">
        @foreach (['TOTAL NO. OF SUBJECTS PASSED', 'TOTAL NO. OF UNITS PASSED', 'TOTAL WEIGHTED AVERAGE', 'GRADE POINT AVERAGE'] as $label)
            <tr><td class="label" style="width: 40%">{{ $label }}</td><td class="line" style="width: 15%"></td><td style="width: 45%"></td></tr>
        @endforeach
        <tr><td style="padding-top: 10pt">Rechecked:</td><td colspan="2" class="line"></td></tr>
    </table>

    @if ($checklist['elective_groups'] !== [])
        <div class="electives">
            <p class="electives-title">List of Professional Electives</p>
            @foreach ($checklist['elective_groups'] as $group)
                <div class="elective-block">
                <p class="elective-group">{{ $group['label'] }}</p>
                <table>
                    <tr><th style="width: 13%">Catalogue No.</th><th style="width: 50%">Descriptive Title</th><th style="width: 9%" class="center">Units</th><th style="width: 28%">Pre-requisite</th></tr>
                    @foreach ($group['rows'] as $row)
                        <tr>
                            <td>{{ $row['code'] }}</td>
                            <td>{{ $row['title'] }}</td>
                            <td class="center">{{ $row['units'] }}</td>
                            <td>{{ $row['prerequisites'] }}</td>
                        </tr>
                    @endforeach
                </table>
                </div>
            @endforeach
        </div>
    @endif
</body>
</html>
