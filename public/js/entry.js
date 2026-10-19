import { request, feedback, clearErrors, showErrors } from "./http.js";
import { initializeSelects, refreshSelect } from "./searchable-select.js";
import { blankRow, checklistSummary, updateRow } from "./checklist.js";
import {
    preparePrerequisites,
    renderPrerequisites,
    filterPrerequisites,
} from "./prerequisites.js";

export function initializeEntry() {
    const root = document.querySelector("[data-entry]");
    if (!root) return;
    const manual = root.dataset.mode === "manual";
    const saveForm = root.querySelector("[data-save-form]");
    const extractForm = root.querySelector("[data-extract-form]");
    const rowList = root.querySelector("[data-rows]");
    const template = root.querySelector("[data-row-template]");
    const program = root.querySelector('[name="program"]');
    const college = root.querySelector('[name="college"]');
    const collegePrograms = JSON.parse(root.dataset.collegePrograms || "[]");
    const major = root.querySelector('[name="major"]');
    const reviewed = root.querySelector('[name="reviewed"]');
    const majorHelp = root.querySelector("[data-major-help]");
    const pdf = root.querySelector('input[name="pdf"]');
    let rows = manual ? [preparePrerequisites(blankRow())] : [];
    let token = root.dataset.token;
    let pages = [];
    let busy = false;
    let loadingMajors = false;
    let majorsReady = true;
    let majorRequest;
    let majorSequence = 0;

    function resetReview() {
        reviewed.checked = false;
    }
    function updateFileSelection() {
        if (!pdf) return;
        const selected = Boolean(pdf.files?.length);
        pdf.dataset.fileSelected = String(selected);
        pdf.title = selected
            ? "Click to choose a different PDF"
            : "Choose a curriculum PDF";
    }
    function invalidatePreview() {
        if (manual) return;
        token = "";
        pages = [];
        rows = [];
        root.querySelector("[data-review-panel]").hidden = true;
        rowList.replaceChildren();
    }
    function setBusy(value, message = "") {
        busy = value;
        root.setAttribute("aria-busy", String(value));
        // Freeze edits during saves so the confirmed snapshot cannot change mid-request.
        root.querySelectorAll("fieldset").forEach((fieldset) => {
            fieldset.disabled = value;
        });
        root.querySelectorAll('button[type="submit"]').forEach((button) => {
            button.disabled = value || loadingMajors || !majorsReady;
        });
        feedback(message);
    }
    function totals() {
        const summary = checklistSummary(rows);
        const format = (value) => String(Number(value.toFixed(6)));
        root.querySelector("[data-totals]").textContent =
            `${summary.count} checklist entries · ${format(summary.units)} units · ${summary.options} elective options${summary.missing ? ` · ${summary.missing} unit entries need correction` : ""}`;
        const target = root.querySelector("[data-semester-totals]");
        target.replaceChildren();
        for (const [placement, units] of summary.semesters) {
            const item = document.createElement("div");
            item.className =
                "rounded-lg bg-stone-50 p-3 text-sm text-cobra-green";
            item.textContent = `${placement}: ${format(units)} units`;
            target.append(item);
        }
    }
    function summary(node, row, index) {
        node.querySelector("[data-row-summary]").textContent =
            `Row ${index + 1} · ${row.code ?? ""} · ${row.title ?? ""} · ${row.units ?? ""} units`;
    }
    function renderRows(openIndex = null) {
        const open = new Set(
            [...rowList.querySelectorAll("[data-row]")].flatMap(
                (node, index) => (node.open ? [index] : []),
            ),
        );
        rowList.replaceChildren();
        rows.forEach((row, index) => {
            const fragment = template.content.cloneNode(true);
            const details = fragment.querySelector("[data-row]");
            details.dataset.index = index;
            details.open = openIndex === index || open.has(index) || !row.code;
            summary(details, row, index);
            fragment.querySelectorAll("[data-row-field]").forEach((input) => {
                const field = input.dataset.rowField;
                input.name = `rows.${index}.${field}`;
                input.id = `row-${index}-${field}`;
                input.value = row[field] ?? "";
                input.setAttribute(
                    "aria-describedby",
                    `rows.${index}.${field}-error`,
                );
                fragment.querySelector(`[data-row-label="${field}"]`).htmlFor =
                    input.id;
                const error = document.createElement("p");
                error.id = `rows.${index}.${field}-error`;
                error.dataset.error = `rows.${index}.${field}`;
                error.className = "mt-2 text-xs text-brand-brown";
                error.setAttribute("role", "alert");
                error.hidden = true;
                input.after(error);
            });
            rowList.append(fragment);
            renderPrerequisites(details, row, rows, index);
        });
        if (!rows.length) {
            const empty = document.createElement("p");
            empty.textContent =
                "No rows yet. Add a checklist course or elective slot to begin.";
            rowList.append(empty);
        }
        totals();
    }
    function refreshPrerequisites() {
        rowList.querySelectorAll("[data-row]").forEach((node) => {
            const index = Number(node.dataset.index);
            renderPrerequisites(node, rows[index], rows, index);
        });
    }
    function resetMajor() {
        major.replaceChildren(
            new Option(
                program.value
                    ? "No majors or tracks listed"
                    : "Choose a program first",
                "",
            ),
        );
        major.disabled = true;
        refreshSelect(major.closest("[data-searchable-select]"));
    }
    async function loadMajors() {
        majorRequest?.abort();
        const current = ++majorSequence;
        resetMajor();
        loadingMajors = Boolean(program.value);
        majorsReady = !program.value;
        setBusy(busy);
        if (!program.value) return;
        majorRequest = new AbortController();
        majorHelp.textContent = "Loading majors and tracks…";
        try {
            const url = new URL(root.dataset.majorsUrl, window.location.href);
            url.searchParams.set("program", program.value);
            const data = await request(url, { signal: majorRequest.signal });
            if (current !== majorSequence) return;
            major.replaceChildren(
                new Option(
                    data.majorOptions.length
                        ? "Choose a major or track"
                        : "No majors or tracks listed",
                    "",
                ),
            );
            data.majorOptions.forEach((option) =>
                major.append(new Option(option.name, option.id)),
            );
            major.disabled = !data.majorOptions.length;
            majorHelp.textContent = data.majorOptions.length
                ? "Major / Track is required for this program."
                : "This program has no listed major or track.";
            majorsReady = true;
        } catch (error) {
            if (error.name === "AbortError" || current !== majorSequence)
                return;
            majorHelp.textContent =
                "Majors could not be loaded. Try again before saving.";
            feedback(error.message, () => void loadMajors());
            return;
        } finally {
            if (current === majorSequence) {
                loadingMajors = false;
                root.querySelectorAll('button[type="submit"]').forEach(
                    (button) => {
                        button.disabled = busy || !majorsReady;
                    },
                );
                refreshSelect(major.closest("[data-searchable-select]"));
            }
        }
    }

    root.addEventListener("input", (event) => {
        const input = event.target;
        if (input.matches("[data-prerequisite-search]")) {
            filterPrerequisites(input.closest("[data-prerequisite-group]"));
            return;
        }
        if (input.matches("[data-row-field]")) {
            const node = input.closest("[data-row]");
            const index = Number(node.dataset.index);
            rows[index] = updateRow(
                rows[index],
                input.dataset.rowField,
                input.value,
                manual,
            );
            node.querySelector('[data-row-field="units"]').value =
                rows[index].units ?? "";
            resetReview();
            summary(node, rows[index], index);
            totals();
            if (
                [
                    "code",
                    "title",
                    "year_level",
                    "semester",
                    "entry_type",
                ].includes(input.dataset.rowField)
            )
                refreshPrerequisites();
        } else if (
            input.name &&
            input.name !== "reviewed" &&
            input.name !== "_token"
        ) {
            resetReview();
            invalidatePreview();
        }
    });
    function changeField(event) {
        // Select changes do not consistently emit input in all browsers.
        const input = event.target;
        if (input.matches("[data-prerequisite-choice]")) {
            const node = input.closest("[data-row]");
            const index = Number(node.dataset.index);
            rows[index].prerequisite_subjects = rows[
                index
            ].prerequisite_subjects.filter((key) => key !== input.value);
            if (input.checked)
                rows[index].prerequisite_subjects.push(input.value);
            resetReview();
            renderPrerequisites(node, rows[index], rows, index);
            [...node.querySelectorAll("[data-prerequisite-choice]")]
                .find((choice) => choice.value === input.value)
                ?.focus();
            return;
        }
        if (input.matches("select[data-row-field]")) {
            const node = input.closest("[data-row]");
            const index = Number(node.dataset.index);
            rows[index] = updateRow(
                rows[index],
                input.dataset.rowField,
                input.value,
            );
            resetReview();
            totals();
            refreshPrerequisites();
        }
        if (college && input === college) {
            program.replaceChildren(new Option("Choose a program", ""));
            for (const choice of collegePrograms) {
                if (!college.value || choice.college_id === college.value) {
                    program.add(new Option(choice.name, choice.id));
                }
            }
            refreshSelect(program.closest("[data-searchable-select]"));
            resetReview();
            invalidatePreview();
            void loadMajors();
        }
        if (input === program) {
            resetReview();
            invalidatePreview();
            void loadMajors();
        }
        if (input === major || input.type === "file") {
            resetReview();
            invalidatePreview();
        }
        if (input === pdf) updateFileSelection();
    }
    root.addEventListener("change", changeField);
    root.addEventListener("selection-change", changeField);
    root.addEventListener("keydown", (event) => {
        if (
            !event.target.matches(
                "[data-prerequisite-search], [data-prerequisite-choice]",
            )
        )
            return;
        const group = event.target.closest("[data-prerequisite-group]");
        if (
            event.key === "Enter" &&
            event.target.matches("[data-prerequisite-search]")
        )
            event.preventDefault();
        if (event.key === "Escape") {
            event.preventDefault();
            group.querySelector("details").open = false;
            group.querySelector("summary").focus();
        }
    });
    root.addEventListener("click", (event) => {
        const prerequisite = event.target.closest("[data-remove-prerequisite]");
        if (prerequisite && !busy) {
            const node = prerequisite.closest("[data-row]");
            const index = Number(node.dataset.index);
            rows[index].prerequisite_subjects = rows[
                index
            ].prerequisite_subjects.filter(
                (key) => key !== prerequisite.dataset.removePrerequisite,
            );
            resetReview();
            renderPrerequisites(node, rows[index], rows, index);
            node.querySelector("[data-prerequisite-count]").focus();
        }
        if (event.target.closest("[data-add-row]")) {
            if (busy) return;
            if (rows.length >= 500) {
                feedback("A checklist can contain at most 500 rows.");
                return;
            }
            rows.push(
                preparePrerequisites(
                    blankRow(rows.at(-1), manual ? null : pages[0]),
                ),
            );
            resetReview();
            renderRows(rows.length - 1);
            rowList.lastElementChild.querySelector("input")?.focus();
        }
        const remove = event.target.closest("[data-remove-row]");
        if (
            remove &&
            !busy &&
            window.confirm(
                "Remove this row? Any unsaved values in it will be lost.",
            )
        ) {
            rows.splice(Number(remove.closest("[data-row]").dataset.index), 1);
            resetReview();
            clearErrors(root);
            renderRows();
        }
    });
    extractForm?.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (busy || loadingMajors || !majorsReady) return;
        const form = new FormData(extractForm);
        invalidatePreview();
        resetReview();
        clearErrors(root);
        setBusy(true, "Uploading PDF and reading the checklist…");
        try {
            const data = await request(extractForm.action, {
                method: "POST",
                body: form,
            });
            token = data.token;
            pages = data.pages;
            rows = data.subjects.map(preparePrerequisites);
            root.querySelector("[data-review-panel]").hidden = false;
            const selection = [
                program.selectedOptions[0]?.textContent,
                major.value ? major.selectedOptions[0]?.textContent : null,
            ]
                .filter(Boolean)
                .join(" — ");
            root.querySelector("[data-preview-pages]").textContent =
                `${selection} · PDF pages ${pages.join(", ")}`;
            const notes = root.querySelector("[data-review-notes]");
            notes.replaceChildren();
            for (const note of data.review_notes) {
                const item = document.createElement("li");
                item.textContent = `Page ${note.page}: ${note.message}`;
                notes.append(item);
            }
            renderRows();
            root.querySelector("[data-review-panel]").scrollIntoView({
                behavior: "smooth",
            });
            setBusy(false);
        } catch (error) {
            setBusy(false);
            showErrors(root, error);
        }
    });
    saveForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (busy || loadingMajors || !majorsReady) return;
        const body = { draftToken: token, rows, reviewed: reviewed.checked };
        if (manual) {
            for (const field of [
                "program",
                "major",
                "title",
                "effectiveYear",
                "sourceReference",
            ]) {
                body[field] = root.querySelector(`[name="${field}"]`).value;
            }
        }
        clearErrors(root);
        setBusy(true, "Saving curriculum…");
        try {
            const data = await request(saveForm.action, {
                method: "POST",
                body,
            });
            window.location.assign(data.redirect);
        } catch (error) {
            setBusy(false);
            showErrors(root, error);
        }
    });
    initializeSelects(root);
    updateFileSelection();
    resetMajor();
    renderRows();
}
