import {semesterLabel, unitLimitError} from './checklist.js';
import {courseCodeError} from './course-code.js';
import {revealDisclosure} from '../shared/disclosures.js';

export function subjectComplete(row, original = null, locked = original !== null) {
    return Boolean(row.title?.trim()) && !courseCodeError(row.code, original, row.entry_type, locked) && !unitLimitError(row)
        && (row.entry_type !== 'Elective option' || Boolean(row.elective_group?.trim()))
        && (row.entry_type === 'Elective option' || (Number(row.year_level) >= 1 && Number(row.year_level) <= 6
            && [1, 2, 3].includes(Number(row.semester))));
}

export function groupSubjects(rows, isComplete, layout = new Map()) {
    const groups = new Map();
    rows.forEach((row, index) => {
        const option = row.entry_type === 'Elective option';
        const yearKey = option ? 'options' : `year:${row.year_level || '?'}`;
        const choiceLabel = `${row.specialization ? `Major / Specialization: ${row.specialization} / ` : ''}${row.elective_group || 'Unassigned elective group'}`;
        const key = `${yearKey}|${option ? JSON.stringify([row.specialization || '', row.elective_group || '']) : (row.semester || '?')}`;
        if (!groups.has(key)) groups.set(key, {
            key, yearKey, year: option ? null : row.year_level, semester: option ? null : row.semester,
            label: option ? choiceLabel : semesterLabel(row.semester),
            entries: [], complete: true, incomplete: 0,
        });
        const group = groups.get(key);
        group.entries.push({row, index});
        const complete = isComplete(row);
        group.complete &&= complete;
        if (!complete) group.incomplete++;
    });
    for (const [year, semesters] of layout) {
        for (const semester of semesters.size ? semesters : [null]) {
            const yearKey = `year:${year}`;
            const key = `${yearKey}|${semester ?? 'empty'}`;
            if (!groups.has(key)) groups.set(key, {
                key, yearKey, year, semester, label: semesterLabel(semester),
                entries: [], complete: true, incomplete: 0, emptyYear: semester === null,
            });
        }
    }
    return [...groups.values()].sort((a, b) => (Number(a.year || 99) - Number(b.year || 99))
        || (Number(a.semester || 99) - Number(b.semester || 99)) || a.label.localeCompare(b.label));
}

export function sectionState(groups, previous, activeKey = null) {
    return new Map(groups.map(group => [group.key, group.key === activeKey
        || (previous.get(group.key) === true && !(activeKey && group.complete))]));
}

function summary(label, info) {
    const heading = document.createElement('summary');
    heading.className = 'disclosure-summary';
    const title = document.createElement('span');
    title.className = 'font-semibold text-cobra-green';
    title.textContent = label;
    const meta = document.createElement('span');
    meta.className = 'ml-auto text-xs font-normal text-muted';
    meta.textContent = info;
    heading.append(title, meta);
    return {heading, meta};
}

function updateGroupInfo(meta, group, footer) {
    const option = group.yearKey === 'options';
    const units = group.entries.reduce((total, {row}) => total + (unitLimitError(row) ? 0 : Number(row.units)), 0);
    meta.className = 'ml-auto text-xs font-normal text-muted';
    const count = document.createElement('span');
    count.className = 'text-xs text-muted';
    count.textContent = `${group.entries.length} ${option ? 'elective options' : 'subjects'}`
        + (group.incomplete ? ` ? ${group.incomplete} unfinished` : '');
    const total = document.createElement('span');
    total.className = 'semester-total';
    const value = document.createElement('strong');
    value.className = 'semester-total-value';
    value.textContent = option ? 'Not counted' : String(units);
    const label = document.createElement('span');
    label.className = 'semester-total-label';
    label.textContent = option ? 'Elective options' : 'Total units';
    total.append(value, label);
    meta.replaceChildren(count);
    footer.replaceChildren(total);
}

/** The key of a semester's note: "{year}-{semester}" (MD/30_Semester_Comments.md). */
export function semesterNoteKey(year, semester) {
    return `${Number(year)}-${Number(semester)}`;
}

/** The notes to send with a save: trimmed, empty ones left out (an empty note removes a saved one). */
export function notesForSave(notes) {
    return Object.fromEntries(Object.entries(notes ?? {})
        .map(([key, note]) => [key, String(note ?? '').trim()])
        .filter(([, note]) => note !== ''));
}

/**
 * The NOTE box under a semester's Total units, as on the CHED form. Its name matches the server's error key
 * (semesterNotes.{key}), so a refused note is marked and its semester opened.
 */
