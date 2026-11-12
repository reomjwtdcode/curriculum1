<main
    data-entry
    data-mode="manual"
    @isset ($workingDraft)
        data-working-draft="{{ json_encode($workingDraft->payload) }}"
        data-working-draft-id="{{ $workingDraft->id }}"
    @endisset
    data-draft-url="{{ route('curricula.drafts.store') }}"
    @isset ($revision)
        data-revision="true"
        data-expected-revision="{{ $revision['edit_count'] ?? 0 }}"
        data-unassigned-identities="{{ json_encode($revision['unassigned_identity_keys'] ?? []) }}"
        data-initial-rows="{{ json_encode($revision['subjects'], JSON_THROW_ON_ERROR) }}"
        data-initial-outcomes="{{ json_encode($revision['program_outcomes'] ?? [], JSON_THROW_ON_ERROR) }}"
        data-initial-objectives="{{ json_encode($revision['program_objectives'] ?? [], JSON_THROW_ON_ERROR) }}"
        data-initial-map="{{ json_encode($revision['curriculum_map'] ?? [], JSON_THROW_ON_ERROR) }}"
        data-program-name="{{ $revision['base_program_name'] ?? $revision['program_id'] }}"
    @endisset
    data-college-programs="{{ json_encode($collegePrograms, JSON_THROW_ON_ERROR) }}"
    data-token="{{ $draftToken }}"
    data-majors-url="{{ route('curricula.majors') }}"
    class="mx-auto max-w-6xl px-5 py-8 sm:px-9"
