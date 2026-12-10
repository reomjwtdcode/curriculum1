{{-- Change log PDF (Export\ChangeLogPdf): A4 landscape; the letterhead and page numbers are drawn by the service. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 112pt 48pt 52pt 48pt; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8pt; color: #111; }
        h1 { margin: 0; font-size: 13pt; text-align: center; }
        .subtitle { margin: 4pt 0 0; text-align: center; font-size: 9pt; }
        .generated { margin: 4pt 0 12pt; text-align: center; font-size: 7.5pt; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border: 0.6pt solid #555; padding: 4pt 5pt; text-align: left; vertical-align: top; }
        th { background: #e9ece8; font-weight: bold; }
        .when { width: 15%; }
        .who { width: 17%; }
        .version { width: 9%; }
        .change { width: 19%; }
        .role { display: block; color: #444; font-size: 7pt; }
        .detail { margin: 0 0 2pt; }
    </style>
</head>
<body>
    <h1>Curriculum Change Log</h1>
    <p class="subtitle">{{ $program }} &middot; {{ $label }}</p>
    <p class="generated">Generated {{ $generatedAt->format('F j, Y g:i A') }}. Newest changes first.</p>
    @if ($entries->isEmpty())
        <p>No changes recorded yet.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th class="when">Date and time</th>
                    <th class="who">Changed by</th>
                    <th class="version">Version</th>
                    <th class="change">Change</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td>{{ $entry['at']->timezone(config('curriculum.timezone'))->format('M j, Y g:i A') }}</td>
                        <td>{{ $entry['who'] }}@if ($entry['role'])<span class="role">{{ $entry['role'] }}</span>@endif</td>
                        <td>{{ $entry['version'] }}</td>
                        <td>{{ $entry['change'] }}</td>
                        <td>
                            @foreach ($entry['details'] as $line)
                                <p class="detail">{{ $line }}</p>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
