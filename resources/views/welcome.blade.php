<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Curriculum · CLSU CAIS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-stone-50 text-slate-900 antialiased">
    @if ($manualEntry ?? false)
        @livewire('curriculum-manual-entry')
    @elseif ($importing ?? false)
        @livewire('curriculum-import')
    @else
        @livewire('curriculum-explorer')
    @endif
    @livewireScripts
</body>
</html>
