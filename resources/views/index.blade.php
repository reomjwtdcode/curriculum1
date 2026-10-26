<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="curriculum-js-base" content="{{ asset('js') }}" />
    <title>CLSU Curriculum Module</title>
    @vite (['resources/css/app.css'])
    <x-curriculum-scripts />
</head>
<body
    class="bg-stone-50 font-sans text-slate-800 antialiased"
    data-curriculum-page="{{ str_starts_with($screen, 'curriculum.programs.') ? 'programs' : ($screen === 'curriculum.access.index' ? 'access' : ($screen === 'curriculum.approval.index' ? 'approval' : (isset($mode) ? 'entry' : 'explorer'))) }}"
>
    @if (app()->environment('local') && config('curriculum_access.local_preview'))
        <div
            class="flex flex-wrap items-center justify-end gap-4 border-b border-stone-200 bg-white px-5 py-2 text-xs text-slate-500"
        >
            <span
                >Local role preview: {{ auth()->user()?->name ?? 'Not signed in' }}</span
            >
            @can ('curricula.manage-access')
                <a
                    class="text-cobra-green underline"
                    href="{{ route('curricula.access') }}"
                    >Manage access</a
                >
            @endcan
            <a
                class="text-cobra-green underline"
                href="{{ route('curricula.preview') }}"
                >Switch test role</a
            >
        </div>
    @endif
    <div
        id="request-feedback"
        class="border-clsu-gold/40 text-brand-brown sticky top-3 z-50 mx-auto max-w-3xl rounded-xl border bg-white px-5 py-4 text-sm shadow-lg"
        role="status"
        hidden
    ></div>
    <div id="page-content">
        @include ($screen)
    </div>
    <x-confirmation-dialog />
    <div
        id="request-loading"
        class="request-loading"
        role="status"
        aria-live="polite"
        hidden
    >
        <div class="loading-card">
            <span class="loading-spinner" aria-hidden="true"></span>
            <p id="request-loading-message" class="mt-5 text-sm font-semibold text-slate-800">Loading...</p>
            <p class="mt-2 text-xs text-slate-500">Please wait a moment.</p>
        </div>
    </div>
    <noscript
        ><p class="p-5">Enable JavaScript to filter, compare, or enter curricula.</p></noscript
    >
</body>
</html>
