import {semesterLabel, validUnitInput} from './checklist.js';

const normalizedCode = code => String(code ?? '').replace(/\s+/g, '').toUpperCase();

// These are review observations, not automatic corrections or prerequisite mappings.
export function reviewWarnings(rows) {
    const codes = new Set(rows.map(row => normalizedCode(row.code)));
    const notes = [];
    rows.forEach((row, index) => {
        const add = (field, message) => notes.push({index, field, message});
        if (!row.title?.trim()) add('title', 'Enter the descriptive title.');
        if (!row.code?.trim()) add('code', 'Enter the catalog code.');
        const units = [row.lecture_units, row.laboratory_units, row.units];
        if (units.some(value => !validUnitInput(value))) {
            add('units', 'Check missing or invalid unit values. Enter 0 explicitly when appropriate.');
        } else if (Number(units[0]) + Number(units[1]) !== Number(units[2])) {
            add('units', `Lecture (${units[0]}) + laboratory (${units[1]}) does not match total (${units[2]}). Verify against the source.`);
        }
        if (row.entry_type !== 'Elective option' && (!row.year_level || !row.semester)) {
            add('year_level', 'Assign the year and semester.');
        }
        if (row.entry_type === 'Elective option' && !row.elective_group?.trim()) {
            add('elective_group', 'Name the elective group for this option. Options are not counted in curriculum totals.');
        }
        const text = row.prerequisite_text ?? row.prerequisites ?? '';
        const references = text.match(/\b(?:[A-Za-z]{2,}\s*\d{4}|(?:PATHFIT|NSTP)\s*\d)(?:[A-Za-z])?\b/gi) ?? [];
        for (const code of new Set(references.map(normalizedCode))) {
            if (!codes.has(code)) add('prerequisite_text', `Prerequisite ${code} was not found in this checklist. Verify the source; it may be an external requirement.`);
        }
    });
    return notes;
}

export function courseLocation(row) {
    const placement = row.entry_type === 'Elective option'
        ? ['Elective options', row.specialization, row.elective_group].filter(Boolean).join(' / ')
        : `Year ${row.year_level || '?'} / ${semesterLabel(row.semester)}`;
    return `${row.code || row.title || 'Unnamed course'} — ${placement}${row.source_page ? ` / PDF page ${row.source_page}` : ''}`;
}

export function renderReviewWarnings(target, rows) {
    if (!target) return;
    const notes = reviewWarnings(rows);
    target.hidden = !notes.length;
    target.querySelector('[data-review-warning-count]').textContent = `Review checks (${notes.length})`;
    const list = target.querySelector('[data-review-warning-list]');
    list.replaceChildren();
    for (const note of notes) {
        const item = document.createElement('li');
        const label = document.createElement('p');
        label.className = 'font-semibold';
        label.textContent = courseLocation(rows[note.index]);
        const message = document.createElement('p');
        message.textContent = note.message;
        const locate = document.createElement('button');
        locate.type = 'button';
        locate.className = 'button-secondary mt-2';
        locate.textContent = 'Locate course';
        locate.addEventListener('click', () => target.dispatchEvent(new CustomEvent('locate-course-error', {
            bubbles: true, detail: {field: `rows.${note.index}.${note.field}`},
        })));
        item.append(label, message, locate);
        list.append(item);
    }
}