>
    <a
        href="{{ url('/') }}"
        class="text-cobra-green text-sm font-semibold hover:underline"
        >&larr; Back to curriculum explorer</a
    >
    <header class="mt-6 mb-7">
        <h1 class="text-cobra-green mt-2 text-3xl font-semibold">
            {{ isset($revision) ? 'Edit draft proposal' : 'Enter a curriculum manually' }}
        </h1>
        <p class="mt-3 max-w-3xl text-sm leading-relaxed text-muted">Save your work as a draft proposal and submit it when ready. OLOI approval creates the official curriculum version.</p>
        <p class="mt-2 text-xs text-muted">Keep this page open until you save. Unsaved entries are not retained after leaving or refreshing the page.</p>
        <a
            href="{{ route('curricula.import') }}"
            class="text-cobra-green mt-4 inline-block text-sm font-semibold hover:underline"
            >Use PDF extraction instead &rarr;</a
        >
    </header>

    <nav class="entry-steps" aria-label="Curriculum entry sections">
        <a href="#manual-program-heading"><span>1</span> Curriculum details</a>
        <a href="#outcomes-heading"><span>2</span> Program components</a>
        <a href="#curriculum-map-heading"><span>3</span> Curriculum map</a>
        <a href="#manual-rows-heading"><span>4</span> Subjects and electives</a>
        <a href="#manual-save-heading"><span>5</span> Review and save</a>
    </nav>

    <form
        data-save-form
        action="{{ isset($revision) ? route('curricula.revisions.store', $revision['id']) : route('curricula.manual.store') }}"
        method="post"
    >
        @csrf
        <x-field-error field="draftToken" />
        <fieldset class="min-w-0">
            <section
                class="panel p-5 sm:p-7"
                aria-labelledby="manual-program-heading"
            >
                <h2
                    id="manual-program-heading"
                    class="text-cobra-green text-lg font-semibold"
                >
                    1. Curriculum details
                </h2>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    @isset ($revision)
                        <div class="sm:col-span-2">
                            <p class="field-label">Program / Major</p>
                            <p>{{ $revision['base_program_name'] ?? $revision['program_id'] }} {{ $revision['major_name'] ?? '' }}</p>
                            <input
                                type="hidden"
                                name="program"
                                value="{{ $revision['base_program_id'] ?? $revision['program_id'] }}"
                            />
                            <input
                                type="hidden"
                                name="major"
                                value="{{ $revision['major_key'] ?? '' }}"
                            />
                        </div>
                    @else
                        <div class="sm:col-span-2">
                            <x-searchable-select
                                id="manual-college"
                                label="College (required)"
                                model="college"
                                :options="$collegeOptions"
                                placeholder="Choose a college"
                            />
                        </div>
                        @include ('curriculum.shared.entry.partials.program-major-fields', ['selectorPrefix' => 'manual'])
                    @endisset
                    <div>
                        <label for="manual-title" class="field-label"
                            >Curriculum name (required)</label
                        >
                        <input
                            id="manual-title"
                            name="title"
                            value="{{ $revision['label'] ?? '' }}"
                            class="control"
                            maxlength="180"
                            placeholder="Name from the Contents Noted document"
                            aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}"
                            aria-describedby="title-error"
                        />
                        <x-field-error field="title" />
                    </div>
                    <div>
                        <label for="manual-year" class="field-label"
                            >Effective year (optional)</label
                        >
                        <input
                            id="manual-year"
                            name="effectiveYear"
                            value="{{ $revision['effective_year'] ?? '' }}"
                            class="control"
                            maxlength="40"
                            placeholder="Enter only if confirmed"
                            aria-invalid="{{ $errors->has('effectiveYear') ? 'true' : 'false' }}"
                            aria-describedby="manual-year-help effectiveYear-error"
                        />
                        <p id="manual-year-help" class="mt-2 text-xs text-muted">Leave blank if unconfirmed. Do not use the document date as an assumed effective year.</p>
                        <x-field-error field="effectiveYear" />
                    </div>
                    <div>
                        <label for="manual-reference" class="field-label"
                            >Source document name or reference (optional)</label
                        >
                        <input
                            id="manual-reference"
                            name="sourceReference"
                            value="{{ $revision['source']['reference'] ?? '' }}"
                            @readonly (isset($revision))
                            class="control"
                            maxlength="255"
                            placeholder="e.g. Contents Noted after CHEDRO review"
                            aria-invalid="{{ $errors->has('sourceReference') ? 'true' : 'false' }}"
                            aria-describedby="sourceReference-error"
                        />
                        <x-field-error field="sourceReference" />
                    </div>
                </div>
            </section>

            @include ('curriculum.shared.entry.partials.program-outcomes')
            @include ('curriculum.shared.entry.partials.curriculum-map')

            <section
                class="panel mt-5 p-5 sm:p-7"
                aria-labelledby="manual-rows-heading"
            >
                <h2
                    id="manual-rows-heading"
                    class="text-cobra-green text-lg font-semibold"
                >
                    4. Subjects by year and semester
                </h2>
                <p data-selection-lock role="status" class="mt-4 rounded-lg border border-clsu-gold/40 bg-clsu-yellow/10 p-4 text-sm text-brand-brown">Select a college and program in Curriculum details before building the checklist.</p>
                <fieldset data-entry-controls disabled class="min-w-0">
                @isset ($revision)
                    <p class="mt-3 text-sm text-muted">Choose a subject from its semester card to open the editor. Apply your changes, then save the draft proposal.</p>
                @else
                    <p class="mt-3 text-sm text-muted">Start with Year 1 below. Add subjects inside its semester, then use Add semester or Add year to continue.</p>
                @endisset
                <p class="mt-2 text-sm text-muted">Open a year and semester to review its subjects. Completed sections collapse when you move elsewhere. To move a subject, change Year level and Semester in its editor.</p>
                @include ('curriculum.shared.entry.partials.subject-toolbar')
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <div class="flex-1">
                        <label for="editor-search" class="field-label"
                            >Find a subject</label
                        >
                        <input
                            id="editor-search"
                            data-editor-search
                            type="search"
                            class="control"
                            placeholder="Search by code or title"
                        />
                    </div>
                    <button
                        type="button"
                        data-editor-collapse
                        class="button-secondary"
                    >
                        Collapse all sections
                    </button>
                </div>
                <p data-editor-results class="mt-2 text-xs text-muted" role="status"></p>
                <details class="mt-3 text-sm text-muted">
                    <summary class="cursor-pointer underline">
                        Help with units, electives and prerequisites
                    </summary>
                    <p class="mt-3 text-sm leading-relaxed text-muted">Enter codes, titles, and prerequisites as written. Units must be whole numbers from 0 to 12, using at most two digits. Total units are calculated from lecture + laboratory units and cannot exceed 12. Enter both components explicitly, using 0 when there are no units. Blank unit fields cannot be saved. Check zero values before saving.</p>
                    <p class="mt-2 text-sm leading-relaxed text-muted">Checklist courses and elective slots need a year level and semester. Use semester 3 for summer / midyear. List elective choices as <strong>Elective option</strong> with their group name; these choices do not add to checklist totals.</p>
                    <p class="mt-2 text-sm leading-relaxed text-muted">Choose prerequisite subjects from earlier semesters in this checklist. Select multiple subjects when required, and use the text field for specific requirements such as year standing or instructor consent.</p>
                </details>
                @if ($errors->any())
                    <p class="text-brand-brown mt-4 text-sm font-semibold" role="alert">Check the highlighted fields. Rows with errors are opened below.</p>
                @endif
                <x-field-error field="rows" />
                <div data-rows class="mt-5 space-y-3"></div>
                </fieldset>
            </section>

            <section
                class="panel mt-5 p-5 sm:p-7"
                aria-labelledby="manual-save-heading"
            >
                <h2
                    id="manual-save-heading"
                    class="text-cobra-green text-lg font-semibold"
                >
                    5. Review and save draft proposal
                </h2>
                <fieldset data-entry-controls disabled class="min-w-0">
                <p data-totals class="text-cobra-green mt-3 font-semibold" role="status"></p>
                <dl
                    data-semester-totals
                    class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                ></dl>
                <p class="mt-4 text-sm text-muted">Compare the completed totals with the document. Draft saves do not assign a version number. Submit the reviewed proposal to OLOI to request approval.</p>
                <label
                    class="mt-5 flex items-start gap-3 text-sm text-ink"
                >
                    <input
                        type="checkbox"
                        name="reviewed"
                        class="accent-cobra-green mt-1 h-4 w-4 shrink-0"
                        aria-describedby="reviewed-error"
                    />
                    <span
                        >I checked the selected program, PEOs, outcome statements, relationship tables, subject rows, elective
                        options, and unit totals against the Program of
                        Study.</span
                    >
                </label>
                <x-field-error field="reviewed" />
                <div class="mt-5 flex flex-wrap items-center gap-4">
                    <button
                        type="button"
                        data-save-working-draft
                        class="button-secondary"
                    >
                        Save unfinished draft
                    </button>
                    <button type="submit" class="button-primary">
                        Save reviewed proposal
                    </button>
                    <span hidden class="text-sm text-muted" role="status"
                        >Saving curriculum&hellip;</span
                    >
                </div>
                </fieldset>
            </section>
        </fieldset>
    </form>
    @include ('curriculum.shared.entry.partials.subject-row')
</main>
