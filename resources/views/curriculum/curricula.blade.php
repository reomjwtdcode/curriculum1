@if ($selectedCurriculum)
    @include ('curriculum.partials.remove-button', ['record' => $selectedCurriculum])
    <button
        type="button"
        data-action="clear"
        data-field="curriculum"
        class="text-cobra-green mb-5 text-sm font-medium hover:underline"
    >
        ← Back to curricula
    </button>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="eyebrow">{{ $selectedCurriculum['college_name'] }}</p>
            <h2 class="mt-2 text-2xl font-semibold text-slate-900">
                {{ $selectedCurriculum['base_program_name'] ?? $selectedCurriculum['program_name'] }}
            </h2>
            @if ($selectedCurriculum['major_name'] ?? null)
                <p class="text-cobra-green mt-2 text-sm font-semibold">Major / Track: {{ $selectedCurriculum['major_name'] }}</p>
            @endif
            <p class="mt-2 text-sm text-slate-500">Effective year {{ $selectedCurriculum['effective_year'] ?? 'not mapped' }} <span class="mx-2">·</span> {{ $selectedCurriculum['version'] === null ? 'Unversioned' : 'Version '.$selectedCurriculum['version'] }} <span class="mx-2">·</span> {{ $selectedCurriculum['subject_count'] }} subjects</p>
        </div>
        <div class="flex flex-wrap gap-3">
            @if (config('curriculum_publication.catalog') && ($selectedCurriculum['imported'] ?? false))
                @can ('import-curricula')
                    <a
                        class="button-primary"
                        href="{{ route('curricula.edit', $selectedCurriculum['id']) }}"
                        >Edit curriculum</a
                    >
                @endcan
            @endif
            <button
                type="button"
                data-action="compareCurriculum"
                data-value="{{ $selectedCurriculum['id'] }}"
                class="button-primary"
            >
                Compare this curriculum →
            </button>
        </div>
    </div>
    @if ($selectedCurriculum['is_active'] ?? false)
        <p class="text-cobra-green mb-4 text-sm font-semibold">Active curriculum for this program</p>
    @endif
    @if (($selectedCurriculum['testing'] ?? false) || ($selectedCurriculum['imported'] ?? false))
        <div class="panel mb-5 p-5 text-sm leading-relaxed">
            <h3 class="text-cobra-green font-semibold">
                {{ $selectedCurriculum['label'] }}
            </h3>
            <p class="mt-2">{{ $selectedCurriculum['source_note'] }}</p>
            <p class="mt-2 text-slate-500">{{ $selectedCurriculum['metadata_note'] }}</p>
            <p class="mt-2 text-slate-500">{{ $selectedCurriculum['program_department'] ?? 'Subject department ownership is unassigned.' }}</p>
            <p class="mt-3 font-semibold">{{ $selectedCurriculum['total_units'] }} checklist units - {{ $electiveOptionCount }} elective options listed separately</p>
            <p class="mt-2 text-xs break-words text-slate-500">Source: {{ $selectedCurriculum['source_name'] }}. "(blank)" denotes an empty printed cell; a dash is retained as printed.</p>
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
    @foreach ($curriculumSubjects as $placement => $items)
        <section class="panel mb-5">
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 px-5 py-4"
            >
                <h3 class="text-cobra-green font-semibold">{{ $placement }}</h3>
                <span class="text-xs text-slate-500"
                    >{{ $semesterSummaries[$placement]['count'] }} subjects · {{ $semesterSummaries[$placement]['units'] }} recorded
                    units{{ $semesterSummaries[$placement]['has_missing_units'] ? ' (some units missing)' : '' }}</span
                >
            </div>
            @include ('curriculum.checklist-table')
        </section>
    @endforeach
    @if ($electiveOptions->isNotEmpty())
        <h3 class="text-cobra-green mt-8 mb-2 text-xl font-semibold">
            Elective options
        </h3>
        <p class="mb-5 text-sm text-slate-500">Options for elective slots; these rows are excluded from checklist unit totals. Group membership and printed values are retained.</p>
        @foreach ($electiveOptions as $group => $items)
            <section class="panel mb-5">
                <h4
                    class="text-cobra-green border-b border-stone-100 px-5 py-4 text-sm font-semibold"
                >
                    {{ $group }}
                </h4>
                @include ('curriculum.checklist-table')
            </section>
        @endforeach
    @endif
