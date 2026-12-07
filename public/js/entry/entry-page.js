import { request, feedback, loading, initializeNavigationLoading, clearErrors, showErrors } from "../shared/http.js";
import { initializeSelects, refreshSelect } from "../shared/searchable-select.js";
import { blankRow, checklistSummary, updateRow, semesterLabel, validUnitInput, unitLimitError, zeroUnitWarning } from "./checklist.js";
import { splitCourseCode, combineCourseCode, courseCodeError, catalogNumberCanBeTyped, CATALOG_NUMBER_ERROR, CATALOG_NUMBER_PATTERN, CATALOG_NUMBER_MAX_LENGTH, SLOT_NUMBER_PATTERN, SLOT_NUMBER_MAX_LENGTH } from "./course-code.js";
import { restoredCollege, selectionMessage, UNSELECTED_MAJOR } from "./program-selection.js";
import { renderReviewWarnings } from "./review.js";
import { EditorSections, subjectComplete, nextYear, notesForSave } from "./editor-sections.js";
import { revealDisclosure } from "../shared/disclosures.js";
import { initializeProgramOutcomes } from "./program-outcomes.js";
import { initializeCurriculumMap } from "./curriculum-map.js";
import { mountLivePreview } from "./live-preview.js";
import { createUnsavedChanges, guardUnsavedChanges } from "./unsaved-changes.js";
import { mountEffectiveYear } from "./effective-year.js";
import { mountStepper, stepForErrors, importLockReason } from "./stepper.js";
import { sourceControls, CHANGE_SOURCE_CONFIRMATION } from "./import-source.js";
import { confirmAction } from "../shared/confirmation-dialog.js";
import {
    preparePrerequisites,
    renderPrerequisites,
    filterPrerequisites,
} from "./prerequisites.js";

