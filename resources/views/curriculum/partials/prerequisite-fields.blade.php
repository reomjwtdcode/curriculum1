<fieldset data-prerequisite-group tabindex="-1" class="min-w-0">
    <legend class="field-label">Prerequisite subjects</legend>
    <div data-prerequisite-selected class="mb-2 flex flex-wrap gap-2"></div>
    <details class="rounded-lg border border-stone-200 bg-white p-3">
        <summary
            data-prerequisite-count
            class="text-cobra-green cursor-pointer text-sm"
        >
            Choose earlier subjects (0 selected)
        </summary>
        <label data-prerequisite-search-label class="sr-only"
            >Search earlier subjects</label
        >
        <input
            type="search"
            data-prerequisite-search
            class="control mt-3"
            placeholder="Search by code or title"
            autocomplete="off"
        />
        <div
            data-prerequisite-choices
            class="mt-2 max-h-48 overflow-y-auto overscroll-contain"
        ></div>
        <p data-prerequisite-empty class="mt-2 text-xs text-slate-500">No matching subjects from earlier semesters.</p>
        <template data-prerequisite-choice-template>
            <label
                class="flex cursor-pointer items-start gap-2 py-2 text-sm text-slate-700"
            >
                <input
                    type="checkbox"
                    data-prerequisite-choice
                    class="accent-cobra-green mt-1 h-4 w-4 shrink-0"
                />
                <span class="whitespace-normal"></span>
            </label>
        </template>
    </details>
    <p data-prerequisite-help class="mt-2 text-xs text-slate-500"></p>
    <p data-prerequisite-warning class="text-brand-brown mt-2 text-xs" role="alert" hidden>A selected subject is missing or no longer in an earlier semester. Remove it or correct the placement before saving.</p>
    <p data-error class="text-brand-brown mt-2 text-xs" role="alert" hidden></p>
    <label data-row-label="prerequisite_text" class="field-label mt-3"
        >Specific prerequisite requirements (optional)</label
    >
    <textarea
        data-row-field="prerequisite_text"
        class="control whitespace-pre-wrap"
        rows="2"
        maxlength="2000"
        placeholder="e.g. Third-year standing or consent of instructor"
    ></textarea>
</fieldset>
