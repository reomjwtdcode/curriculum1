<main
    data-entry
    data-mode="pdf"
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
            Import a curriculum
        </h1>
        <p class="mt-3 max-w-3xl text-sm leading-relaxed text-muted">Choose a program and upload its curriculum document (Contents Noted). Review the extracted checklist and save a draft proposal. OLOI approval creates official Version 1.</p>
        <a
            href="{{ route('curricula.create') }}"
            class="text-cobra-green mt-4 inline-block text-sm font-semibold hover:underline"
            >Different document format? Enter the checklist manually &rarr;</a
        >
    </header>

    <form
        data-extract-form
        action="{{ route('curricula.extract') }}"
        method="post"
        enctype="multipart/form-data"
        class="panel p-5 sm:p-7"
    >
        @csrf
        <h2 id="import-program-heading" class="text-cobra-green text-lg font-semibold">
            1. Choose the program and document
        </h2>
        <p data-selection-lock role="status" class="mt-4 text-sm text-brand-brown">Select a college and program before extracting the checklist.</p>
        <fieldset class="mt-5 grid gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <x-searchable-select
                    id="import-college"
                    label="College (required)"
                    model="college"
                    :options="$collegeOptions"
                    placeholder="Choose a college"
                />
            </div>
            @include ('curriculum.shared.entry.partials.program-major-fields', ['selectorPrefix' => 'import'])
            <div>
                <label for="import-title" class="field-label"
                    >Curriculum name (required)</label
                >
                <input
                    id="import-title"
                    name="title"
                    class="control"
                    maxlength="180"
                    placeholder="e.g. BSIT curriculum after CHEDRO review"
                    aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}"
                    aria-describedby="title-error"
                />
                <x-field-error field="title" />
            </div>
            <div>
                <label for="import-year" class="field-label"
                    >Effective year (optional)</label
                >
                <input
                    id="import-year"
                    name="effectiveYear"
                    class="control"
                    maxlength="40"
                    placeholder="Enter only if confirmed"
                    aria-describedby="year-help effectiveYear-error"
                />
                <p id="year-help" class="mt-2 text-xs text-muted">Leave blank if unconfirmed. The document date is not automatically its effective year.</p>
                <x-field-error field="effectiveYear" />
            </div>
            <div>
                <label for="curriculum-pdf" class="field-label"
                    >Curriculum PDF (required)</label
                >
                <input
                    id="curriculum-pdf"
                    type="file"
                    name="pdf"
                    accept=".pdf,application/pdf"
                    class="control pdf-file-control cursor-pointer"
                    aria-describedby="pdf-help pdf-naming-help pdf-name-example pdf-error"
                    aria-invalid="{{ $errors->has('pdf') ? 'true' : 'false' }}"
                />
                <p id="pdf-help" class="mt-2 text-xs text-muted">PDF with selectable text, up to 2 MB and 150 pages. The full document is retained privately.</p>
                <div
                    class="mt-3 rounded-lg border border-stone-200 bg-stone-50 p-3 text-sm"
                >
                    <p id="pdf-naming-help"><strong>Before uploading:</strong> Include the full selected program name in the filename. If you select a major, also include “major in” and its name. Capitalization does not matter; spaces, underscores and hyphens are interchangeable. You may add a year or revision label.</p>
                    <p id="pdf-name-example" data-filename-example class="text-cobra-green mt-2 font-semibold break-words" role="status">Select a program to see its filename example.</p>
                    <p class="mt-2 text-xs text-muted">A matching filename does not verify the document’s contents. Review the extracted checklist before saving.</p>
                </div>

                <x-field-error field="pdf" />
            </div>
            <details
                class="sm:col-span-2"
                @if ($errors->has('startPage') || $errors->has('endPage')) open @endif
            >
                <summary
                    class="text-cobra-green cursor-pointer text-sm font-semibold"
                >
                    Optional: specify Program of Study pages
                </summary>
                <p class="mt-3 mb-3 text-xs text-muted">Leave both blank for automatic detection. Use the PDF viewer's page numbers and include continuation pages and elective lists.</p>
                <div class="grid max-w-md grid-cols-2 gap-4">
                    <div>
                        <label for="start-page" class="field-label"
                            >First page</label
                        >
                        <input
                            id="start-page"
                            type="number"
                            name="startPage"
                            min="1"
                            max="150"
                            class="control"
                            aria-describedby="startPage-error"
                        />
                        <x-field-error field="startPage" />
                    </div>
                    <div>
                        <label for="end-page" class="field-label"
                            >Last page</label
                        >
                        <input
                            id="end-page"
                            type="number"
                            name="endPage"
                            min="1"
                            max="150"
                            class="control"
                            aria-describedby="endPage-error"
                        />
                        <x-field-error field="endPage" />
                    </div>
                </div>
            </details>
        </fieldset>
        <div class="mt-6 flex flex-wrap items-center gap-4">
            <button type="submit" class="button-primary">
                Extract Program of Study
            </button>
            <span hidden class="text-sm text-muted" role="status"
                >Reading the checklist. This may take up to a
                minute&hellip;</span
            >
        </div>
    </form>

    <div data-review-panel hidden>
        <x-field-error field="draftToken" />
        <form
            data-save-form
            action="{{ route('curricula.imports.store') }}"
            method="post"
            class="mt-7"
        >
            @csrf
            <nav class="entry-steps" aria-label="Curriculum import sections">
                <a href="#import-program-heading"><span>1</span> Program and document</a>
                <a href="#outcomes-heading"><span>2</span> Program components</a>
                <a href="#curriculum-map-heading"><span>3</span> Curriculum map</a>
                <a href="#review-heading"><span>4</span> Review subjects</a>
                <a href="#save-heading"><span>5</span> Review and save</a>
            </nav>
            <fieldset class="min-w-0">
                @include ('curriculum.shared.entry.partials.program-outcomes')
                @include ('curriculum.shared.entry.partials.curriculum-map')
                <section
                    class="panel p-5 sm:p-7"
                    aria-labelledby="review-heading"
                >
                    <h2
                        id="review-heading"
                        class="text-cobra-green text-lg font-semibold"
                    >
                        4. Review the extracted checklist
                    </h2>
                    <p data-preview-pages class="mt-3 text-sm text-muted"></p>
                    <p data-totals class="text-cobra-green mt-2 font-semibold" role="status"></p>
                    <div
                        data-semester-totals
                        class="mt-3 grid gap-3 sm:grid-cols-2"
                    ></div>
                    <p class="mt-3 text-sm leading-relaxed text-muted">Review the subjects by semester against your PDF. Choose Edit to correct a subject before saving. Nothing is confirmed until you review and save below.</p>
                    @include ('curriculum.shared.entry.partials.subject-toolbar')
                    <p class="mt-3 text-sm text-muted">Open a year and semester to review its subjects. Change Year level and Semester in a subject editor to move it.</p>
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
                            Help with source values and prerequisites
                        </summary>
                        <p class="mt-2">Retain spelling as printed. Before saving, correct unit values to whole numbers from 0 to 12, with at most two digits. Decimal values, dashes, and special characters are not accepted as units. Summer / midyear uses semester 3.</p>
                        <p class="mt-2 text-sm leading-relaxed text-muted">Prerequisite subjects can be selected from earlier semesters in this checklist. Extracted prerequisite text remains in the specific requirements field for review; keep any standing, consent, or alternative-subject conditions there.</p>
                    </details>
                    <ul
                        data-review-notes
                        class="text-brand-brown mt-4 list-disc space-y-2 pl-5 text-sm"
                    ></ul>
                    @if ($errors->any())
                        <p class="text-brand-brown mt-4 text-sm font-semibold" role="alert">Check the highlighted fields. Open the rows below to see their errors.</p>
                    @endif
                    <x-field-error field="rows" />
                    <div data-rows class="mt-5 space-y-3"></div>
                </section>
                <section
                    class="panel mt-5 p-5 sm:p-7"
                    aria-labelledby="save-heading"
                >
                    <h2
                        id="save-heading"
                        class="text-cobra-green text-lg font-semibold"
                    >
                        5. Save draft proposal
                    </h2>
                    <p class="mt-2 text-sm text-muted">This creates a new curriculum for the selected program. It does not replace, approve, or activate an existing curriculum.</p>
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
                            >I checked the program, PEOs, outcome statements, relationship tables, checklist rows, elective
                            options, and unit totals against the uploaded
                            PDF.</span
                        >
                    </label>
                    <x-field-error field="reviewed" />
                    <div class="mt-5 flex items-center gap-4">
                        <button
                            type="button"
                            data-save-working-draft
                            class="button-secondary"
                        >
                            Save unfinished draft
                        </button>
                        <button type="submit" class="button-primary">
                            Save draft proposal
                        </button>
                        <span
                            hidden
                            class="text-sm text-muted"
                            role="status"
                            >Saving curriculum&hellip;</span
                        >
                    </div>
                </section>
            </fieldset>
        </form>
    </div>
    @include ('curriculum.shared.entry.partials.subject-row')
</main>