function semesterNoteField(group, value) {
    const key = semesterNoteKey(group.year, group.semester);
    const id = `semester-note-${key}`;
    const wrapper = document.createElement('div');
    wrapper.className = 'semester-note border-t border-stone-100 px-4 py-3';
    const label = document.createElement('label');
    label.htmlFor = id;
    label.className = 'field-label';
    label.textContent = 'NOTE (optional)';
    const help = document.createElement('p');
    help.id = `${id}-help`;
    help.className = 'text-xs text-muted';
    help.textContent = "Printed in this semester's NOTE line on the Program of Study for CHED submission.";
    const field = document.createElement('textarea');
    field.id = id;
    field.name = `semesterNotes.${key}`;
    field.dataset.semesterNote = key;
    field.maxLength = 2000;
    field.rows = 2;
    field.className = 'control mt-2 w-full';
    field.value = value ?? '';
    field.setAttribute('aria-describedby', `${id}-help semesterNotes.${key}-error`);
    const error = document.createElement('p');
    error.id = `semesterNotes.${key}-error`;
    error.dataset.error = `semesterNotes.${key}`;
    error.className = 'mt-2 text-xs text-brand-brown';
    error.setAttribute('role', 'alert');
    error.hidden = true;
    wrapper.append(label, help, field, error);
    return wrapper;
}

export function nextYear(layout) {
    return [1, 2, 3, 4, 5, 6].find(year => !layout.has(year)) ?? null;
}

export function remainingSemesters(layout, year) {
    return [1, 2, 3].filter(semester => !layout.get(Number(year))?.has(semester));
}

export class EditorSections {
    constructor(list, getRows, isComplete, revision, startEmpty = false, getNotes = () => ({})) {
        this.list = list;
        this.getRows = getRows;
        this.getNotes = getNotes;
        this.isComplete = isComplete;
        this.revision = revision;
        this.initialized = false;
        this.labels = new Map();
        this.searchState = null;
        this.layout = new Map(startEmpty ? [[1, new Set([1])]] : []);
    }

    addYear() {
        const year = nextYear(this.layout);
        if (year !== null) this.layout.set(year, new Set());
        return year;
    }

    addSemester(year, semester) {
        year = Number(year);
        semester = Number(semester);
        if (!this.layout.has(year) || !remainingSemesters(this.layout, year).includes(semester)) return false;
        this.layout.get(year).add(semester);
        return true;
    }

    render(fragments, activeIndex = null, placement = null) {
        if (activeIndex !== null || placement) this.searchState = null;
        const rows = this.getRows();
        for (const row of rows) {
            if (row.entry_type === 'Elective option') continue;
            const year = Number(row.year_level);
            const semester = Number(row.semester);
            if (year >= 1 && year <= 6) {
                if (!this.layout.has(year)) this.layout.set(year, new Set());
                if ([1, 2, 3].includes(semester)) this.layout.get(year).add(semester);
            }
        }
        const groups = groupSubjects(rows, this.isComplete, this.layout);
        const previous = new Map([...this.list.querySelectorAll('[data-editor-group]')]
            .map(node => [node.dataset.editorGroup, node.open]));
        const previousYears = new Map([...this.list.querySelectorAll('[data-editor-year]')]
            .map(node => [node.dataset.editorYear, node.open]));
        let active = groups.find(group => group.entries.some(entry => entry.index === activeIndex));
        if (placement) active = groups.find(group => Number(group.year) === Number(placement.year)
            && Number(group.semester) === Number(placement.semester));
        if (!this.initialized && !active) active = groups.find(group => !group.complete) ?? groups[0];
        const open = sectionState(groups, previous, active?.key);
        const years = new Map();
        this.list.replaceChildren();
        this.labels.clear();
        for (const group of groups) {
            if (!years.has(group.yearKey)) {
                const yearGroups = groups.filter(item => item.yearKey === group.yearKey);
                const year = document.createElement('details');
                year.dataset.editorYear = group.yearKey;
                year.className = 'editor-year';
                year.open = active?.yearKey === group.yearKey || (previousYears.get(group.yearKey) === true
                    && !(active && yearGroups.every(item => item.complete)));
                const count = yearGroups.reduce((total, item) => total + item.entries.length, 0);
                year.append(summary(group.yearKey === 'options' ? 'Elective options' : `Year ${group.year || '?'}`, `${count} subjects`).heading);
                const body = document.createElement('div');
                // Semesters two to a row on wide screens (every mode); subject fields adapt to the card (@container).
                body.className = 'grid items-start gap-4 p-4 lg:grid-cols-2';
                if (group.yearKey !== 'options' && Number(group.year) >= 1 && Number(group.year) <= 6) {
                    body.append(this.semesterPicker(Number(group.year)));
                }
                if (group.yearKey === 'options') {
                    const actions = document.createElement('div');
                    actions.dataset.electiveActions = '';
                    actions.className = 'lg:col-span-2';
                    const add = document.createElement('button');
                    add.type = 'button';
                    add.className = 'button-primary';
                    add.dataset.addOption = '';
                    add.textContent = '+ Add elective option';
                    actions.append(add);
                    body.append(actions);
                }
                year.append(body);
                this.list.append(year);
                years.set(group.yearKey, body);
            }
            if (group.emptyYear) continue;
            const section = document.createElement('details');
            section.dataset.editorGroup = group.key;
            section.dataset.year = group.year ?? '';
            section.dataset.semester = group.semester ?? '';
            section.className = 'editor-semester';
            section.open = open.get(group.key);
            const {heading, meta} = summary(group.label, '');
            const footer = document.createElement('div');
            footer.className = 'semester-total-footer';
            updateGroupInfo(meta, group, footer);
            section.append(heading);
            this.labels.set(group.key, {meta, footer});
            const body = document.createElement('div');
            body.className = 'space-y-3 p-4';
            for (const {row} of group.entries) body.append(fragments.get(row.row_key));
            if (!group.entries.length) {
                const empty = document.createElement('p');
                empty.className = 'py-3 text-sm text-muted';
                empty.textContent = 'Add the first subject for this semester.';
                body.append(empty);
            }
            if (group.yearKey === 'options') {
                const add = document.createElement('button');
                add.type = 'button';
                add.className = 'button-secondary';
                add.dataset.addOption = '';
                add.dataset.electiveGroup = group.entries[0]?.row.elective_group || '';
                add.dataset.specialization = group.entries[0]?.row.specialization || '';
                add.textContent = '+ Add option to this group';
                body.append(add);
            }
            if (group.year && group.semester) {
                const actions = document.createElement('div');
                actions.className = 'flex flex-wrap items-center gap-3 pt-2';
                actions.setAttribute('role', 'group');
                actions.setAttribute('aria-label', `Add entries to Year ${group.year}, ${group.label}`);
                const add = document.createElement('button');
                add.type = 'button';
                add.className = 'button-primary w-full sm:w-auto';
                add.dataset.addRow = '';
                add.dataset.year = group.year;
                add.dataset.semester = group.semester;
                add.textContent = '+ Add subject';
                add.setAttribute('aria-label', `Add subject to Year ${group.year}, ${group.label}`);
                actions.append(add);
                const slot = document.createElement('button');
                slot.type = 'button';
                slot.className = 'button-secondary w-full sm:w-auto';
                slot.dataset.addRow = '';
                slot.dataset.entryType = 'Elective slot';
                slot.dataset.year = group.year;
                slot.dataset.semester = group.semester;
                slot.textContent = '+ Add elective slot';
                slot.setAttribute('aria-label', `Add elective slot to Year ${group.year}, ${group.label}`);
                actions.append(slot);
                body.append(actions);
            }
            section.append(body, footer);
            if (group.year && group.semester) {
                section.append(semesterNoteField(group, this.getNotes()[semesterNoteKey(group.year, group.semester)]));
            }
            const yearBody = years.get(group.yearKey);
            yearBody.insertBefore(section, yearBody.querySelector('[data-semester-picker], [data-elective-actions]'));
        }
        this.initialized ||= rows.length > 0;
    }

