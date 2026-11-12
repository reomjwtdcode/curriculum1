import { createRowKey } from '../shared/uuid.js';

const LEGACY_TITLES = {
    all_programs: 'Program outcomes common to all programs',
    ite_disciplines: 'Program outcomes common to ITE disciplines',
    program_specific: 'Program outcomes specific to',
};

export function prepareProgramComponents(initialOutcomes = {}, initialObjectives = {}, programName = 'the selected program') {
    const sections = initialObjectives.sections ?? Object.entries(LEGACY_TITLES)
        .filter(([key]) => Object.hasOwn(initialOutcomes, key))
        .map(([id, title]) => ({id, number: '', title: id === 'program_specific' ? `${title} ${programName}` : title}));
    return {
        programObjectives: {
            number: initialObjectives.number ?? '',
            title: initialObjectives.title ?? '',
            introduction: initialObjectives.introduction ?? '',
            outcome_introduction: initialObjectives.outcome_introduction ?? '',
            outcome_number: initialObjectives.outcome_number ?? '',
            items: (initialObjectives.items ?? []).map(item => ({ ...item, id: item.id.toLowerCase() })),
            sections: sections.map(section => ({id: section.id, number: section.number ?? '', title: section.title ?? ''})),
        },
        programOutcomes: Object.fromEntries(sections.map(section => [section.id,
            (initialOutcomes[section.id] ?? []).map(row => ({
                id: (row.id ?? createRowKey()).toLowerCase(),
                code: row.code ?? '', statement: row.statement ?? '',
                ...(Object.hasOwn(row, 'description') ? {description: row.description} : {}),
                peo_ids: (row.peo_ids ?? []).map(id => id.toLowerCase()),
            })),
        ])),
    };
}

export function moveOutcomeSection(components, id, direction) {
    if (![-1, 1].includes(direction)) return false;
    const sections = components.programObjectives.sections;
    const index = sections.findIndex(section => section.id === id);
    const destination = index + direction;
    if (index < 0 || destination < 0 || destination >= sections.length) return false;
    [sections[index], sections[destination]] = [sections[destination], sections[index]];
    return true;
}

export function removeOutcomeSection(components, id) {
    components.programObjectives.sections = components.programObjectives.sections.filter(section => section.id !== id);
    delete components.programOutcomes[id];
}

export function removeProgramObjective(components, id) {
    components.programObjectives.items = components.programObjectives.items.filter(item => item.id !== id);
    for (const rows of Object.values(components.programOutcomes)) {
        for (const row of rows) row.peo_ids = row.peo_ids.filter(key => key !== id);
    }
}