export function initializeEntry() {
    const root = document.querySelector("[data-entry]");
    if (!root) return;
    root.addEventListener('locate-course-error', event => {
        const { field } = event.detail;
        const index = Number(field.split('.')[1]);
        const search = root.querySelector('[data-editor-search]');
        if (search) { search.value = ''; filterEditor(); }
        if (revision) openSubject(index);
        else sections.reveal(index);
        const node = root.querySelector(`[data-row][data-index="${index}"]`);
        if (!node) return;
        stepper?.showFor(node);
        node.hidden = false;
        node.open = true;
        let input = [...node.querySelectorAll('[name]')].find(input => input.name === field);
        if (!input || input.type === 'hidden') input = node.querySelector('[data-code-part="number"]');
        input?.focus();
        input?.scrollIntoView({ block: 'center' });
    });
    initializeNavigationLoading();
    const specializationList = document.createElement('datalist');
    specializationList.id = 'curriculum-specialization-choices';
    root.append(specializationList);
    const manual = root.dataset.mode === "manual";
    const revision = root.dataset.revision === "true";
    const saveForm = root.querySelector("[data-save-form]");
    const extractForm = root.querySelector("[data-extract-form]");
    const rowList = root.querySelector("[data-rows]");
    const template = root.querySelector("[data-row-template]");
    const program = root.querySelector('[name="program"]');
    const college = root.querySelector('[name="college"]');
    // A chair whose programs are all in one college gets it as a hidden field instead of a dropdown.
    const collegePicker = college?.closest('[data-searchable-select]') ?? null;
    const collegePrograms = JSON.parse(root.dataset.collegePrograms || "[]");
    const major = root.querySelector('[name="major"]');
    const reviewed = root.querySelector('[name="reviewed"]');
    const savedDraft = JSON.parse(root.dataset.workingDraft || 'null');
    // Warns before leaving with unsaved changes; started once the page has finished setting itself up.
    const changes = createUnsavedChanges();
    guardUnsavedChanges(root, changes);
    const effectiveYear = mountEffectiveYear(root);
    let mapEditor;
    let componentsPreview;
    let mapPreview;
    let stepper = null;
    const programName = root.dataset.programName || collegePrograms.find(choice => choice.id === savedDraft?.program)?.name || 'the selected program';
    const outcomes = initializeProgramOutcomes(root,
        savedDraft?.programOutcomes ?? JSON.parse(root.dataset.initialOutcomes || '{}'),
        savedDraft?.programObjectives ?? JSON.parse(root.dataset.initialObjectives || '{}'), resetReview, programName);
    const majorHelp = root.querySelector("[data-major-help]");
    const pdf = root.querySelector('input[name="pdf"]');
    let rows = (revision ? JSON.parse(root.dataset.initialRows) : savedDraft?.rows ?? []).map(preparePrerequisites);
    // The Chair's semester notes ("{year}-{semester}" => text), sent with every save (MD/30).
    const semesterNotes = { ...(revision ? JSON.parse(root.dataset.initialNotes || '{}') : savedDraft?.semesterNotes ?? {}) };
    mapEditor = initializeCurriculumMap(root,
        savedDraft?.curriculumMap ?? JSON.parse(root.dataset.initialMap || '[]'),
        () => rows, () => outcomes.read(), () => { reviewed.checked = false; changes.markDirty(); mapPreview?.refresh(); });
    // Live previews beside the two editors (MD/24, MD/25): the server draws them; nothing is saved.
    componentsPreview = mountLivePreview(root.querySelector('[data-live-preview="components"]'), {
        collect: () => ({ ...outcomes.read(), programName }),
    });
    mapPreview = mountLivePreview(root.querySelector('[data-live-preview="map"]'), {
        collect: () => ({ ...outcomes.read(), programName, curriculumMap: mapEditor.read(),
            subjects: rows.map(row => ({ row_key: row.row_key, title: row.title })) }),
        active: () => !Array.isArray(mapEditor.read()),
    });
    componentsPreview.refresh();
    mapPreview.refresh();
    const unassignedIdentities = JSON.parse(root.dataset.unassignedIdentities ?? "[]");
    // Codes as saved or as read from the PDF, by row: kept when unchanged; an unusual one stays as printed.
    const sourceCodes = new Map(revision ? rows.filter((row) => !unassignedIdentities.includes(row.row_key)).map((row) => [row.row_key, row.code]) : []);
    // Rows whose prefix is locked: subjects already in an approved version (RevisionService::prefixLockedIndexes).
    // The server lists their positions, read here before any row can move.
    const lockedPrefixes = JSON.parse(root.dataset.lockedPrefixes ?? "[]");
    const lockedKeys = new Set(revision ? rows.filter((row, index) => lockedPrefixes.includes(index)).map((row) => row.row_key) : []);
    const codeError = (row) => courseCodeError(row.code, sourceCodes.get(row.row_key) ?? null, row.entry_type, lockedKeys.has(row.row_key));
    const sections = new EditorSections(rowList, () => rows,
        row => subjectComplete(row, sourceCodes.get(row.row_key) ?? null, lockedKeys.has(row.row_key)), revision,
        manual && !revision && !root.dataset.workingDraft, () => semesterNotes);
    const extractedValues = new Map();
    let token = root.dataset.token;
    let pages = [];
    let busy = false;
    let loadingMajors = false;
    let majorsReady = true;
    let majorRequest;
    let majorSequence = 0;
    let workingDraftId = root.dataset.workingDraftId || null;
    root.querySelector("[data-save-working-draft]")?.addEventListener("click", saveUnfinishedDraft);

    // Each workflow posts a different payload; sending and error handling are shared.
    async function saveUnfinishedDraft() {
        if (busy || selectionLockMessage()) return;
        if (!validateAllUnitFields()) return;

        let url = saveForm.action;
        let body;
        let message;
        const isNewManualDraft = manual && !revision;

        if (!manual) {
            body = { draftToken: token, rows, unfinished: true };
            message = "Saving unfinished PDF proposal...";
        } else if (revision) {
            body = {
                draftToken: token,
                rows,
                unfinished: true,
                expectedRevision: Number(root.dataset.expectedRevision),
                ...readFormValues(["title", "effectiveYear"]),
            };
            message = "Saving unfinished proposal...";
        } else {
            url = root.dataset.draftUrl;
            body = {
                id: workingDraftId,
                rows,
                ...readFormValues(["program", "major", "title", "effectiveYear", "sourceReference"]),
            };
            message = "Saving unfinished draft...";
        }

        setBusy(true, message);
        try {
            Object.assign(body, outcomes.read(), {curriculumMap: mapEditor.read(), semesterNotes: notesForSave(semesterNotes)});
            const result = await request(url, { method: "POST", body });
            changes.markSaved();
            if (isNewManualDraft) {
                workingDraftId = result.id;
                setBusy(false);
                feedback("Unfinished draft saved. You can resume it from Drafts.");
            } else {
                stepper?.rememberFor(result.redirect);
                window.location.assign(result.redirect);
            }
        } catch (error) {
            setBusy(false);
            showStepWithErrors(error);
            showErrors(root, error);
        }
    }

    // A rejected save opens the earliest step with an error before the errors are shown and focused.
    function showStepWithErrors(error) {
        const step = stepForErrors(Object.keys(error.errors ?? {}));
        if (step) stepper?.show(step);
    }

    function readFormValues(fields) {
        const values = {};
        for (const field of fields) {
            values[field] = root.querySelector(`[name="${field}"]`).value;
        }
        return values;
    }

    let subjectDialog = null;
    let subjectEdit = null;
    if (revision) {
        rowList.className = "mt-5 space-y-4";
        subjectDialog = document.createElement("dialog");
        subjectDialog.className = "subject-dialog";
        subjectDialog.setAttribute("aria-labelledby", "subject-dialog-title");
        subjectDialog.innerHTML = `
            <div class="flex items-center justify-between gap-4 border-b border-stone-200 p-5">
                <h2 id="subject-dialog-title" class="text-lg font-semibold text-ink">Edit subject</h2>
                <button type="button" data-subject-cancel class="button-secondary" aria-label="Close subject editor">Close</button>
            </div>
            <div data-subject-body class="p-5"></div>
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-stone-200 p-5">
                <p class="mr-auto text-xs text-muted">Apply here, then save the draft proposal.</p>
                <button type="button" data-subject-cancel class="button-secondary">Cancel</button>
                <button type="button" data-subject-apply class="button-primary">Apply changes</button>
            </div>`;
        root.append(subjectDialog);
        subjectDialog.addEventListener("cancel", (event) => {
            event.preventDefault();
            closeSubject(false);
        });
        subjectDialog.addEventListener("click", (event) => {
            if (event.target.closest("[data-subject-cancel]")) closeSubject(false);
            if (event.target.closest("[data-subject-apply]")) closeSubject(true);
        });
    }
    function openSubject(index, isNew = false) {
        if (!subjectDialog || subjectEdit) return;
        const node = rowList.querySelector(`[data-index="${index}"]`);
        if (!node) return;
        sections.reveal(index);
        subjectEdit = { index, isNew, snapshot: structuredClone(rows) };
        node.hidden = false;
        node.open = true;
        subjectDialog.querySelector("[data-subject-body]").append(node);
        validateUnitLimit(node, rows[index]);
        subjectDialog.showModal();
        node.querySelector('[data-code-part="number"]')?.focus();
    }
    function closeSubject(apply) {
        if (!subjectEdit) return;
        const { index, isNew, snapshot } = subjectEdit;
        if (apply && !validateCourseCode(subjectDialog.querySelector("[data-row]"), rows[index])) return;
        if (apply && !validateUnitLimit(subjectDialog.querySelector("[data-row]"), rows[index])) {
            subjectDialog.querySelector('[data-row-field="laboratory_units"]')?.focus();
            return;
        }
        if (!apply) {
            rows = snapshot;
            if (isNew) rows.splice(index, 1);
        }
        subjectEdit = null;
        subjectDialog.close();
        subjectDialog.querySelector("[data-subject-body]").replaceChildren();
        renderRows(apply ? index : null);
        sections.reveal(index);
        const summary = rowList.querySelector(`[data-index="${index}"] summary`);
        if (summary) summary.focus();
        else (rowList.querySelector('[data-editor-group][open] [data-add-row]')
            ?? root.querySelector('[data-add-year]'))?.focus();
    }

    function validateUnitLimit(node, row) {
        const message = unitLimitError(row);
        const error = node.querySelector("[data-unit-limit-error]");
        error.id = `row-${node.dataset.index}-unit-limit`;
        error.textContent = message;
        error.hidden = !message;
        const warning = node.querySelector("[data-zero-unit-warning]");
        warning.id = `row-${node.dataset.index}-zero-warning`;
        warning.textContent = zeroUnitWarning(row);
        warning.hidden = Boolean(message) || !warning.textContent;
        for (const field of ["lecture_units", "laboratory_units", "units"]) {
            const input = node.querySelector(`[data-row-field="${field}"]`);
            input.setCustomValidity(message);
            input.setAttribute("aria-invalid", message ? "true" : "false");
            const descriptions = new Set((input.getAttribute("aria-describedby") || "").split(/\s+/).filter(Boolean));
            descriptions.add(error.id);
            descriptions.add(warning.id);
            input.setAttribute("aria-describedby", [...descriptions].join(" "));
        }
        if (subjectDialog?.contains(node)) {
            subjectDialog.querySelector("[data-subject-apply]").disabled = Boolean(message || codeError(row));
        }
        return !message;
    }

    function validateAllUnitFields() {
        const index = rows.findIndex((row) => unitLimitError(row));
        if (index === -1) return true;
        sections.reveal(index);
        if (revision && !subjectEdit) openSubject(index);
        const node = root.querySelector(`[data-row][data-index="${index}"]`);
        if (node) {
            stepper?.showFor(node);
            node.hidden = false;
            node.open = true;
            revealDisclosure(node);
            validateUnitLimit(node, rows[index]);
            node.querySelector('[data-row-field="lecture_units"]')?.focus();
        }
        return false;
    }

    // Open the subject editor when native form validation encounters a hidden row.
    root.addEventListener("invalid", (event) => {
        if (event.target.matches('[data-code-part]')) {
            event.preventDefault();
            queueMicrotask(validateAllCourseCodes);
            return;
        }
        if (event.target.matches('[data-row-field="lecture_units"], [data-row-field="laboratory_units"], [data-row-field="units"]')) {
            event.preventDefault();
            queueMicrotask(validateAllUnitFields);
        }
    }, true);

    function resetReview() {
        reviewed.checked = false;
        changes.markDirty();
        mapEditor?.refresh();
        componentsPreview?.refresh();
        mapPreview?.refresh();
    }

    function validateCourseCode(node, row) {
        const numberInput = node.querySelector('[data-code-part="number"]');
        const slot = row.entry_type === 'Elective slot';
        numberInput.pattern = slot ? SLOT_NUMBER_PATTERN : CATALOG_NUMBER_PATTERN;
        numberInput.minLength = 1;
        numberInput.maxLength = slot ? SLOT_NUMBER_MAX_LENGTH : CATALOG_NUMBER_MAX_LENGTH;
        numberInput.inputMode = 'text';
        node.querySelector('[data-code-number-label]').textContent = slot ? 'Catalog number / placeholder' : 'Catalog number';
        // Only elective slots get a standing hint; a wrong catalog number shows its rule as an error below.
        const hint = node.querySelector('[data-code-number-hint]');
        hint.textContent = slot ? 'Use the printed number or placeholder, e.g. 4____ or 44_1. Each slot remains a separate entry.' : '';
        hint.hidden = !slot;
        const error = node.querySelector("[data-code-error]");
        error.id = `row-${node.dataset.index}-code-format`;
        error.textContent = codeError(row);
        error.hidden = !error.textContent;
        for (const part of ["prefix", "number"]) {
            const input = node.querySelector(`[data-code-part="${part}"]`);
            input.setAttribute("aria-describedby", `${error.id} rows.${node.dataset.index}.code-error`);
            input.setAttribute("aria-invalid", error.textContent ? "true" : "false");
        }
        if (subjectDialog?.contains(node)) {
            subjectDialog.querySelector("[data-subject-apply]").disabled = Boolean(error.textContent || unitLimitError(row));
        }
        return !error.textContent;
    }

    function validateAllCourseCodes() {
        const index = rows.findIndex((row) => codeError(row));
        if (index < 0) return true;
        sections.reveal(index);
        if (revision && !subjectEdit) openSubject(index);
        const node = root.querySelector(`[data-row][data-index="${index}"]`);
        stepper?.showFor(node);
        node.hidden = false;
        node.open = true;
        revealDisclosure(node);
        validateCourseCode(node, rows[index]);
        node.querySelector('[data-code-part="number"]')?.focus();
        return false;
    }
    function updateFilenameExample() {
        const target = root.querySelector("[data-filename-example]");
        if (!target) return;
        if (!program.value) {
            target.textContent = "Select a program to see its filename example.";
            return;
        }
        let name = program.selectedOptions[0].textContent;
        if (major.value) {
            name += ` major in ${major.selectedOptions[0].textContent}`;
        }
        target.textContent = `Filename example: ${name.trim().replace(/\s+/g, "_")}.pdf`;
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
        for (const key of Object.keys(semesterNotes)) delete semesterNotes[key];
        extractedValues.clear();
        sections.layout.clear();
        sections.initialized = false;
        sections.searchState = null;
        root.querySelector("[data-review-panel]").hidden = true;
        rowList.replaceChildren();
        stepper?.refresh();
    }
    // Import only: the PDF has been read and its review panel is showing (the page token exists from the start).
    function extracted() {
        return !root.querySelector("[data-review-panel]")?.hidden;
    }
    // What step 1 is for, in the lock messages: Import reads the PDF, Manual entry builds the checklist by hand.
    const entryPurpose = manual ? 'building the checklist' : 'extracting the checklist';
    function selectionLockMessage(purpose = entryPurpose) {
        return selectionMessage({revision, college: college?.value, program: program.value,
            major: major.value, loading: loadingMajors, ready: majorsReady, programs: collegePrograms, purpose});
    }
    function syncSelection() {
        const message = selectionLockMessage();
        root.querySelectorAll('[data-entry-controls]').forEach(fieldset => {
            fieldset.disabled = busy || Boolean(message);
            fieldset.inert = Boolean(message);
        });
        // Each note keeps its own step's ending (data-selection-lock="preparing the map"), as printed by the page.
        root.querySelectorAll('[data-selection-lock]').forEach(note => {
            note.textContent = message ? selectionLockMessage(note.dataset.selectionLock || entryPurpose) : '';
            note.hidden = !message;
        });
        // The selection message, not fieldset.disabled: the fieldsets are also disabled while saving.
        componentsPreview?.setLocked(Boolean(message));
        mapPreview?.setLocked(Boolean(message));
        root.querySelectorAll('button[type="submit"], [data-save-working-draft]').forEach(button => {
            button.disabled = busy || Boolean(message);
        });
        // Import: nothing to save as a draft until the PDF has been read.
        const saveDraft = root.querySelector('[data-save-working-draft]');
        if (saveDraft && !manual && !extracted()) saveDraft.disabled = true;
        // Import: once the PDF has been read, step 1 is fixed until "Change program or document".
        // (setBusy re-enables every fieldset, so this runs after it, here.)
        if (extractForm) {
            const controls = sourceControls({ extracted: extracted(), busy });
            extractForm.querySelector("[data-source-fields]").disabled = controls.fieldsDisabled;
            extractForm.querySelector('button[type="submit"]').hidden = controls.extractHidden;
            const change = extractForm.querySelector("[data-change-source]");
            change.hidden = controls.changeHidden;
            change.disabled = busy;
            extractForm.querySelector("[data-source-locked-note]").hidden = controls.changeHidden;
        }
        if (!revision && college) {
            program.disabled = !college.value;
            refreshSelect(program.closest('[data-searchable-select]'));
        }
        stepper?.refresh();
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
        syncSelection();
        loading(value, message);
        if (value) feedback();
    }
    function renderTotals() {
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
        sections.refresh();
        renderReviewWarnings(root.querySelector('[data-review-warnings]'), rows);
    }
    function renderRowSummary(node, row, index) {
        const electiveGroup = node.querySelector('[data-row-field="elective_group"]');
        if (electiveGroup) electiveGroup.parentElement.hidden = row.entry_type === 'Checklist course' && !row.elective_group;
        const specialization = node.querySelector('[data-row-field="specialization"]');
        if (specialization) specialization.parentElement.hidden = row.entry_type !== 'Elective option' && !row.specialization;

        const target = node.querySelector("[data-row-summary]");
        target.className = "grid grid-cols-1 items-center gap-3 rounded-lg cursor-pointer text-sm text-cobra-green sm:grid-cols-[minmax(0,1fr)_auto] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cobra-green";
        target.replaceChildren();
        const identity = document.createElement('span');
        identity.className = 'flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1';
        const actions = document.createElement('span');
        actions.className = 'flex items-center justify-end gap-3';
        let unitsLabel = `${row.units ?? ""} units`;
        if (row.entry_type === "Elective option") unitsLabel += " / Not counted";
        if (row.entry_type === "Elective slot") unitsLabel += " / Elective slot";

        for (const [value, className, container] of [
            [row.code || "New subject", "min-w-0 break-words font-semibold", identity],
            [row.title || "Enter a descriptive title", "min-w-0 flex-1 basis-48 break-words", identity],
            [unitsLabel, "shrink-0 whitespace-nowrap text-muted", actions],
            ["Edit", "button-secondary shrink-0 px-3 py-1", actions],
        ]) {
            const span = document.createElement("span");
            span.className = className;
            span.textContent = value;
            container.append(span);
        }
        target.append(identity, actions);
    }
    function renderRows(openIndex = null, placement = null) {
        mapEditor?.refresh();
        const open = new Set([...rowList.querySelectorAll("[data-row]")]
            .filter(node => node.open).map(node => node.dataset.rowKey));
        const fragments = new Map();
        rows.forEach((row, index) => {
            const fragment = template.content.cloneNode(true);
            const details = fragment.querySelector("[data-row]");
            details.dataset.index = index;
            details.dataset.rowKey = row.row_key;
            details.open = !revision && (openIndex !== null ? openIndex === index
                : (open.has(row.row_key) || (!sections.initialized && index === 0 && !row.code)));
            renderRowSummary(details, row, index);
            fragment.querySelectorAll("[data-row-field]").forEach((input) => {
                const field = input.dataset.rowField;
                input.name = `rows.${index}.${field}`;
                input.id = `row-${index}-${field}`;
                input.value = row[field] ?? "";
                input.setAttribute(
                    "aria-describedby",
                    `rows.${index}.${field}-error`,
                );
                const label = fragment.querySelector(`[data-row-label="${field}"]`);
                if (label) label.htmlFor = input.id;
                const error = document.createElement("p");
                error.id = `rows.${index}.${field}-error`;
                error.dataset.error = `rows.${index}.${field}`;
                error.className = "mt-2 text-xs text-brand-brown";
                error.setAttribute("role", "alert");
                error.hidden = true;
                input.after(error);
            });
            const parts = splitCourseCode(row.code);
            const original = sourceCodes.get(row.row_key) ?? null;
            // An unusual code (e.g. "CENGR 44 _4") has no readable prefix to lock. Its boxes start empty and stay
            // editable: left empty they keep the printed code, typed they replace it with a valid one.
            const unusual = original !== null && !splitCourseCode(original);
            const locked = lockedKeys.has(row.row_key) && !unusual;
            const prefix = details.querySelector('[data-code-part="prefix"]');
            const number = details.querySelector('[data-code-part="number"]');
            prefix.value = unusual && row.code === original ? "" : parts?.prefix ?? row.code ?? "";
            number.value = parts?.number ?? "";
            prefix.readOnly = locked;
            prefix.classList.toggle("bg-stone-100", locked);
            prefix.dataset.previous = prefix.value;
            number.dataset.previous = number.value;
            details.querySelector("[data-code-format-note]").textContent = unusual
                ? `Printed code: ${original}. It has an unusual format and is kept as printed while both boxes are empty. To correct it, type the prefix and catalog number.`
                : locked ? `Approved subject: prefix locked. Only the number is editable.${parts?.suffix ? ` Letter suffix ${parts.suffix.trim()} is also fixed.` : ""}`
                : "Enter the prefix and number separately. They appear together in the checklist.";
            const source = extractedValues.get(row.row_key);
            if (source) {
                details.querySelector('[data-source-values]').hidden = false;
                details.querySelector('[data-source-values-text]').textContent = [
                    ['Catalog code', source.code], ['Title', source.title],
                    ['Lecture', source.lecture_units], ['Laboratory', source.laboratory_units],
                    ['Total', source.units], ['Prerequisites', source.prerequisites], ['PDF page', source.source_page],
                ].map(([label, value]) => `${label}: ${value === null || value === undefined ? '(not recorded)' : value === '' ? '(blank)' : value}`).join('\n');
            }
            validateCourseCode(details, row);
            validateUnitLimit(details, row);
            fragments.set(row.row_key, fragment);
            renderPrerequisites(details, row, rows, index);
        });
        sections.render(fragments, openIndex, placement);
        syncSelection();
        const addYear = root.querySelector('[data-add-year]');
        addYear.disabled = nextYear(sections.layout) === null;
        addYear.textContent = addYear.disabled ? '6-year limit reached' : '+ Add year';
        if (!rows.length && !sections.layout.size) {
            const empty = document.createElement("p");
            empty.textContent =
                "Start by adding a year, then add a semester and its subjects.";
            rowList.append(empty);
        }
        renderTotals();
        filterEditor();
    }
    function filterEditor() {
        const search = root.querySelector("[data-editor-search]");
        if (!search) return;
        const term = search.value.trim().toLocaleLowerCase();
        let visible = 0;
        rowList.querySelectorAll("[data-row]").forEach((node) => {
            const row = rows[Number(node.dataset.index)];
            node.hidden = !`${row.code} ${row.title}`.toLocaleLowerCase().includes(term);
            if (!node.hidden) visible++;
        });
        sections.filter(term);
        root.querySelector("[data-editor-results]").textContent = `${visible} of ${rows.length} subjects shown`;
    }
    root.querySelector("[data-editor-search]")?.addEventListener("input", filterEditor);
    root.querySelector("[data-editor-collapse]")?.addEventListener("click", () => {
        sections.collapse();
    });
    function refreshPrerequisites() {
        root.querySelectorAll("[data-row]").forEach((node) => {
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
        updateFilenameExample();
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
                        ? "Choose a major / track"
                        : "No majors or tracks listed",
                    data.majorOptions.length ? UNSELECTED_MAJOR : "",
                ),
            );
            if (data.majorOptions.length) {
                major.options[0].disabled = true;
                major.append(new Option('No major / track', ''));
                major.value = UNSELECTED_MAJOR;
            }
            data.majorOptions.forEach((option) =>
                major.append(new Option(option.name, option.id)),
            );
            specializationList.replaceChildren(...(data.specializationNames ?? []).map(name => new Option(name, name)));
            major.disabled = !data.majorOptions.length;
            majorHelp.textContent = data.checklistStructure === 'shared'
                ? 'Shared checklist: enter common subjects and elective slots once. Add elective choices under their major or specialization inside the checklist.'
                : data.majorOptions.length
                ? "Choose the major whose independent checklist you are building. Its subjects, approval and versions stay separate from other majors."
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
                syncSelection();
                refreshSelect(major.closest("[data-searchable-select]"));
                updateFilenameExample();
            }
        }
    }

    root.addEventListener("input", (event) => {
        const input = event.target;
        if (input.closest('[data-outcome-editor], [data-curriculum-map-editor]')) return;
        // A semester note is not part of the checklist: it only needs saving (it keeps the review as it is).
        if (input.matches("[data-semester-note]")) {
            semesterNotes[input.dataset.semesterNote] = input.value;
            changes.markDirty();
            return;
        }
        if (input.matches("[data-code-part]")) {
            const node = input.closest("[data-row]");
            const index = Number(node.dataset.index);
            const slot = rows[index].entry_type === 'Elective slot';
            const valid = input.dataset.codePart === "number"
                ? catalogNumberCanBeTyped(input.value, slot)
                : /^[A-Za-z ]*$/.test(input.value);
            if (input.readOnly || !valid) {
                input.value = input.dataset.previous;
                const error = node.querySelector("[data-code-error]");
                error.textContent = input.readOnly ? "The existing prefix is locked. Only the catalog number may change."
                    : input.dataset.codePart === "number" ? (slot ? "Use up to 12 digits and underscores for a slot placeholder, e.g. 4____ or 44_1." : CATALOG_NUMBER_ERROR) : "Use letters and spaces only for the prefix.";
                error.hidden = false;
                return;
            }
            input.dataset.previous = input.value;
            const prefix = node.querySelector('[data-code-part="prefix"]').value;
            const number = node.querySelector('[data-code-part="number"]').value;
            rows[index].code = combineCourseCode(prefix, number, sourceCodes.get(rows[index].row_key) ?? null);
            node.querySelector('[data-row-field="code"]').value = rows[index].code;
            validateCourseCode(node, rows[index]);
            resetReview();
            renderRowSummary(node, rows[index], index);
            refreshPrerequisites();
            renderTotals();
            return;
        }
        if (input.matches("[data-prerequisite-search]")) {
            filterPrerequisites(input.closest("[data-prerequisite-group]"));
            return;
        }
        if (input.matches("[data-row-field]")) {
            const node = input.closest("[data-row]");
            const index = Number(node.dataset.index);
            if (["lecture_units", "laboratory_units", "units"].includes(input.dataset.rowField)
                && input.value !== "" && !validUnitInput(input.value)) {
                input.value = rows[index][input.dataset.rowField] ?? "";
                input.setCustomValidity("Enter a whole number from 0 to 12 using at most two digits.");
                input.reportValidity();
                input.setCustomValidity("");
                return;
            }
            input.setCustomValidity("");
            rows[index] = updateRow(
                rows[index],
                input.dataset.rowField,
                input.value,
            );
            node.querySelector('[data-row-field="units"]').value =
                rows[index].units ?? "";
            validateUnitLimit(node, rows[index]);
            validateCourseCode(node, rows[index]);
            resetReview();
            renderRowSummary(node, rows[index], index);
            renderTotals();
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
            // The effective-year boxes have no name: their hidden field is what is saved.
            (input.name || input.closest("[data-effective-year]")) &&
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
        if (input.closest('[data-curriculum-map-editor]')) return;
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
            renderRowSummary(node, rows[index], index);
            validateCourseCode(node, rows[index]);
            resetReview();
            renderTotals();
            refreshPrerequisites();
        }
        if (input.matches('[data-row-field="year_level"], [data-row-field="semester"], [data-row-field="elective_group"], [data-row-field="specialization"], [data-row-field="entry_type"]')) {
            if (!subjectEdit) {
                const index = Number(input.closest("[data-row]").dataset.index);
                const field = input.dataset.rowField;
                renderRows(index);
                rowList.querySelector(`[data-row][data-index="${index}"] [data-row-field="${field}"]`)?.focus();
            }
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
        updateFilenameExample();
        syncSelection();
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
        if (selectionLockMessage() && event.target.closest('[data-add-year], [data-add-semester], [data-add-row], [data-add-option], [data-row-summary], [data-remove-row]')) {
            event.preventDefault();
            return;
        }
        const addYear = event.target.closest('[data-add-year]');
        if (addYear) {
            if (busy) return;
            const year = sections.addYear();
            if (year === null) return;
            root.querySelector('[data-editor-search]').value = '';
            renderRows(null, {year, semester: null});
            const trigger = rowList.querySelector(`[data-semester-trigger="${year}"]`);
            trigger?.focus();
            trigger?.scrollIntoView({block: 'center', behavior: 'auto'});
            return;
        }
        const addSemester = event.target.closest('[data-add-semester]');
        if (addSemester) {
            if (busy) return;
            const year = Number(addSemester.dataset.year);
            const semester = Number(addSemester.dataset.addSemester);
            if (!sections.addSemester(year, semester)) return;
            root.querySelector('[data-editor-search]').value = '';
            renderRows(null, {year, semester});
            const add = rowList.querySelector(`[data-add-row][data-year="${year}"][data-semester="${semester}"]`);
            add?.focus();
            add?.scrollIntoView({block: 'center', behavior: 'auto'});
            return;
        }
        const subjectSummary = event.target.closest("[data-row-summary]");
        if (!revision && subjectSummary && !subjectSummary.closest("[data-row]").open) {
            rowList.querySelectorAll("[data-row]").forEach(node => { node.open = false; });
        }
        if (revision && subjectSummary && !subjectDialog.contains(subjectSummary)) {
            event.preventDefault();
            openSubject(Number(subjectSummary.closest("[data-row]").dataset.index));
            return;
        }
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
        const addRow = event.target.closest("[data-add-row], [data-add-option]");
        if (addRow) {
            if (busy) return;
            if (rows.length >= 500) {
                feedback("A checklist can contain at most 500 rows.");
                return;
            }
            const option = addRow.hasAttribute('data-add-option');
            const placement = {
                year_level: option ? null : Number(addRow.dataset.year),
                semester: option ? null : Number(addRow.dataset.semester),
            };
            rows.push(
                {...preparePrerequisites(blankRow(placement, manual ? null : pages[0])),
                    entry_type: addRow.dataset.entryType || 'Checklist course',
                    ...(option ? {entry_type: 'Elective option', year_level: null, semester: null,
                        elective_group: addRow.dataset.electiveGroup || '', specialization: addRow.dataset.specialization || ''} : {}),
                    ...((revision || !manual) ? {origin_token: null} : {}),
                },
            );
            const search = root.querySelector("[data-editor-search]");
            if (search) search.value = "";
            resetReview();
            renderRows(rows.length - 1);
            if (revision) openSubject(rows.length - 1, true);
            else {
                const input = rowList.querySelector(`[data-row][data-index="${rows.length - 1}"] [data-code-part="prefix"]`);
                input?.focus();
                input?.scrollIntoView({block: "center", behavior: "auto"});
            }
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
            if (subjectEdit) {
                subjectEdit = null;
                subjectDialog.close();
                subjectDialog.querySelector("[data-subject-body]").replaceChildren();
            }
            resetReview();
            clearErrors(root);
            renderRows();
        }
    });
    // Import: unlock step 1 again only after confirming that the extracted subjects will be cleared.
    extractForm?.querySelector("[data-change-source]").addEventListener("click", async () => {
        if (busy) return;
        const selection = [program.selectedOptions[0]?.textContent, major.value ? major.selectedOptions[0]?.textContent : null]
            .filter(Boolean).join(" — ");
        if (!await confirmAction({ ...CHANGE_SOURCE_CONFIRMATION, curriculum: selection })) return;
        resetReview();
        invalidatePreview();
        clearErrors(root);
        syncSelection();
        extractForm.querySelector("[data-source-fields] [data-select-trigger], [data-source-fields] input")?.focus();
    });
    extractForm?.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (busy || selectionLockMessage()) return;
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
            // Codes read from the PDF were never approved: their prefixes stay editable (no lockedKeys).
            sourceCodes.clear();
            extractedValues.clear();
            rows.forEach((row) => {
                sourceCodes.set(row.row_key, row.code);
                extractedValues.set(row.row_key, structuredClone(row));
            });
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
            setBusy(false);
            stepper?.show(2);
        } catch (error) {
            setBusy(false);
            const search = root.querySelector("[data-editor-search]");
            if (search) { search.value = ""; filterEditor(); }
            showErrors(root, error);
        }
    });
    saveForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        // Enter in a field on an earlier step would "click" the hidden submit button on step 5: ignore it.
        if (event.submitter?.closest("[data-step]")?.hidden) return;
        if (busy || selectionLockMessage()) return;
        if (!validateAllUnitFields()) return;
        if (!validateAllCourseCodes()) return;
        const body = { draftToken: token, rows, ...outcomes.read(), curriculumMap: mapEditor.read(),
            semesterNotes: notesForSave(semesterNotes), reviewed: reviewed.checked, workingDraftId,
            expectedRevision: Number(root.dataset.expectedRevision ?? 0) };
        if (manual) {
            Object.assign(body, readFormValues([
                "program", "major", "title", "effectiveYear", "sourceReference",
            ]));
        }
        clearErrors(root);
        setBusy(true, "Saving curriculum…");
        try {
            const data = await request(saveForm.action, {
                method: "POST",
                body,
            });
            changes.markSaved();
            stepper?.forget();
            window.location.assign(data.redirect);
        } catch (error) {
            setBusy(false);
            const search = root.querySelector("[data-editor-search]");
            if (search) { search.value = ""; filterEditor(); }
            showStepWithErrors(error);
            showErrors(root, error);
        }
    });
    // One step at a time (docs/superpowers/specs/2026-11-19-entry-stepper-design.md). Mounted after the
    // invalid-field listener above, so that listener handles subject fields first.
    stepper = mountStepper(root, {
        isUnlocked: step => step === 1 || (manual ? !selectionLockMessage() : extracted()),
        lockReason: () => manual ? selectionLockMessage() : importLockReason(selectionLockMessage(), extracted()),
        // Only a resumed draft waits for its program to load before reopening the remembered step.
        restoreLater: Boolean(root.dataset.workingDraft),
        onChange: step => {
            if (step === 2) componentsPreview?.refresh();
            if (step === 4) { mapEditor?.refresh(); mapPreview?.refresh(); }
        },
    });
    initializeSelects(root);
    updateFileSelection();
    if (!revision) resetMajor();
    renderRows();
    if (root.dataset.workingDraft) {
        const saved = JSON.parse(root.dataset.workingDraft);
        if (college) {
            college.value = restoredCollege({fixed: !collegePicker, current: college.value, program: saved.program, programs: collegePrograms});
            if (collegePicker) refreshSelect(collegePicker);
        }
        rows = saved.rows.map(preparePrerequisites);
        for (const field of ["program", "title", "sourceReference"]) {
            root.querySelector(`[name="${field}"]`).value = saved[field] ?? "";
        }
        effectiveYear?.set(saved.effectiveYear ?? "");
        refreshSelect(program.closest("[data-searchable-select]"));
        void loadMajors().then(() => {
            major.value = saved.major ?? "";
            refreshSelect(major.closest("[data-searchable-select]"));
            renderRows();
        });
    }
    changes.start();
}