    semesterPicker(year) {
        const wrapper = document.createElement('div');
        wrapper.dataset.semesterPicker = '';
        wrapper.className = 'semester-picker lg:col-span-2';
        const available = remainingSemesters(this.layout, year);
        if (!available.length) {
            const note = document.createElement('p');
            note.className = 'text-xs text-muted';
            note.textContent = 'All three semesters have been added.';
            wrapper.append(note);
            return wrapper;
        }
        const picker = document.createElement('details');
        const trigger = document.createElement('summary');
        trigger.className = 'button-secondary';
        trigger.dataset.semesterTrigger = String(year);
        trigger.textContent = '+ Add semester';
        const choices = document.createElement('div');
        choices.className = 'mt-3 flex flex-wrap gap-2';
        for (const semester of available) {
            const choice = document.createElement('button');
            choice.type = 'button';
            choice.className = 'button-secondary';
            choice.dataset.addSemester = String(semester);
            choice.dataset.year = String(year);
            choice.textContent = semester === 3 ? 'Mid Year/Summer' : `${semester === 1 ? '1st' : '2nd'} Semester`;
            choices.append(choice);
        }
        picker.append(trigger, choices);
        wrapper.append(picker);
        return wrapper;
    }

    refresh() {
        for (const group of groupSubjects(this.getRows(), this.isComplete, this.layout)) {
            const meta = this.labels.get(group.key);
            if (meta) updateGroupInfo(meta.meta, group, meta.footer);
        }
    }

    reveal(index) {
        const node = this.list.querySelector(`[data-row][data-index="${index}"]`);
        if (node) {
            node.hidden = false;
            revealDisclosure(node.parentElement);
        }
    }

    filter(term) {
        const sections = [...this.list.querySelectorAll('[data-editor-group], [data-editor-year]')];
        if (term && !this.searchState) this.searchState = new Map(sections.map(node => [node.dataset.editorGroup ?? node.dataset.editorYear, node.open]));
        for (const section of sections) {
            section.hidden = Boolean(term) && ![...section.querySelectorAll('[data-row]')].some(node => !node.hidden);
            if (term && !section.hidden) section.open = true;
            if (!term && this.searchState) section.open = this.searchState.get(section.dataset.editorGroup ?? section.dataset.editorYear) ?? section.open;
        }
        if (!term) this.searchState = null;
    }

    collapse() {
        this.list.querySelectorAll('details').forEach(node => { node.open = false; });
    }
}
