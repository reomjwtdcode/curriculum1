@use('App\Services\Curriculum\Approval\ApprovalStatus')
@if ($selectedCurriculum)
    <button
        type="button"
        data-action="clear"
        data-field="curriculum"
        class="hover:text-cobra-green focus-visible:outline-cobra-green mb-4 inline-flex items-center gap-2 rounded-lg py-2 text-sm font-medium text-muted transition focus-visible:outline-2"
    >
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m12 5-7 7 7 7M5 12h14" /></svg>
        All curricula
    </button>
    <section
        class="panel mb-6 overflow-hidden"
        aria-labelledby="curriculum-detail-title"
    >
        <div class="p-5 sm:p-7">
            <p class="context-label">{{ $selectedCurriculum['college_name'] }}</p>
            <div class="mt-3 flex flex-wrap items-start justify-between gap-6">
                <div class="min-w-0 flex-1 basis-80">
                    <h2
                        id="curriculum-detail-title"
                        class="text-2xl leading-tight font-semibold tracking-tight text-ink sm:text-3xl"
                    >
                        {{ $selectedCurriculum['base_program_name'] ?? $selectedCurriculum['program_name'] }}
                    </h2>
                    @if ($selectedCurriculum['major_name'] ?? null)
                        <p class="text-cobra-green mt-2 text-sm font-medium">{{ $selectedCurriculum['major_name'] }}</p>
                    @endif
                    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                        <x-curriculum.status
                            :status="ApprovalStatus::of($selectedCurriculum)"
                        />
                        <span
                            class="bg-cobra-green/10 text-cobra-green rounded-full px-3 py-1.5 font-semibold"
                            >{{ ($selectedCurriculum['is_proposal'] ?? false) ? 'Proposal' : ($selectedCurriculum['version'] === null ? 'Unversioned' : 'Version '.$selectedCurriculum['version']) }}</span
                        >
                        @if ($selectedCurriculum['is_active'] ?? false)
                            <span class="bg-cobra-green rounded-full px-3 py-1.5 font-semibold text-white">Active curriculum for this program</span>
                        @endif
                        <span
                            class="rounded-full bg-stone-100 px-3 py-1.5 text-muted"
                            >{{ $selectedCurriculum['subject_count'] }} subjects</span
                        >
                        <span
                            class="px-1 py-1.5 text-muted"
                            >{{ $selectedCurriculum['effective_year'] ? 'Effective year '.$selectedCurriculum['effective_year'] : 'Effective year not set' }}</span
                        >
                    </div>
                </div>
                {{-- Actions by importance: Edit (the main action), then Compare and Change log (soft green), then the downloads (soft gold). --}}
                <div class="flex flex-wrap items-center gap-2">
                    @if ($selectedCurriculum['imported'] ?? false)
                        @can ('edit-curriculum', [$selectedCurriculum])
                            <a
                                class="button-primary"
                                href="{{ route('curricula.edit', $selectedCurriculum['id']) }}"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m16 3 5 5L9 20l-6 1 1-6L16 3ZM13 6l5 5" /></svg>
                                Edit curriculum
                            </a>
                        @endcan
                    @endif
                    <button
                        type="button"
                        data-action="compareCurriculum"
                        data-value="{{ $selectedCurriculum['id'] }}"
                        class="button-view"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16m-4-4 4 4-4 4M20 17H4m4-4-4 4 4 4" /></svg>
                        Compare
                    </button>
                    @can('view-change-log', [$selectedCurriculum])
                        <a class="button-view" href="{{ route('curricula.change-log', $selectedCurriculum['id']) }}">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 12a9 9 0 1 0 2.64-6.36L3 8M3 3v5h5M12 7v5l3 2" /></svg>
                            Change log
                        </a>
                    @endcan
                    @can('download-curriculum', [$selectedCurriculum])
                        <a class="button-download" href="{{ route('curricula.download.program-of-study', $selectedCurriculum['id']) }}" download>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3v13m-5-5 5 5 5-5M4 15v6h16v-6" /></svg>
                            Download Program of Study (PDF)
                        </a>
                        <a class="button-download" href="{{ route('curricula.download.oad-checklist', $selectedCurriculum['id']) }}" download>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3v13m-5-5 5 5 5-5M4 15v6h16v-6" /></svg>
                            Download OAD Checklist (PDF)
                        </a>
                        <div class="basis-full">
                            @include ('curriculum.shared.catalog.partials.oad-status', ['record' => $selectedCurriculum])
                        </div>
                    @endcan
                    {{-- Waiting for CHED: the Program of Study sent to CHED (the Contents Noted checklist). --}}
                    @can('download-ched-submission', [$selectedCurriculum])
                        <a class="button-download" href="{{ route('curricula.download.ched-submission', $selectedCurriculum['id']) }}" download>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3v13m-5-5 5 5 5-5M4 15v6h16v-6" /></svg>
                            Download for CHED submission (PDF)
                        </a>
                        @if (empty($selectedCurriculum['oad_details']['bor_resolution']))
                            <p class="basis-full text-sm text-muted">BOR Resolution No. not entered yet by OAD. It prints as a blank.</p>
                        @endif
                    @endcan
                </div>
            </div>
        </div>
    </section>
    {{-- The next step for everyone (submit, OLOI's decision, corrections) comes right after the header. --}}
    @include ('curriculum.shared.approval.partials.actions', ['record' => $selectedCurriculum])
    @php
        $showRemoval = auth()->user()?->can('curricula.remove') && config('curriculum.temporary_removal_enabled') && ($selectedCurriculum['imported'] ?? false);
        $showVersion = auth()->user()?->can('curricula.manage-version') && ($selectedCurriculum['imported'] ?? false)
            && ! ($selectedCurriculum['is_proposal'] ?? false) && $selectedCurriculum['version'] !== null;
        $showOadDetails = auth()->user()?->can('manage-oad-details', [$selectedCurriculum]);
    @endphp
    @if ($showRemoval || $showVersion || $showOadDetails)
        <section class="panel mb-6 overflow-hidden" aria-labelledby="admin-tools-heading">
            <div class="px-5 pt-5 pb-4 sm:px-7">
                <h3 id="admin-tools-heading" class="text-lg font-semibold text-cobra-green">Admin tools</h3>
                <p class="mt-1 text-sm text-muted">Only Admin sees these. Open a section to use it.</p>
            </div>
            @if ($showOadDetails)
                @include ('curriculum.shared.catalog.partials.oad-details', ['record' => $selectedCurriculum])
            @endif
            @if ($showVersion)
                @include ('curriculum.shared.catalog.partials.version-controls', ['record' => $selectedCurriculum])
            @endif
            @if ($showRemoval)
                <div class="border-t border-stone-100 px-5 py-4 sm:px-7">
                    @include ('curriculum.shared.catalog.partials.remove-button', ['record' => $selectedCurriculum, 'compact' => true])
                </div>
            @endif
        </section>
    @endif
    <section class="panel mb-6 p-5" aria-labelledby="curriculum-overview-heading">
        <h3 id="curriculum-overview-heading" class="text-cobra-green text-lg font-semibold">
            Curriculum overview
        </h3>
        <dl class="mt-4 grid gap-4 sm:grid-cols-3">
            <div>
                <dt class="text-sm text-muted">Curriculum total units</dt>
                <dd class="text-cobra-green mt-1 text-2xl font-semibold">
                    {{ $selectedCurriculum['total_units'] }}
                </dd>
            </div>
            <div>
                <dt class="text-sm text-muted">
                    Counted checklist entries
                </dt>
                <dd class="mt-1 text-2xl font-semibold">
                    {{ $selectedCurriculum['subject_count'] }}
                </dd>
            </div>
            <div>
                <dt class="text-sm text-muted">
                    Elective options (not counted)
                </dt>
                <dd class="mt-1 text-2xl font-semibold">
                    {{ $electiveOptionCount }}
                </dd>
            </div>
        </dl>
        <p class="mt-3 text-sm text-muted">Checklist courses and elective slots count toward the total. Elective options are choices for those slots and do not add units.</p>
        <div class="mt-5 border-t border-stone-100 pt-4">
            <h4 class="text-sm font-semibold text-ink">Program departments</h4>
            <dl class="mt-2 space-y-2 text-sm">
                @forelse ($selectedCurriculum['program_departments'] ?? [] as $programDepartment)
                    <div>
                        <dt class="font-medium">{{ $programDepartment['role'] === 'primary' ? 'Primary department' : 'Supporting department' }}</dt>
                        <dd class="text-muted">{{ $programDepartment['name'] }}</dd>
                    </div>
                @empty
                    <div><dt class="sr-only">Program departments</dt><dd class="text-muted">Not yet mapped.</dd></div>
                @endforelse
            </dl>
            <p class="mt-2 text-sm text-muted">Program departments do not determine individual subject ownership.</p>
        </div>
    </section>
    @if (($selectedCurriculum['testing'] ?? false) || ($selectedCurriculum['imported'] ?? false))
        <div class="panel mb-5 p-5 text-sm leading-relaxed">
            <h3 class="text-cobra-green font-semibold">
                {{ $selectedCurriculum['label'] }}
            </h3>
            <p class="mt-2">{{ $selectedCurriculum['source_note'] }}</p>
            <p class="mt-2 text-muted">{{ $selectedCurriculum['metadata_note'] }}</p>
            <p class="mt-3 font-semibold">{{ $selectedCurriculum['total_units'] }} checklist units - {{ $electiveOptionCount }} elective options listed separately</p>
            <p class="mt-2 text-xs break-words text-muted">Source: {{ $selectedCurriculum['source_name'] }}. "(blank)" denotes an empty printed cell; a dash is retained as printed.</p>
            @if ($selectedCurriculum['review_notes'])
                <details class="bg-clsu-yellow/10 mt-4 rounded-lg p-3">
                    <summary
                        class="text-brand-brown cursor-pointer font-semibold"
                    >
                        Source observations for review ({{ count($selectedCurriculum['review_notes']) }})
                    </summary>
                    <ul class="mt-3 list-disc space-y-2 pl-5">
                        @foreach ($selectedCurriculum['review_notes'] as $note)
                            <li>
                                Page {{ $note['page'] }}: {{ $note['message'] }}
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    @endif
    @if ($reviewChecks)
        <details
            class="border-clsu-gold/40 bg-clsu-yellow/10 text-brand-brown mb-5 rounded-lg border p-5 text-sm"
        >
            <summary class="cursor-pointer font-semibold">
                Current checklist review checks ({{ count($reviewChecks) }})
            </summary>
            <p class="mt-2">Verify these observations against the source. External prerequisites may be intentional. Original source observations above remain part of the import history.</p>
            <ul class="mt-3 space-y-4">
                @foreach ($reviewChecks as $check)
                    <li>
                        {{ $check['message'] }}
                        @if ($check['page'])
                            <span>PDF page {{ $check['page'] }}.</span>
                        @endif
                        @if ($check['anchor'])
                            <a
                                class="mt-2 inline-block font-semibold underline"
                                href="#{{ $check['anchor'] }}"
                                >Locate course</a
                            >
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
    @include ('curriculum.shared.catalog.partials.program-outcomes')
    @if ($curriculumMap ?? null)
        <section class="panel mb-5 p-5 sm:p-7" aria-labelledby="saved-curriculum-map-heading">
            <h3 id="saved-curriculum-map-heading" class="break-words text-lg font-semibold text-cobra-green">{{ $curriculumMap['heading'] }}</h3>
            <div class="curriculum-map-scroll mt-4" role="region" aria-labelledby="saved-curriculum-map-heading" tabindex="0">
                @include ('curriculum.shared.catalog.partials.curriculum-map-table', ['mapView' => $curriculumMap, 'printMap' => false])
            </div>
        </section>
    @endif
    @foreach ($curriculumSubjects as $placement => $items)
        <section class="panel mb-5">
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 px-5 py-4"
            >
                <h3 class="text-cobra-green font-semibold">{{ $placement }}</h3>
                <div class="semester-metrics">
                    <span class="text-xs text-muted"
                        >{{ $semesterSummaries[$placement]['count'] }} subjects{{ $semesterSummaries[$placement]['has_missing_units'] ? ' · Some units missing' : '' }}</span
                    >
                </div>
            </div>
            @include ('curriculum.shared.catalog.checklist-table')
            <div class="semester-total-footer">
                <span class="semester-total">
                    <strong
                        class="semester-total-value"
                        >{{ $semesterSummaries[$placement]['units'] }}</strong
                    >
                    <span class="semester-total-label">Total units</span>
                </span>
            </div>
            @include ('curriculum.shared.catalog.partials.semester-comment')
        </section>
    @endforeach
    @if ($electiveOptions->isNotEmpty())
        <h3 class="text-cobra-green mt-8 mb-2 text-xl font-semibold">
            Elective options
        </h3>
        <p class="mb-5 text-sm text-muted">Options for elective slots; these rows are excluded from checklist unit totals. Group membership and printed values are retained.</p>
        @foreach ($electiveOptions as $group => $items)
            <section class="panel mb-5">
                <h4
                    class="text-cobra-green border-b border-stone-100 px-5 py-4 text-sm font-semibold"
                >
                    {{ $group }}
                </h4>
                @include ('curriculum.shared.catalog.checklist-table')
            </section>
        @endforeach
    @endif
@else
    @php($recordCount = count($filteredCurricula))
    {{-- Results header: heading and count on the left, Sort on the right (Sort is a filter like the others). --}}
    <div class="catalog-results-header">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <h2 id="available-curricula-heading" class="text-base font-semibold text-ink">Available curricula</h2>
            <span class="text-sm text-muted">{{ $recordCount }} {{ $recordCount === 1 ? 'record' : 'records' }}</span>
        </div>
        <div class="flex items-center gap-2">
            <label for="curriculum-sort" class="text-sm text-muted">Sort</label>
            <select id="curriculum-sort" name="sort" data-filter class="control catalog-sort">
                @foreach (\App\Services\Curriculum\Catalog\ListService::SORTS as $value => $label)
                    <option value="{{ $value }}" @selected ($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <x-ui.forms.field-error field="sort" />
        </div>
    </div>
    @if ($recordCount > 0)
        {{-- A table on wide screens; each row becomes a compact card below 64rem (see .records-table). --}}
        <div class="records-table-wrap">
            <table class="records-table" aria-labelledby="available-curricula-heading">
                <thead>
                    <tr>
                        <th scope="col">Program</th>
                        <th scope="col">Status</th>
                        <th scope="col">Effective year</th>
                        <th scope="col">Version</th>
                        <th scope="col">Subjects</th>
                        <th scope="col">Last edited</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($curriculaPage as $item)
                        @php($programName = $item['base_program_name'] ?? $item['program_name'])
                        <tr>
                            <th scope="row" class="records-program">
                                <span class="records-college">{{ $item['college_name'] }}</span>
                                <span class="records-name">{{ $programName }}</span>
                                @if ($item['major_name'] ?? null)
                                    <span class="records-major">Major / Track: {{ $item['major_name'] }}</span>
                                @endif
                                @if (($item['testing'] ?? false) || ($item['imported'] ?? false))
                                    <span class="records-code">{{ $item['label'] }}</span>
                                @endif
                            </th>
                            <td data-label="Status">
                                <span class="records-status">
                                    <x-curriculum.status :status="ApprovalStatus::of($item)" />
                                    @if ($item['is_active'] ?? false)
                                        <span class="badge bg-clsu-yellow/40 text-cobra-green">Active</span>
                                    @endif
                                    <span class="records-version-note">
                                        @if ($item['is_proposal'] ?? false)
                                            Awaiting official version
                                        @elseif ($item['is_latest'])
                                            Latest version
                                        @else
                                            {{ $item['version'] === null ? 'Unversioned' : 'Earlier version' }}
                                        @endif
                                    </span>
                                </span>
                            </td>
                            <td data-label="Effective year">{{ ($item['effective_year'] ?? null) ?: 'Not set' }}</td>
                            <td data-label="Version"><span class="records-chip">{{ ($item['is_proposal'] ?? false) ? 'On approval' : ($item['version'] ?? 'Not mapped') }}</span></td>
                            <td data-label="Subjects" class="records-number">{{ $item['subject_count'] }}</td>
                            <td data-label="Last edited">
                                @if (! empty($item['edited_at']))
                                    <time datetime="{{ \Illuminate\Support\Carbon::parse($item['edited_at'])->timezone(config('curriculum.timezone'))->toDateString() }}" title="Created {{ ! empty($item['created_at']) ? \Illuminate\Support\Carbon::parse($item['created_at'])->timezone(config('curriculum.timezone'))->format('M j, Y') : 'date not recorded' }}">{{ \Illuminate\Support\Carbon::parse($item['edited_at'])->timezone(config('curriculum.timezone'))->format('M j, Y') }}</time>
                                @else
                                    Not recorded
                                @endif
                            </td>
                            <td class="records-actions">
                                <button
                                    type="button"
                                    data-action="openCurriculum"
                                    data-value="{{ $item['id'] }}"
                                    class="button-text"
                                >
                                    View<span class="sr-only"> {{ $programName }}{{ ($item['major_name'] ?? null) ? ', '.$item['major_name'] : '' }}</span>
                                </button>
                                <button
                                    type="button"
                                    data-action="compareCurriculum"
                                    data-value="{{ $item['id'] }}"
                                    class="button-text"
                                >
                                    Compare<span class="sr-only"> {{ $programName }}</span>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{-- 20 per page; plain ?page= links, which the catalog script turns into in-page updates. --}}
        @if ($curriculaPage->hasPages())
            <div class="catalog-card-pagination">{{ $curriculaPage->links() }}</div>
        @endif
        <p class="catalog-card-footer">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 11v5M12 8h.01" /></svg>
            {{ match ($scope) {
                'active' => 'Newest usable curriculum per program and major.',
                'latest' => 'Latest version within each effective year.',
                'proposals' => 'Curricula without a version yet; each gets one when OLOI approves it.',
                default => 'Showing current and earlier versions.',
            } }}
        </p>
    @else
        <div class="catalog-empty">
                @if ($data['status'] === 'unavailable')
                    <h3 class="text-cobra-green text-lg font-semibold">
                        Catalog temporarily unavailable
                    </h3>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-muted">Use Try again above to reload the catalog.</p>
                @else
                    <h3 class="text-cobra-green text-lg font-semibold">
                        No curricula to display
                    </h3>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-muted">{{ $data['subjects'] === [] ? 'Curriculum records will appear here once their checklists have been imported.' : ($scope === 'active' ? 'No active curriculum matches these filters. Select All versions to browse historical or unmapped records.' : 'Try another program or clear the filters to browse the available curricula.') }}</p>
                    <button
                        type="button"
                        data-action="resetFilters"
                        class="button-secondary mt-5"
                    >
                        Clear filters
                    </button>
                @endif
        </div>
    @endif
@endif