@else
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-slate-800">
            Available curricula
            <span class="ml-2 text-sm font-normal text-slate-400"
                >{{ count($filteredCurricula) }} records</span
            >
        </h2>
        <p class="text-xs text-slate-500">{{ $scope === 'active' ? 'Explicitly selected active curriculum per program' : ($scope === 'latest' ? 'Latest version within each effective year' : 'Showing current and earlier versions') }}</p>
    </div>
    <div class="grid gap-5 xl:grid-cols-2">
        @forelse ($filteredCurricula as $item)
            <article
                class="panel border-t-clsu-green flex flex-col border-t-4 p-6"
            >
                <div class="flex items-center justify-between gap-3">
                    <p class="eyebrow">{{ str_replace('College of ', '', $item['college_name']) }}</p>
                    @if ($item['is_active'] ?? false)
                        <span class="badge bg-clsu-yellow/40 text-cobra-green"
                            >Active</span
                        >
                    @endif
                    @if ($item['is_latest'])
                        <span class="badge badge-latest">Latest</span>
                    @else
                        <span
                            class="badge bg-stone-100 text-slate-600"
                            >{{ $item['version'] === null ? 'Unversioned' : 'Earlier version' }}</span
                        >
                    @endif
                </div>
                <h3
                    class="mt-4 mb-4 text-lg leading-snug font-semibold text-slate-900"
                >
                    {{ $item['base_program_name'] ?? $item['program_name'] }}
                </h3>
                @if ($item['major_name'] ?? null)
                    <p class="text-cobra-green mb-4 text-sm font-semibold">Major / Track: {{ $item['major_name'] }}</p>
                @endif
                @if ($item['testing'] ?? false)
                    <p class="text-brand-brown mb-4 text-sm font-semibold">{{ $item['label'] }}</p>
                @endif
                @if ($item['imported'] ?? false)
                    <p class="text-cobra-green mb-4 text-sm font-semibold">{{ $item['label'] }}</p>
                @endif
                <dl
                    class="mb-5 grid grid-cols-3 gap-3 border-t border-stone-100 pt-4"
                >
                    <div>
                        <dt class="text-xs text-slate-400">Effective year</dt>
                        <dd class="mt-1 text-sm font-semibold">
                            {{ $item['effective_year'] ?? 'Not mapped' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400">Version</dt>
                        <dd class="mt-1 text-sm font-semibold">
                            {{ $item['version'] ?? 'Not mapped' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400">Subjects</dt>
                        <dd class="mt-1 text-sm font-semibold">
                            {{ $item['subject_count'] }}
                        </dd>
                    </div>
                </dl>
                <div class="mt-auto flex items-center justify-between gap-3">
                    <button
                        type="button"
                        data-action="openCurriculum"
                        data-value="{{ $item['id'] }}"
                        class="button-primary"
                    >
                        View curriculum →</button
                    ><button
                        type="button"
                        data-action="compareCurriculum"
                        data-value="{{ $item['id'] }}"
                        class="text-cobra-green text-sm font-semibold hover:underline"
                    >
                        Compare
                    </button>
                </div>
                @include ('curriculum.partials.remove-button', ['record' => $item])
            </article>
        @empty
            <div class="panel col-span-full px-6 py-14 text-center">
                @if ($data['status'] === 'unavailable')
                    <h3 class="text-cobra-green text-lg font-semibold">
                        Catalog temporarily unavailable
                    </h3>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-slate-500">Use Try again above to reload the catalog.</p>
                @else
                    <h3 class="text-cobra-green text-lg font-semibold">
                        No curricula to display
                    </h3>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-slate-500">{{ $data['subjects'] === [] ? 'Curriculum records will appear here once their checklists have been imported.' : ($scope === 'active' ? 'No active curriculum matches these filters. Select All versions to browse historical or unmapped records.' : 'Try another program or clear the filters to browse the available curricula.') }}</p>
                    <button
                        type="button"
                        data-action="resetFilters"
                        class="button-secondary mt-5"
                    >
                        Clear filters
                    </button>
                @endif
            </div>
        @endforelse
    </div>
@endif
