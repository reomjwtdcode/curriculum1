import {createRowKey} from '../shared/uuid.js';

export function mapColumns(components) {
    return components.programObjectives.sections.flatMap(section =>
        (components.programOutcomes[section.id] ?? []).map(row => ({id: row.id, code: row.code,
            sectionId: section.id, section: `${section.number} ${section.title}`.trim()})));
}

export function prepareCurriculumMap(initial = []) {
    return {
        enabled: !Array.isArray(initial) && Object.keys(initial).length > 0,
        value: {number: initial.number ?? '', title: initial.title ?? 'Curriculum map',
            legend: structuredClone(initial.legend ?? []), groups: structuredClone(initial.groups ?? []),
            rows: (initial.rows ?? []).map(row => ({...structuredClone(row), cells: Object.fromEntries(Object.entries(row.cells ?? {}))}))},
    };
}

export function orderedMapGroups(groups) {
    return groups.filter(group => !group.parent_id).flatMap(group =>
        [group, ...groups.filter(child => child.parent_id === group.id)]);
}

export function removeMapLegend(map, id) {
    map.legend = map.legend.filter(item => item.id !== id);
    for (const row of map.rows) {
        for (const key of Object.keys(row.cells)) if (row.cells[key] === id) delete row.cells[key];
    }
}

export function removeMapGroup(map, id) {
    const removed = new Set([id, ...map.groups.filter(group => group.parent_id === id).map(group => group.id)]);
    map.groups = map.groups.filter(group => !removed.has(group.id));
    for (const row of map.rows) if (removed.has(row.group_id)) row.group_id = null;
}

export function reconcileMap(map, subjects, columns) {
    const subjectIds = new Set(subjects.map(row => row.row_key));
    const outcomeIds = new Set(columns.map(column => column.id));
    let removed = 0;
    map.rows = map.rows.filter(row => {
        if (subjectIds.has(row.subject_key)) return true;
        removed++;
        return false;
    });
    for (const row of map.rows) {
        for (const id of Object.keys(row.cells)) {
            if (!outcomeIds.has(id)) { delete row.cells[id]; removed++; }
        }
    }
    return removed;
}

function moveSibling(items, item, direction, sibling) {
    const siblings = items.filter(sibling);
    const index = siblings.indexOf(item);
    const other = siblings[index + direction];
    if (!other) return;
    const first = items.indexOf(item);
    const second = items.indexOf(other);
    [items[first], items[second]] = [items[second], items[first]];
}

