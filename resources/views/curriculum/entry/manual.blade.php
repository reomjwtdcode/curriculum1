<main
    data-entry
    data-mode="manual"
    @isset($workingDraft)
        data-working-draft="{{ json_encode($workingDraft->payload) }}"
        data-working-draft-id="{{ $workingDraft->id }}"
    @endisset
    data-draft-url="{{ route('curricula.drafts.store') }}"
    @isset ($revision)
        data-revision="true"
        data-initial-rows="{{ json_encode($revision['subjects'], JSON_THROW_ON_ERROR) }}"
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
        <p class="eyebrow">CLSU &middot; Curriculum</p>
        <h1 class="text-cobra-green mt-2 text-3xl font-semibold">
            {{ isset($revision) ? 'Edit curriculum · Version '.($revision['version'] + 1) : 'Enter a curriculum manually' }}
        </h1>
        <p class="mt-3 max-w-3xl text-sm leading-relaxed text-slate-600">{{ isset($revision) ? 'Review your changes and save a new version. The previous version and original source document are preserved.' : 'Copy the Program of Study checklist from your Contents Noted document. Choose its program, enter the subject rows, and review the totals before saving a new curriculum at version 1. A PDF is not required.' }}</p>
        <p class="mt-2 text-xs text-slate-500">Keep this page open until you save. Unsaved entries are not retained after leaving or refreshing the page.</p>
        <a
            href="{{ route('curricula.import') }}"
            class="text-cobra-green mt-4 inline-block text-sm font-semibold hover:underline"
            >Use PDF extraction instead &rarr;</a
        >
    </header>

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
                                label="College"
                                model="college"
                                :options="$collegeOptions"
                                placeholder="All colleges"
                            />
                        </div>
                        @include ('curriculum.entry.partials.program-major-fields', ['selectorPrefix' => 'manual'])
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
                        <p id="manual-year-help" class="mt-2 text-xs text-slate-500">Leave blank if unconfirmed. Do not use the document date as an assumed effective year.</p>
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

            <section
                class="panel mt-5 p-5 sm:p-7"
                aria-labelledby="manual-rows-heading"
            >
                <h2
                    id="manual-rows-heading"
                    class="text-cobra-green text-lg font-semibold"
                >
                    2. Subjects by year and semester
                </h2>
                @isset ($revision)
                    <p class="mt-3 text-sm text-slate-600">Choose a subject from its semester card to open the editor. Apply your changes, then review and save the curriculum as a new version.</p>
                @else
                    <p class="mt-3 text-sm text-slate-600">Start with Year 1, Semester 1. Add its subjects below, then choose another year and semester when you are ready.</p>
                @endisset
                    <div class="mt-5 grid items-end gap-3 rounded-xl border border-stone-200 bg-stone-50 p-4 sm:grid-cols-3">
                        <div>
                            <label for="entry-placement-year" class="field-label">Year level</label>
                            <select id="entry-placement-year" data-entry-year class="control">
                                @for ($yearLevel = 1; $yearLevel <= 6; $yearLevel++)
                                    <option value="{{ $yearLevel }}">Year {{ $yearLevel }}</option>
                                @endfor
                            </select>
                        </div>
                        <div>
                            <label for="entry-placement-semester" class="field-label">Semester</label>
                            <select id="entry-placement-semester" data-entry-semester class="control">
                                <option value="1">1st Semester</option>
                                <option value="2">2nd Semester</option>
                                <option value="3">Mid Year/Summer</option>
                            </select>
                        </div>
                        <button type="button" data-add-row class="button-primary">+ Add subject</button>
                    </div>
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
                            Close all editors
                        </button>
                    </div>
                    <p data-editor-results class="mt-2 text-xs text-slate-500" role="status"></p>
                    <details class="mt-3 text-sm text-slate-500">
                        <summary class="cursor-pointer underline">
                            Help with units, electives and prerequisites
                        </summary>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Enter codes, titles, and prerequisites as written. Units must be whole numbers from 0 to 12, using at most two digits. Total units are calculated from lecture + laboratory units and cannot exceed 12. Enter both components explicitly, using 0 when there are no units. Blank unit fields cannot be saved. Check zero values before saving.</p>
                <p class="mt-2 text-sm leading-relaxed text-slate-500">Checklist courses and elective slots need a year level and semester. Use semester 3 for summer / midyear. List elective choices as <strong>Elective option</strong> with their group name; these choices do not add to checklist totals.</p>
                <p class="mt-2 text-sm leading-relaxed text-slate-500">Choose prerequisite subjects from earlier semesters in this checklist. Select multiple subjects when required, and use the text field for specific requirements such as year standing or instructor consent.</p>
                    </details>
                @if ($errors->any())
                    <p class="text-brand-brown mt-4 text-sm font-semibold" role="alert">Check the highlighted fields. Rows with errors are opened below.</p>
                @endif
                <x-field-error field="rows" />
                <div data-rows class="mt-5 space-y-3"></div>
            </section>

            <section
                class="panel mt-5 p-5 sm:p-7"
                aria-labelledby="manual-save-heading"
            >
                <h2
                    id="manual-save-heading"
                    class="text-cobra-green text-lg font-semibold"
                >
                    3. Review and save as version {{ isset($revision) ? $revision['version'] + 1 : 1 }}
                </h2>
                <p data-totals class="text-cobra-green mt-3 font-semibold" role="status"></p>
                <dl
                    data-semester-totals
                    class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                ></dl>
                <p class="mt-4 text-sm text-slate-500">Totals are calculated from the rows you entered; missing or invalid unit entries are excluded until corrected. Compare the completed totals with the document. {{ isset($revision) ? 'Saving creates the next version and preserves previous versions.' : 'Saving creates a new curriculum.' }} Saving does not approve or activate a curriculum.</p>
                <label
                    class="mt-5 flex items-start gap-3 text-sm text-slate-700"
                >
                    <input
                        type="checkbox"
                        name="reviewed"
                        class="accent-cobra-green mt-1 h-4 w-4 shrink-0"
                        aria-describedby="reviewed-error"
                    />
                    <span
                        >I checked the selected program, subject rows, elective
                        options, and unit totals against the Program of
                        Study.</span
                    >
                </label>
                <x-field-error field="reviewed" />
                <div class="mt-5 flex flex-wrap items-center gap-4">
                    @if (!isset($revision))
                        <button type="button" data-save-working-draft class="button-secondary">Save unfinished draft</button>
                    @endif
                    <button type="submit" class="button-primary">
                        Save curriculum &middot; Version {{ isset($revision) ? $revision['version'] + 1 : 1 }}
                    </button>
                    <span hidden class="text-sm text-slate-500" role="status"
                        >Saving curriculum&hellip;</span
                    >
                </div>
            </section>
        </fieldset>
    </form>
    @include ('curriculum.entry.partials.subject-row')
</main>
