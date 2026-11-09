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
            @if (session('curriculum-removal-error'))
                <p class="border-brand-brown text-brand-brown mb-5 rounded-lg border p-4" role="alert">{{ session('curriculum-removal-error') }}</p>
            @endif
            @if (session('curriculum-imported'))
                <p class="bg-cobra-green/10 text-cobra-green mb-5 rounded-lg p-4" role="status">{{ session('curriculum-imported') }}</p>
            @endif
            <div class="workspace-page-heading catalog-introduction">
                <div>
                    <h1
                        class="text-cobra-green mt-2 text-3xl font-semibold tracking-tight sm:text-4xl"
                    >
                        Curriculum explorer
                    </h1>
                    <p class="mt-3 max-w-2xl text-sm leading-relaxed text-muted">Find a curriculum, trace a subject through its history, and review what changed.</p>
                </div>
                @can ('curricula.create')
                    @can ('import-curricula')
                        <div class="workspace-page-actions">
                            <a href="{{ route('curricula.create') }}" class="button-primary"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M12 4v16M4 12h16" /></svg>Manual Entry</a>
                            <a href="{{ route('curricula.import') }}" class="button-secondary">Import curriculum</a>
                        </div>
                    @endcan
                @endcan
            </div>

            @if ($tab === 'curricula' && ! $selectedCurriculum && $data['status'] !== 'unavailable')
                @php
                    $statusCounts = array_count_values(array_column($data['curricula'], 'approval_status'));
                @endphp
                <dl class="workspace-overview" aria-label="Available catalog summary">
                    <div class="overview-primary"><dt>Curriculum records</dt><dd>{{ count($data['curricula']) }}<p>Available in your catalog</p></dd></div>
                    <div><dt>Approved</dt><dd>{{ $statusCounts['approved'] ?? 0 }}<p>Official curriculum versions</p></dd></div>
                    <div><dt>For approval</dt><dd>{{ $statusCounts['submitted'] ?? 0 }}<p>Submitted for OLOI review</p></dd></div>
                    <div><dt>Program entries</dt><dd>{{ count($data['programs']) }}<p>Within your viewing scope</p></dd></div>
                </dl>
            @endif

            @if ($data['message'])
                <div
                    class="border-clsu-gold/30 bg-clsu-yellow/10 mt-6 flex items-start gap-3 rounded-xl border px-4 py-3 text-sm leading-relaxed text-ink"
                    role="status"
                >
                    <span
                        class="bg-clsu-gold mt-0.5 h-2 w-2 shrink-0 rounded-full"
                    ></span>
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