export function initializeCurriculumMap(root, initial, getSubjects, getComponents, onChange) {
    const editor = root.querySelector('[data-curriculum-map-editor]');
    const state = prepareCurriculumMap(initial);
    const map = state.value;
    const enabled = editor.querySelector('[data-map-enabled]');
    const contents = editor.querySelector('[data-map-contents]');
    let page = 0;
    let sourceSignature = '';
    let columns = [];
    let subjects = [];
    const perPage = 20;

    function node(tag, text = '', className = '') {
        const result = document.createElement(tag);
        result.textContent = text;
        result.className = className;
        return result;
    }
    function error(name) {
        const result = node('p', '', 'mt-2 text-sm text-brand-brown');
        result.dataset.error = name;
        result.id = `${name}-error`;
        result.hidden = true;
        return result;
    }
    function field(label, value, path, maxLength) {
        const wrapper = node('div', '', 'map-field');
        const input = node('input', '', 'control');
        input.value = value;
        input.maxLength = maxLength;
        input.dataset.mapPath = path;
        input.id = input.name = `curriculumMap.${path}`;
        input.setAttribute('aria-describedby', `${input.name}-error`);
        const caption = node('label', label, 'field-label');
        caption.htmlFor = input.id;
        wrapper.append(caption, input, error(input.name));
        return wrapper;
    }
    function button(label, action, id = '', direction = '') {
        const result = node('button', label, 'button-secondary');
        result.type = 'button';
        result.dataset.mapAction = action;
        result.dataset.mapId = id;
        result.dataset.direction = direction;
        return result;
    }
    function fillGroups(select, selected = '') {
        select.replaceChildren(new Option('Choose a heading', ''));
        for (const group of orderedMapGroups(map.groups)) {
            const parent = map.groups.find(item => item.id === group.parent_id);
            const label = `${group.number} ${group.title || 'Untitled heading'}`.trim();
            select.add(new Option(parent ? `${parent.number} ${parent.title} / ${label}`.trim() : label, group.id));
        }
        select.value = selected ?? '';
    }
    function renderLegend() {
        const target = editor.querySelector('[data-map-legend]');
        target.replaceChildren();
        map.legend.forEach((item, index) => {
            const row = node('div', '', 'map-field-row map-field-row--action');
            const remove = button('Remove symbol', 'remove-legend', item.id);
            remove.classList.add('map-row-action');
            row.append(field('Symbol', item.code, `legend.${index}.code`, 8),
                field('Meaning', item.description, `legend.${index}.description`, 255), remove);
            target.append(row);
        });
        editor.querySelector('[data-map-action="add-legend"]').disabled = map.legend.length >= 30;
    }
    function renderGroups() {
        const target = editor.querySelector('[data-map-groups]');
        target.replaceChildren();
        for (const group of orderedMapGroups(map.groups)) {
            const index = map.groups.indexOf(group);
            const block = node('div', '', group.parent_id ? 'ml-6 border-t border-workspace-line pt-4' : 'border-t border-workspace-line pt-4');
            const fields = node('div', '', 'map-field-row');
            fields.append(field('Label (optional)', group.number, `groups.${index}.number`, 32),
                field(group.parent_id ? 'Subheading' : 'Heading', group.title, `groups.${index}.title`, 255));
            const actions = node('div', '', 'mt-3 flex flex-wrap gap-2');
            const siblings = map.groups.filter(item => item.parent_id === group.parent_id);
            const up = button('Move up', 'move-group', group.id, '-1');
            const down = button('Move down', 'move-group', group.id, '1');
            up.disabled = siblings[0] === group;
            down.disabled = siblings.at(-1) === group;
            actions.append(up, down);
            if (!group.parent_id) {
                const add = button('Add subheading', 'add-group', group.id);
                add.disabled = map.groups.length >= 100;
                actions.append(add);
            }
            actions.append(button('Remove heading', 'remove-group', group.id));
            block.append(fields, actions, error(`curriculumMap.groups.${index}.parent_id`));
            target.append(block);
        }
        editor.querySelector('[data-map-action="add-group"]').disabled = map.groups.length >= 100;
        const select = editor.querySelector('[data-map-subject-group]');
        fillGroups(select, select.value);
        select.disabled = !map.groups.length;
    }
    function availableSubjects() {
        const used = new Set(map.rows.map(row => row.subject_key));
        const query = editor.querySelector('[data-map-subject-search]').value.trim().toLowerCase();
        return subjects.filter(subject => !used.has(subject.row_key) && subject.title?.trim()
            && `${subject.title} ${subject.code}`.toLowerCase().includes(query));
    }
    function renderChoices() {
        const choices = availableSubjects();
        const select = editor.querySelector('[data-map-subject-choice]');
        const selected = select.value;
        select.replaceChildren(new Option(choices.length ? 'Choose a subject' : 'No matching subjects available', ''));
        for (const subject of choices) select.add(new Option(`${subject.title} (${subject.code || 'No code'})`, subject.row_key));
        if (choices.some(subject => subject.row_key === selected)) select.value = selected;
        select.disabled = !choices.length;
        const all = editor.querySelector('[data-map-action="add-matching"]');
        all.textContent = choices.length === 1 ? 'Add 1 matching subject'
            : choices.length ? `Add all ${choices.length} matching subjects` : 'Add matching subjects';
        const hasGroup = !!editor.querySelector('[data-map-subject-group]').value;
        all.disabled = !choices.length || !hasGroup;
        editor.querySelector('[data-map-action="add-subject"]').disabled = !hasGroup || !choices.some(subject => subject.row_key === select.value);
        const hint = editor.querySelector('[data-map-subject-hint]');
        let message = 'Pick an available subject, or add all subjects matching your filter.';
        if (!map.groups.length) message = 'Create a heading in step 2 before adding subjects.';
        else if (!hasGroup) message = 'Choose a heading above to enable the add buttons.';
        else if (!choices.length) {
            if (!subjects.some(subject => subject.title?.trim())) message = 'Add subjects in the checklist below, then return here.';
            else if (editor.querySelector('[data-map-subject-search]').value.trim()) message = 'No available subjects match this filter. Try a different title or code.';
            else message = 'All available subjects are already in the map.';
        }
        if (hint.textContent !== message) hint.textContent = message;
    }
    function renderGuidance() {
        let message;
        if (!map.legend.length) message = 'Start with step 1: add a legend symbol and its meaning.';
        else if (map.legend.some(item => !item.code.trim() || !item.description.trim())) message = 'Complete the symbols and meanings in step 1.';
        else if (!map.groups.length) message = 'Next, create a subject heading in step 2.';
        else if (map.groups.some(group => !group.title.trim())) message = 'Give each heading and subheading a title in step 2.';
        else if (!subjects.some(subject => subject.title?.trim())) message = 'Add subjects in the checklist below, then return to step 3.';
        else if (!map.rows.length) message = 'Next, choose a heading and add subjects in step 3.';
        else if (map.rows.some(row => !row.group_id)) message = 'Use Arrange subjects and headings to place the unassigned subjects.';
        else if (!columns.length) message = 'Define coded outcomes in Program components above to create the map columns.';
        else message = `Ready to map ${map.rows.length} subject${map.rows.length === 1 ? '' : 's'} against ${columns.length} outcome${columns.length === 1 ? '' : 's'} in step 4. Blank cells are allowed.`;
        const target = editor.querySelector('[data-map-guidance]');
        if (target.textContent !== message) target.textContent = message;
    }
    function renderAssignments() {
        const target = editor.querySelector('[data-map-assignments]');
        target.replaceChildren();
        map.rows.forEach((row, index) => {
            const subject = subjects.find(item => item.row_key === row.subject_key);
            const block = node('div', '', 'grid gap-3 border-t border-workspace-line py-3 sm:grid-cols-[minmax(0,1fr)_minmax(12rem,1fr)_auto]');
            const title = node('div');
            title.append(node('p', subject?.title || 'Untitled subject', 'text-sm font-semibold'),
                node('p', subject?.code || '', 'text-xs text-muted'), error(`curriculumMap.rows.${index}.cells`));
            const wrapper = node('div');
            const select = node('select', '', 'control');
            select.name = `curriculumMap.rows.${index}.group_id`;
            select.dataset.assignSubject = row.subject_key;
            select.setAttribute('aria-label', `Heading for ${subject?.title || 'subject'}`);
            select.setAttribute('aria-describedby', `${select.name}-error`);
            fillGroups(select, row.group_id);
            wrapper.append(select, error(select.name));
            const actions = node('div', '', 'flex flex-wrap items-start gap-2');
            const siblings = map.rows.filter(item => item.group_id === row.group_id);
            const up = button('Up', 'move-subject', row.subject_key, '-1');
            const down = button('Down', 'move-subject', row.subject_key, '1');
            up.disabled = siblings[0] === row;
            down.disabled = siblings.at(-1) === row;
            actions.append(up, down, button('Remove', 'remove-subject', row.subject_key));
            block.append(title, wrapper, actions);
            target.append(block);
        });
    }
    function renderMatrix() {
        const target = editor.querySelector('[data-map-matrix]');
        target.replaceChildren();
        if (!columns.length || !map.rows.length || columns.length > 100) {
            target.append(node('p', columns.length > 100 ? 'A curriculum map supports up to 100 outcome columns.' : !columns.length
                ? 'Define coded outcomes in Program components above to create the columns.'
                : 'Add subjects in step 3 to create the map rows.', 'text-sm text-muted'));
            editor.querySelector('[data-map-pagination]').hidden = true;
            return;
        }
        const ordered = [...orderedMapGroups(map.groups).flatMap(group => map.rows.filter(row => row.group_id === group.id)),
            ...map.rows.filter(row => !row.group_id)];
        page = Math.min(page, Math.max(0, Math.ceil(ordered.length / perPage) - 1));
        const visible = ordered.slice(page * perPage, (page + 1) * perPage);
        const table = node('table', '', 'curriculum-map-table');
        table.style.minWidth = `${18 + columns.length * 3.75}rem`;
        const head = table.createTHead();
        const groups = head.insertRow();
        const subjectHead = node('th', 'Subjects');
        subjectHead.scope = 'col';
        groups.append(subjectHead);
        for (const section of getComponents().programObjectives.sections) {
            const members = columns.filter(column => column.sectionId === section.id);
            if (!members.length) continue;
            const th = node('th', `${section.number} ${section.title || 'Untitled outcome section'}`.trim());
            th.colSpan = members.length;
            th.scope = 'colgroup';
            groups.append(th);
        }
        const body = table.createTBody();
        for (const group of [...orderedMapGroups(map.groups), {id: null, number: '', title: 'Unassigned subjects'}]) {
            const members = visible.filter(row => row.group_id === group.id);
            const hasChildren = group.id !== null && map.groups.some(child => child.parent_id === group.id && visible.some(row => row.group_id === child.id));
            if (!members.length && !hasChildren) continue;
            const band = body.insertRow();
            band.className = group.parent_id ? 'map-subheading' : 'map-heading';
            const label = node('th', `${group.number} ${group.title || 'Untitled heading'}`.trim());
            label.scope = 'rowgroup';
            if (group.parent_id) label.colSpan = columns.length + 1;
            band.append(label);
            if (!group.parent_id) {
                for (const column of columns) {
                    const code = node('th', column.code || '(no code)');
                    code.scope = 'col';
                    band.append(code);
                }
            }
            for (const row of members) {
                const tr = body.insertRow();
                const subject = subjects.find(item => item.row_key === row.subject_key);
                const title = node('th', subject?.title || 'Untitled subject');
                title.scope = 'row';
                tr.append(title);
                for (const column of columns) {
                    const cell = tr.insertCell();
                    const select = node('select');
                    select.name = `curriculumMap.rows.${map.rows.indexOf(row)}.cells.${column.id}`;
                    select.dataset.cellSubject = row.subject_key;
                    select.dataset.cellOutcome = column.id;
                    select.setAttribute('aria-label', `${subject?.title || 'Subject'} / ${column.section} / ${column.code || 'Outcome'}`);
                    select.setAttribute('aria-describedby', `curriculumMap.rows.${map.rows.indexOf(row)}.cells-error`);
                    select.add(new Option('—', ''));
                    for (const item of map.legend) {
                        if (item.code.trim()) {
                            const option = new Option(item.code, item.id);
                            option.setAttribute('aria-label', `${item.code}: ${item.description}`);
                            select.add(option);
                        }
                    }
                    select.value = row.cells[column.id] ?? '';
                    select.disabled = !map.legend.some(item => item.code.trim());
                    select.title = map.legend.find(item => item.id === select.value)?.description ?? 'Blank';
                    cell.append(select);
                }
            }
        }
        target.append(table);
        editor.querySelector('[data-map-pagination]').hidden = false;
        editor.querySelector('[data-map-page]').textContent = `Subjects ${page * perPage + 1}–${Math.min((page + 1) * perPage, ordered.length)} of ${ordered.length}`;
        editor.querySelector('[data-map-action="previous"]').disabled = page === 0;
        editor.querySelector('[data-map-action="next"]').disabled = (page + 1) * perPage >= ordered.length;
    }
    function render() {
        enabled.checked = state.enabled;
        contents.hidden = !state.enabled;
        renderLegend();
        renderGroups();
        renderChoices();
        renderAssignments();
        renderMatrix();
        renderGuidance();
    }
    function refresh() {
        const nextColumns = mapColumns(getComponents());
        const nextSubjects = getSubjects().map(subject => ({row_key: subject.row_key?.toLowerCase(), code: subject.code, title: subject.title}));
        const signature = JSON.stringify([nextColumns, nextSubjects]);
        if (signature === sourceSignature) return;
        sourceSignature = signature;
        columns = nextColumns;
        subjects = nextSubjects;
        const removed = reconcileMap(map, subjects, columns);
        const note = editor.querySelector('[data-map-source-note]');
        if (removed) {
            note.textContent = `${removed} map rows or selections were cleared because their subjects or outcomes were removed.`;
            note.hidden = false;
        }
        render();
    }
    editor.addEventListener('input', event => {
        const input = event.target;
        if (input.matches('[data-map-subject-search]')) { renderChoices(); return; }
        if (!input.dataset.mapPath) return;
        const path = input.dataset.mapPath.split('.');
        const key = path.pop();
        const object = path.reduce((value, part) => value[part], map);
        object[key] = input.value;
        if (input.dataset.mapPath.startsWith('legend.')) renderMatrix();
        if (input.dataset.mapPath.startsWith('groups.')) {
            const select = editor.querySelector('[data-map-subject-group]');
            fillGroups(select, select.value);
            renderChoices();
            renderAssignments();
            renderMatrix();
        }
        renderGuidance();
        onChange();
    });
    editor.addEventListener('change', event => {
        const input = event.target;
        if (input.matches('[data-map-subject-group], [data-map-subject-choice]')) { renderChoices(); return; }
        if (input === enabled) {
            if (!input.checked && !window.confirm('Remove the curriculum map from this draft? Existing approved versions remain unchanged.')) {
                input.checked = true;
                return;
            }
            state.enabled = input.checked;
            contents.hidden = !state.enabled;
            onChange();
        }
        if (input.dataset.assignSubject) {
            map.rows.find(row => row.subject_key === input.dataset.assignSubject).group_id = input.value || null;
            renderAssignments();
            renderMatrix();
            editor.querySelector(`[data-assign-subject="${input.dataset.assignSubject}"]`)?.focus();
            renderGuidance();
            onChange();
        }
        if (input.dataset.cellSubject) {
            const row = map.rows.find(item => item.subject_key === input.dataset.cellSubject);
            if (input.value) row.cells[input.dataset.cellOutcome] = input.value;
            else delete row.cells[input.dataset.cellOutcome];
            input.title = map.legend.find(item => item.id === input.value)?.description ?? 'Blank';
            onChange();
        }
    });
    editor.addEventListener('click', event => {
        const control = event.target.closest('[data-map-action]');
        if (!control || control.disabled) return;
        const {mapAction: action, mapId: id, direction} = control.dataset;
        if (action === 'previous' || action === 'next') {
            page += action === 'next' ? 1 : -1;
            renderMatrix();
            return;
        }
        if (action === 'add-legend' && map.legend.length < 30) map.legend.push({id: createRowKey(), code: '', description: ''});
        if (action === 'remove-legend') {
            if (!window.confirm('Remove this legend symbol and clear every map cell that uses it?')) return;
            removeMapLegend(map, id);
        }
        if (action === 'add-group' && map.groups.length < 100) map.groups.push({id: createRowKey(), number: '', title: '', parent_id: id || null});
        if (action === 'remove-group') {
            if (!window.confirm('Remove this heading and its subheadings? Subjects keep their mappings and become unassigned.')) return;
            removeMapGroup(map, id);
        }
        if (action === 'move-group') {
            const group = map.groups.find(item => item.id === id);
            moveSibling(map.groups, group, Number(direction), item => item.parent_id === group.parent_id);
        }
        if (action === 'add-subject' || action === 'add-matching') {
            const selected = editor.querySelector('[data-map-subject-choice]').value;
            const choices = availableSubjects().filter(subject => action === 'add-matching' || subject.row_key === selected);
            const group = editor.querySelector('[data-map-subject-group]').value || null;
            if (!choices.length || !map.groups.some(item => item.id === group)) return;
            map.rows.push(...choices.map(subject => ({subject_key: subject.row_key, group_id: group, cells: {}})));
            editor.querySelector('[data-map-subject-search]').value = '';
            editor.querySelector('[data-map-subject-choice]').value = '';
            const heading = map.groups.find(item => item.id === group);
            const destination = `${heading.number} ${heading.title}`.trim();
            editor.querySelector('[data-map-add-status]').textContent = choices.length === 1
                ? `Added “${choices[0].title}” to ${destination}.`
                : `Added ${choices.length} subjects to ${destination}.`;
        }
        if (action === 'remove-subject') {
            if (!window.confirm('Remove this subject and its selections from the map? It stays in the checklist.')) return;
            map.rows = map.rows.filter(row => row.subject_key !== id);
        }
        if (action === 'move-subject') {
            const row = map.rows.find(item => item.subject_key === id);
            moveSibling(map.rows, row, Number(direction), item => item.group_id === row.group_id);
        }
        render();
        if (action === 'add-legend') editor.querySelector(`[name="curriculumMap.legend.${map.legend.length - 1}.code"]`)?.focus();
        if (action === 'add-group') editor.querySelector(`[name="curriculumMap.groups.${map.groups.length - 1}.title"]`)?.focus();
        if (action === 'add-subject' || action === 'add-matching') editor.querySelector('[data-map-subject-search]').focus();
        onChange();
    });
    for (const input of editor.querySelectorAll('[data-map-path]')) input.value = map[input.dataset.mapPath] ?? '';
    refresh();
    return {refresh, read: () => state.enabled ? structuredClone(map) : []};
}
