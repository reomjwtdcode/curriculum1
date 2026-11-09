@props (['active' => 'catalog', 'title' => 'Curriculum'])
@php
    $user = auth()->user();
    $navigation = [
        ['key' => 'catalog', 'label' => 'Curriculum explorer', 'url' => route('curricula.index'), 'icon' => 'M3 4h7v7H3zM14 4h7v7h-7zM3 15h7v6H3zM14 15h7v6h-7z', 'visible' => true],
        ['key' => 'drafts', 'label' => $user?->can('curricula.revise-approved') ? 'Revision drafts' : 'Drafts', 'url' => route('curricula.drafts'), 'icon' => 'M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Zm0 0v6h6M8 14h8M8 17h5', 'visible' => $user?->can('manage-curriculum-drafts')],
        ['key' => 'approvals', 'label' => 'Curriculum approvals', 'url' => route('curricula.approvals'), 'icon' => 'M9 4H5v17h14V4h-4M9 3h6v4H9zM8 14l3 3 5-6', 'visible' => $user?->can('curricula.approve')],
        ['key' => 'tracking', 'label' => 'Approval status', 'url' => route('curricula.approval-status'), 'icon' => 'M12 8v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', 'visible' => $user?->can('curricula.view-assigned')],
        ['key' => 'programs', 'label' => 'Program requests', 'url' => route('curricula.programs'), 'icon' => 'M3 5h7l2 2h9v13H3V5Zm4 7h10M7 16h6', 'visible' => $user?->canAny(['curricula.create', 'curricula.approve'])],
    ];
@endphp
<div class="workspace" data-workspace>
    <a class="skip-link" href="#workspace-main">Skip to content</a>
    <button
        type="button"
        data-sidebar-backdrop
        class="sidebar-backdrop"
        aria-label="Close navigation menu"
        hidden
    ></button>
    <aside
        id="college-sidebar"
        data-sidebar
        class="curriculum-sidebar workspace-sidebar"
        aria-label="Curriculum navigation"
    >
        <div class="workspace-sidebar-inner">
            <button
                type="button"
                data-sidebar-close
                class="button-secondary workspace-close lg:hidden"
            >
                Close menu &times;
            </button>
            <a href="{{ route('curricula.index') }}" class="workspace-brand">
                <img
                    src="{{ asset('images/clsu-logo-green.png') }}"
                    alt="Central Luzon State University"
                    width="48"
                    height="48"
                />
                <span
                    ><strong>CAIS</strong
                    ><span>Curriculum Management</span></span
                >
            </a>
            @if ($user)
                <div class="workspace-profile">
                    <strong>{{ $user->name }}</strong>
                    <span>Curriculum workspace</span>
                </div>
            @endif
            <nav class="workspace-nav" aria-label="Module pages">
                @foreach ($navigation as $item)
                    @if ($item['visible'])
                        <a
                            href="{{ $item['url'] }}"
                            @class (['workspace-nav-link', 'is-current' => $active === $item['key']])
                            @if ($active === $item['key']) aria-current="page" @endif
                        >
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}" /></svg>
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endif
                @endforeach
            </nav>
            @can ('curricula.create')
                @can ('import-curricula')
                    <nav
                        class="workspace-nav workspace-nav-secondary"
                        aria-label="Create a curriculum"
                    >
                        <a
                            href="{{ route('curricula.create') }}"
                            @class (['workspace-nav-link', 'is-current' => $active === 'manual'])
                            @if ($active === 'manual') aria-current="page" @endif
                        >
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v16M4 12h16" /></svg>
                            <span>Manual Entry</span>
                        </a>
                        <a
                            href="{{ route('curricula.import') }}"
                            @class (['workspace-nav-link', 'is-current' => $active === 'import'])
                            @if ($active === 'import') aria-current="page" @endif
                        >
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V3m-5 5 5-5 5 5M4 15v6h16v-6" /></svg>
                            <span>Import curriculum</span>
                        </a>
                    </nav>
                @endcan
            @endcan
            {{ $collegeFilters ?? '' }}
            <div class="workspace-sidebar-bottom">
                @can ('curricula.manage-access')
                    <a
                        href="{{ route('curricula.access') }}"
                        @class (['workspace-nav-link', 'is-current' => $active === 'access'])
                        @if ($active === 'access') aria-current="page" @endif
                    >
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m16-13a4 4 0 0 1 0 8m4 5v-2a4 4 0 0 0-3-3.87M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" /></svg>
                        <span>Manage access</span>
                    </a>
                @endcan
                <p>Central Luzon State University<span>Academic Information System</span></p>
            </div>
        </div>
    </aside>
    <div data-sidebar-content class="workspace-content">
        <header class="workspace-topbar">
            <div class="workspace-location">
                <button
                    id="college-menu-toggle"
                    type="button"
                    data-sidebar-toggle
                    aria-controls="college-sidebar"
                    aria-expanded="false"
                    class="button-secondary lg:hidden"
                >
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" /></svg>
                    Menu
                </button>
                <div>
                    <p class="workspace-module-title">Curriculum Management</p>
                    <p class="workspace-page-context">{{ $title }}</p>
                </div>
            </div>
            @if ($user)
                <div class="workspace-account">
                    <span
                        class="workspace-avatar"
                        aria-hidden="true"
                        >{{ mb_strtoupper(mb_substr(trim($user->name), 0, 1)) }}</span
                    >
                    <span
                        class="workspace-account-name"
                        >{{ $user->name }}</span
                    >
                </div>
            @endif
        </header>
        <div id="workspace-main" tabindex="-1">{{ $slot }}</div>
    </div>
</div>
