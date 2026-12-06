@php
    // Pages without the workspace sidebar: the catalog draws its own; the sign-in pages stand alone (MD/32).
    $standalonePages = ['curriculum.shared.access.role-preview', 'curriculum.shared.account.login', 'curriculum.shared.account.password'];
    $useWorkspace = ! in_array($screen, ['curriculum.shared.catalog.index', ...$standalonePages], true);
    $workspacePage = match ($screen) {
        'curriculum.shared.entry.manual' => [isset($revision) ? 'drafts' : 'manual', isset($revision) ? 'Edit draft proposal' : 'Manual entry'],
        'curriculum.chair.entry.import' => ['import', 'Import curriculum'],
        'curriculum.shared.drafts.index' => ['drafts', auth()->user()?->can('curricula.revise-approved') ? 'Revision drafts' : 'Drafts'],
        'curriculum.chair.approval-status.index' => ['tracking', 'Approval status'],
        'curriculum.oloi.approval.index' => ['approvals', 'Curriculum approvals'],
        'curriculum.super-admin.access.index' => ['access', 'Curriculum access'],
        'curriculum.super-admin.undecided-majors.index' => ['undecided-majors', 'Students without a major'],
        'curriculum.shared.change-log.index' => ['catalog', 'Change log'],
        default => ['programs', 'Program requests'],
    };

    // Select one browser entry point. Keep page-specific behavior in public/js/.
    $browserModule = 'explorer';
    if (str_starts_with($screen, 'curriculum.shared.programs.')) {
        $browserModule = 'programs';
    } elseif ($screen === 'curriculum.super-admin.access.index') {
        $browserModule = 'access';
    } elseif (in_array($screen, ['curriculum.shared.change-log.index', 'curriculum.shared.account.login', 'curriculum.shared.account.password', 'curriculum.super-admin.undecided-majors.index'], true)) {
        $browserModule = 'static'; // A read-only page: only the shared sidebar script.
    } elseif (in_array($screen, ['curriculum.chair.approval-status.index', 'curriculum.oloi.approval.index'], true)) {
        $browserModule = 'approval';
    } elseif (isset($mode)) {
        $browserModule = 'entry';
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="curriculum-js-base" content="{{ asset('js') }}" />
    <title>CLSU Curriculum Module</title>
    @vite (['resources/css/app.css'])
    <x-curriculum.scripts />
</head>
<body
    class="bg-workspace-ground font-sans text-ink antialiased"
    data-curriculum-page="{{ $browserModule }}"
    data-workspace-navigation="{{ $useWorkspace ? 'true' : 'false' }}"
>
    {{-- The role preview bar; hidden while the module's own login is on (its login page links to /local/roles, MD/32). --}}
    @if (app()->environment('local') && config('curriculum_access.local_preview') && ! config('curriculum_access.own_login'))
        <div
            class="flex flex-wrap items-center justify-end gap-4 border-b border-stone-200 bg-white px-5 py-2 text-xs text-muted"
        >
            <span
                >Local role preview: {{ auth()->user()?->getRoleNames()->first() ?? auth()->user()?->name ?? 'Not signed in' }}</span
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
        @if ($useWorkspace)
            {{-- Editor pages collapse the sidebar on wide screens too, to give the form and live preview the width. --}}
            <x-curriculum.workspace :active="$workspacePage[0]" :title="$workspacePage[1]" :focus="in_array($screen, ['curriculum.shared.entry.manual', 'curriculum.chair.entry.import'], true)">
                @include ($screen)
            </x-curriculum.workspace>
        @else
            @include ($screen)
        @endif
    </div>
    <x-ui.notifications.confirmation-dialog />
    <div
        id="request-loading"
        class="request-loading"
        role="status"
        aria-live="polite"
        hidden
    >
        <div class="loading-card">
            <span class="loading-spinner" aria-hidden="true"></span>
            <p id="request-loading-message" class="mt-5 text-sm font-semibold text-ink">Loading...</p>
            <p class="mt-2 text-xs text-muted">Please wait a moment.</p>
        </div>
    </div>
    <noscript
        ><p class="p-5">Enable JavaScript to filter, compare, or enter curricula.</p></noscript
    >
</body>
</html>
