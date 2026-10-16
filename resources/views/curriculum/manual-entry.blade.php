<main
    data-entry
    data-mode="manual"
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
            Enter a curriculum manually
        </h1>
        <p class="mt-3 max-w-3xl text-sm leading-relaxed text-slate-600">Copy the Program of Study checklist from your Contents Noted document. Choose its program, enter the subject rows, and review the totals before saving a new curriculum at version 1. A PDF is not required.</p>
        <p class="mt-2 text-xs text-slate-500">Keep this page open until you save. Unsaved entries are not retained after leaving or refreshing the page.</p>
        <a
            href="{{ route('curricula.import') }}"
            class="text-cobra-green mt-4 inline-block text-sm font-semibold hover:underline"
            >Use PDF extraction instead &rarr;</a
        >
    </header>

    <form
        data-save-form
        action="{{ route('curricula.manual.store') }}"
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
                    @include ('curriculum.partials.program-major-fields', ['selectorPrefix' => 'manual'])
                    <div>
                        <label for="manual-title" class="field-label"
                            >Curriculum name (required)</label
                        >
                        <input
                            id="manual-title"
                            name="title"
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
                    2. Program of Study rows
                </h2>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Enter codes, titles, prerequisites, and units as written. Keep blank cells and dashes distinct. Total units are calculated automatically from lecture + laboratory units, including fractions. Enter at least one numeric unit value; a blank or dash in the other cell contributes zero.</p>
                <p class="mt-2 text-sm leading-relaxed text-slate-500">Checklist courses and elective slots need a year level and semester. Use semester 3 for summer / midyear. List elective choices as <strong>Elective option</strong> with their group name; these choices do not add to checklist totals.</p>
                <p class="mt-2 text-sm leading-relaxed text-slate-500">Choose prerequisite subjects from earlier semesters in this checklist. Select multiple subjects when required, and use the text field for specific requirements such as year standing or instructor consent.</p>
                @if ($errors->any())
                    <p class="text-brand-brown mt-4 text-sm font-semibold" role="alert">Check the highlighted fields. Rows with errors are opened below.</p>
                @endif
                <x-field-error field="rows" />
                <div data-rows class="mt-5 space-y-3"></div>
                <button
                    type="button"
                    data-add-row
                    class="button-secondary mt-5"
                >
                    Add subject or elective row
                </button>
            </section>

            <section
                class="panel mt-5 p-5 sm:p-7"
                aria-labelledby="manual-save-heading"
            >
                <h2
                    id="manual-save-heading"
                    class="text-cobra-green text-lg font-semibold"
                >
                    3. Review and save as version 1
                </h2>
                <p data-totals class="text-cobra-green mt-3 font-semibold" role="status"></p>
                <dl
                    data-semester-totals
                    class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                ></dl>
                <p class="mt-4 text-sm text-slate-500">Totals are calculated from the rows you entered; missing or invalid unit entries are excluded until corrected. Compare the completed totals with the document. Saving creates a new curriculum. It does not replace, approve, or activate an existing curriculum.</p>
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
                    <button type="submit" class="button-primary">
                        Save curriculum &middot; Version 1
                    </button>
                    <span hidden class="text-sm text-slate-500" role="status"
                        >Saving curriculum&hellip;</span
                    >
                </div>
            </section>
        </fieldset>
    </form>
    @include ('curriculum.partials.row-template')
</main>