export function initializeProgramOutcomes(root, initial, initialObjectives, onChange, programName = 'the selected program') {
    const editor = root.querySelector('[data-outcome-editor]');
    const components = prepareProgramComponents(initial, initialObjectives, programName);
    const sectionList = editor.querySelector('[data-outcome-sections]');
    const objectiveList = editor.querySelector('[data-objective-rows]');

    function bindError(input, error, name) {
        input.name = name;
        input.id = name;
        input.setAttribute('aria-describedby', `${name}-error`);
        error.id = `${name}-error`;
        error.dataset.error = name;
    }

    function counts() {
        const count = Object.values(components.programOutcomes).reduce((total, rows) => total + rows.length, 0);
        editor.querySelector('[data-component-counts]').textContent =
            `${components.programObjectives.items.length} PEOs / ${components.programObjectives.sections.length} outcome sections / ${count} program outcomes`;
    }

    function renderObjectives() {
        objectiveList.replaceChildren();
        components.programObjectives.items.forEach((item, index) => {
            const node = editor.querySelector('[data-objective-template]').content.firstElementChild.cloneNode(true);
            node.dataset.objectiveId = item.id;
            const input = node.querySelector('[data-objective-description]');
            input.value = item.description ?? '';
            bindError(input, node.querySelector('[data-objective-error]'), `programObjectives.items.${index}.description`);
            const label = node.querySelector('[data-objective-label]');
            label.textContent = `PEO ${index + 1}`;
            label.htmlFor = input.id;
            node.querySelector('[data-remove-objective]').setAttribute('aria-label', `Remove PEO ${index + 1}`);
            objectiveList.append(node);
        });
        editor.querySelector('[data-objective-empty]').hidden = components.programObjectives.items.length > 0;
        editor.querySelector('[data-add-objective]').disabled = components.programObjectives.items.length >= 100;
        counts();
    }

    function renderGroup(group) {
        const rows = components.programOutcomes[group.dataset.outcomeGroup];
        const list = group.querySelector('[data-outcome-rows]');
        list.replaceChildren();
        rows.forEach((row, index) => {
            const node = editor.querySelector('[data-outcome-template]').content.firstElementChild.cloneNode(true);
            node.dataset.index = index;
            for (const field of ['code', 'statement']) {
                const input = node.querySelector(`[data-outcome-field="${field}"]`);
                input.value = row[field];
                bindError(input, node.querySelector(`[data-outcome-error="${field}"]`),
                    `programOutcomes.${group.dataset.outcomeGroup}.${index}.${field}`);
                node.querySelector(`[data-outcome-label="${field}"]`).htmlFor = input.id;
            }
            list.append(node);
        });
        group.querySelector('[data-outcome-empty]').hidden = rows.length > 0;
        group.querySelector('[data-add-outcome]').disabled = rows.length >= 100;
        counts();
    }

    function sectionHeading(section, index) {
        return `${section.number.trim()} ${section.title.trim() || `Untitled outcome section ${index + 1}`}`.trim();
    }

    function renderSections() {
        sectionList.replaceChildren();
        const sections = components.programObjectives.sections;
        sections.forEach((section, index) => {
            const node = editor.querySelector('[data-outcome-section-template]').content.firstElementChild.cloneNode(true);
            node.dataset.outcomeGroup = section.id;
            const heading = node.querySelector('[data-section-heading]');
            heading.textContent = sectionHeading(section, index);
            heading.id = `outcome-${section.id}-heading`;
            node.setAttribute('aria-labelledby', heading.id);
            for (const field of ['number', 'title']) {
                const input = node.querySelector(`[data-section-field="${field}"]`);
                input.value = section[field];
                bindError(input, node.querySelector(`[data-section-error="${field}"]`), `programObjectives.sections.${index}.${field}`);
                node.querySelector(`[data-section-label="${field}"]`).htmlFor = input.id;
            }
            const error = node.querySelector('[data-section-rows-error]');
            error.dataset.error = `programOutcomes.${section.id}`;
            node.querySelector('[data-move-section="-1"]').disabled = index === 0;
            node.querySelector('[data-move-section="1"]').disabled = index === sections.length - 1;
            renderGroup(node);
            sectionList.append(node);
        });
        editor.querySelector('[data-sections-empty]').hidden = sections.length > 0;
        editor.querySelector('[data-add-outcome-section]').disabled = sections.length >= 100;
        counts();
    }

    function renderMatrices() {
        const matrices = editor.querySelector('[data-outcome-matrices]');
        matrices.replaceChildren();
        for (const [sectionIndex, section] of components.programObjectives.sections.entries()) {
            const key = section.id;
            const matrix = editor.querySelector('[data-outcome-matrix-template]').content.firstElementChild.cloneNode(true);
            matrix.dataset.outcomeMatrix = key;
            const heading = matrix.querySelector('[data-matrix-heading]');
            heading.textContent = sectionHeading(section, sectionIndex);
            heading.id = `matrix-${key}-heading`;
            matrix.setAttribute('aria-labelledby', heading.id);
            matrices.append(matrix);
            const target = matrix.querySelector('[data-matrix-content]');
            const rows = components.programOutcomes[key];
            target.replaceChildren();
            if (!rows.length) {
                const note = document.createElement('p');
                note.className = 'text-sm text-muted';
                note.textContent = 'Add outcomes above to create this relationship table.';
                target.append(note);
                continue;
            }
            const scroll = document.createElement('div');
            scroll.className = 'overflow-x-auto';
            scroll.tabIndex = 0;
            scroll.setAttribute('role', 'region');
            scroll.setAttribute('aria-labelledby', matrix.getAttribute('aria-labelledby'));
            const table = document.createElement('table');
            table.className = 'catalog-table';
            const head = table.createTHead().insertRow();
            for (const title of ['Code', 'Outcome statement',
                ...components.programObjectives.items.map((_, index) => `PEO ${index + 1}`)]) {
                const cell = document.createElement('th');
                cell.scope = 'col';
                cell.textContent = title;
                cell.className = 'whitespace-nowrap';
                head.append(cell);
            }
            const body = table.createTBody();
            rows.forEach((row, index) => {
                const node = body.insertRow();
                node.dataset.matrixIndex = index;
                const code = document.createElement('th');
                code.scope = 'row';
                code.textContent = row.code || `Outcome ${index + 1}`;
                node.append(code);
                const description = node.insertCell();
                description.className = 'min-w-80 break-words';
                const statement = document.createElement('span');
                statement.className = 'whitespace-pre-wrap';
                statement.dataset.matrixStatement = '';
                statement.textContent = row.statement || 'Enter the outcome statement above.';
                description.append(statement);
                const relationshipError = document.createElement('p');
                relationshipError.className = 'mt-2 text-sm text-brand-brown';
                relationshipError.hidden = true;
                relationshipError.id = `programOutcomes.${key}.${index}.peo_ids-error`;
                relationshipError.dataset.error = `programOutcomes.${key}.${index}.peo_ids`;
                description.append(relationshipError);
                components.programObjectives.items.forEach((objective, peoIndex) => {
                    const cell = node.insertCell();
                    const label = document.createElement('label');
                    label.className = 'flex min-h-11 min-w-16 items-center justify-center';
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.className = 'h-4 w-4 accent-cobra-green';
                    checkbox.name = `programOutcomes.${key}.${index}.peo_ids`;
                    checkbox.dataset.peoId = objective.id;
                    checkbox.checked = row.peo_ids.includes(objective.id);
                    checkbox.setAttribute('aria-label', `${sectionHeading(section, sectionIndex)} ${row.code || `outcome ${index + 1}`}: PEO ${peoIndex + 1}`);
                    checkbox.setAttribute('aria-describedby', relationshipError.id);
                    label.append(checkbox);
                    cell.append(label);
                });
            });
            scroll.append(table);
            target.append(scroll);
            if (!components.programObjectives.items.length) {
                const note = document.createElement('p');
                note.className = 'mt-2 text-sm text-muted';
                note.textContent = 'Add PEOs above to create checkable columns.';
                target.append(note);
            }
        }
    }

    editor.addEventListener('input', event => {
        const input = event.target;
        if (input.matches('[data-outcome-number]')) components.programObjectives.outcome_number = input.value;
        if (input.matches('[data-objective-number]')) components.programObjectives.number = input.value;
        if (input.matches('[data-objective-title]')) components.programObjectives.title = input.value;
        if (input.matches('[data-objective-introduction]')) components.programObjectives.introduction = input.value;
        if (input.matches('[data-outcome-introduction]')) components.programObjectives.outcome_introduction = input.value;
        if (input.matches('[data-objective-description]')) {
            const id = input.closest('[data-objective-row]').dataset.objectiveId;
            components.programObjectives.items.find(item => item.id === id).description = input.value;
        }
        if (input.matches('[data-section-field]')) {
            const node = input.closest('[data-outcome-group]');
            const sections = components.programObjectives.sections;
            const index = sections.findIndex(section => section.id === node.dataset.outcomeGroup);
            sections[index][input.dataset.sectionField] = input.value;
            node.querySelector('[data-section-heading]').textContent = sectionHeading(sections[index], index);
            renderMatrices();
        }
        if (input.matches('[data-outcome-field]')) {
            const group = input.closest('[data-outcome-group]').dataset.outcomeGroup;
            const index = Number(input.closest('[data-outcome-row]').dataset.index);
            components.programOutcomes[group][index][input.dataset.outcomeField] = input.value;
            if (input.dataset.outcomeField === 'statement') {
                const statement = editor.querySelector(`[data-outcome-matrix="${group}"] [data-matrix-index="${index}"] [data-matrix-statement]`);
                statement.textContent = input.value || 'Enter the outcome statement above.';
            } else {
                renderMatrices();
            }
        }
        if (!input.matches('[data-peo-id]')) onChange();
    });
    editor.addEventListener('change', event => {
        const input = event.target;
        if (!input.matches('[data-peo-id]')) return;
        const key = input.closest('[data-outcome-matrix]').dataset.outcomeMatrix;
        const row = components.programOutcomes[key][Number(input.closest('[data-matrix-index]').dataset.matrixIndex)];
        row.peo_ids = row.peo_ids.filter(id => id !== input.dataset.peoId);
        if (input.checked) row.peo_ids.push(input.dataset.peoId);
        onChange();
    });
    editor.addEventListener('click', event => {
        if (editor.querySelector('fieldset').disabled) return;
        if (event.target.closest('[data-add-objective]')) {
            if (components.programObjectives.items.length >= 100) return;
            components.programObjectives.items.push({ id: createRowKey(), description: '' });
            renderObjectives();
            renderMatrices();
            onChange();
            objectiveList.lastElementChild.querySelector('textarea').focus();
        }
        const removePeo = event.target.closest('[data-remove-objective]');
        if (removePeo) {
            if (!window.confirm('Remove this PEO and its checked relationships from the draft?')) return;
            removeProgramObjective(components, removePeo.closest('[data-objective-row]').dataset.objectiveId);
            renderObjectives();
            renderMatrices();
            onChange();
            editor.querySelector('[data-add-objective]').focus();
        }
        if (event.target.closest('[data-add-outcome-section]')) {
            if (components.programObjectives.sections.length >= 100) return;
            const id = createRowKey();
            components.programObjectives.sections.push({id, number: '', title: ''});
            components.programOutcomes[id] = [];
            renderSections();
            renderMatrices();
            onChange();
            sectionList.lastElementChild.querySelector('[data-section-field="title"]').focus();
        }
        const group = event.target.closest('[data-outcome-group]');
        if (!group) return;
        const move = event.target.closest('[data-move-section]');
        if (move && moveOutcomeSection(components, group.dataset.outcomeGroup, Number(move.dataset.moveSection))) {
            const id = group.dataset.outcomeGroup;
            renderSections();
            renderMatrices();
            onChange();
            sectionList.querySelector(`[data-outcome-group="${id}"] [data-section-field="title"]`).focus();
            return;
        }
        if (event.target.closest('[data-remove-section]')) {
            if (!window.confirm('Remove this section, its outcomes, PEO relationships and curriculum-map selections from the draft?')) return;
            removeOutcomeSection(components, group.dataset.outcomeGroup);
            renderSections();
            renderMatrices();
            onChange();
            editor.querySelector('[data-add-outcome-section]').focus();
            return;
        }
        const rows = components.programOutcomes[group.dataset.outcomeGroup];
        if (event.target.closest('[data-add-outcome]')) {
            if (rows.length >= 100) return;
            rows.push({ id: createRowKey(), code: '', statement: '', peo_ids: [] });
            renderGroup(group);
            renderMatrices();
            onChange();
            group.querySelector('[data-outcome-rows]').lastElementChild.querySelector('input').focus();
        }
        const remove = event.target.closest('[data-remove-outcome]');
        if (remove) {
            if (!window.confirm('Remove this outcome, its PEO relationships and its curriculum-map selections from the draft?')) return;
            rows.splice(Number(remove.closest('[data-outcome-row]').dataset.index), 1);
            renderGroup(group);
            renderMatrices();
            onChange();
            group.querySelector('[data-add-outcome]').focus();
        }
    });
    editor.querySelector('[data-outcome-number]').value = components.programObjectives.outcome_number;
    editor.querySelector('[data-objective-number]').value = components.programObjectives.number;
    editor.querySelector('[data-objective-title]').value = components.programObjectives.title;
    editor.querySelector('[data-objective-introduction]').value = components.programObjectives.introduction;
    editor.querySelector('[data-outcome-introduction]').value = components.programObjectives.outcome_introduction;
    renderObjectives();
    renderSections();
    renderMatrices();

    return {
        read: () => structuredClone(components),
    };
}
