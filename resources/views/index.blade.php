<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="curriculum-js-base" content="{{ asset('js') }}" />
    <title>CLSU Curriculum Module</title>
    @vite (['resources/css/app.css'])
    <script type="module" src="{{ asset('js/app.js') }}"></script>
</head>
<body
    class="bg-stone-50 font-sans text-slate-800 antialiased"
    data-curriculum-page="{{ isset($mode) ? 'entry' : 'explorer' }}"
>
    <div
        id="request-feedback"
        class="text-brand-brown sticky top-0 z-50 bg-white px-5 py-3 text-sm"
        role="status"
        hidden
    ></div>
    @include ($screen)
    <noscript
        ><p class="p-5">Enable JavaScript to filter, compare, or enter curricula.</p></noscript
    >
</body>
</html>
