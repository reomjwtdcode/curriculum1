<div data-explorer data-state="{{ json_encode($state) }}">
    <x-curriculum-workspace active="catalog" title="Curriculum explorer">
        <x-slot:collegeFilters>
            <details
                data-college-disclosure
                class="mt-9 rounded-xl border border-stone-200 bg-white"
            >
                <summary
                    class="disclosure-summary text-cobra-green text-sm font-semibold"
                >
                    Browse by college
                </summary>
                <nav aria-label="College filters" class="space-y-1 px-2 pb-2">
                    <button
                        type="button"
                        data-action="selectCollege"
                        data-value=""
                        @class (['college-link', 'college-link-active' => $college === ''])
                        aria-pressed="{{ $college === '' ? 'true' : 'false' }}"
                    >
                        All colleges
                        <span
                            class="text-xs opacity-70"
                            >{{ count($data['colleges']) }}</span
                        >
                    </button>
                    @foreach ($data['colleges'] as $collegeItem)
                        <button
                            type="button"
                            data-action="selectCollege"
                            data-value="{{ $collegeItem['id'] }}"
                            @class (['college-link', 'college-link-active' => $college === $collegeItem['id']])
                            aria-pressed="{{ $college === $collegeItem['id'] ? 'true' : 'false' }}"
                        >
                            {{ str_replace('College of ', '', $collegeItem['name']) }}
                        </button>
                    @endforeach
                </nav>
            </details>
        </x-slot:collegeFilters>
        <main class="workspace-page">
            @if (session('curriculum-error'))
                <p class="alert alert-danger mb-5" role="alert">{{ session('curriculum-error') }}</p>
            @endif
            @if (session('curriculum-success'))
                <p class="alert alert-success mb-5" role="status">{{ session('curriculum-success') }}</p>
            @endif
            <x-ui.layout.page-header
                title="Curriculum explorer"
                description="Find a curriculum, trace a subject through its history, and review what changed."
            >
                @can ('curricula.create')
                    @can ('import-curricula')
                        <x-slot:actions>
                            <a href="{{ route('curricula.create') }}" class="button-primary"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M12 4v16M4 12h16" /></svg>Manual Entry</a>
                            <a href="{{ route('curricula.import') }}" class="button-secondary">Import curriculum</a>
                        </x-slot:actions>
                    @endcan
                @endcan
            </x-ui.layout.page-header>

            @if ($tab === 'curricula' && ! $selectedCurriculum && $data['status'] !== 'unavailable')
                @php
                    $statusCounts = array_count_values(array_column($data['curricula'], 'approval_status'));
                @endphp
                {{-- Status cards act as quick filters; the counts cover the whole authorized catalog. --}}
                <ul class="workspace-overview" aria-label="Catalog summary and quick status filters">
                    @foreach ([
                        ['', 'Curriculum records', count($data['curricula']), 'Show all statuses'],
                        ['approved', 'Approved', $statusCounts['approved'] ?? 0, 'Official curriculum versions'],
                        ['submitted', 'For approval', $statusCounts['submitted'] ?? 0, 'Submitted for OLOI review'],
                    ] as [$value, $label, $count, $hint])
                        <li>
                            <button
                                type="button"
                                data-action="filterStatus"
                                data-value="{{ $value }}"
                                @class (['overview-card', 'is-selected' => $status === $value])
                                aria-pressed="{{ $status === $value ? 'true' : 'false' }}"
                            >
                                <span class="overview-label">{{ $label }}</span>
                                <span class="overview-value">{{ $count }}</span>
                                <span class="overview-hint">{{ $hint }}</span>
                            </button>
                        </li>
                    @endforeach
                    <li class="overview-card overview-static">
                        <span class="overview-label">Program entries</span>
                        <span class="overview-value">{{ count($data['programs']) }}</span>
                        <span class="overview-hint">Within your viewing scope</span>
                    </li>
                </ul>
            @endif

            @if ($data['message'])
                @php($needsAttention = $data['status'] === 'unavailable' || ($data['status'] === 'testing' && ! ($data['has_imports'] ?? false)))
                <div @class (['catalog-note', 'catalog-note-attention' => $needsAttention]) role="status">
                    <svg class="catalog-note-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-5v-5m0-3h.01" /></svg>
                    <p><span class="font-semibold">{{ $data['status'] === 'testing' && ! ($data['has_imports'] ?? false) ? 'Testing data. ' : 'Catalog status. ' }}</span>{{ $data['message'] }}</p>
                    @if ($data['status'] === 'unavailable')
                        <button
                            type="button"
                            data-action="refresh"
                            class="button-secondary"
                        >
                            Try again
                        </button>
                    @endif
                </div>
            @endif

            @if ($errors->any())
                <div
                    class="border-clsu-gold/40 bg-clsu-yellow/10 mt-5 rounded-lg border p-4 text-sm"
                    role="alert"
                >
                    <p class="text-brand-brown font-semibold">Check the selected filters or curriculum.</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                    <button
                        type="button"
                        data-action="resetFilters"
                        class="button-secondary mt-3"
                    >
                        Reset filters
                    </button>
                </div>
            @endif

            <nav
                class="catalog-tabs"
                aria-label="Curriculum views"
            >
                @foreach (['curricula' => 'Curricula', 'catalog' => 'Subject catalog', 'compare' => 'Compare curricula'] as $value => $label)
                    <button
                        type="button"
                        data-action="switchTab"
                        data-value="{{ $value }}"
                        @class (['view-tab', 'view-tab-active' => $tab === $value])
                        aria-current="{{ $tab === $value ? 'page' : 'false' }}"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </nav>

            @if ($tab !== 'compare' && ! $selectedCurriculum)
                @include ('curriculum.shared.catalog.filters')
            @endif

            @if ($tab === 'curricula')
                @include ('curriculum.shared.catalog.curricula')
            @elseif ($tab === 'catalog')
                @include ('curriculum.shared.catalog.history')
                @include ('curriculum.shared.catalog.subjects')
            @else
                @include ('curriculum.shared.catalog.comparison')
            @endif

            <footer
                class="mt-10 flex flex-wrap justify-between gap-2 border-t border-stone-200 pt-5 text-xs text-muted"
            >
                <p>Central Luzon State University · Curriculum</p>
                <p>{{ $data['status'] === 'testing' && ! ($data['has_imports'] ?? false) ? 'BSIT checklist + fictional revision - Testing only' : 'Academic catalog' }}</p>
            </footer>
        </main>
    </x-curriculum-workspace>
</div>
