import test from 'node:test';
import assert from 'node:assert/strict';
import {mapColumns, prepareCurriculumMap, orderedMapGroups, removeMapLegend, removeMapGroup, reconcileMap, initializeCurriculumMap} from '../../public/js/entry/curriculum-map.js';
import {prepareProgramComponents} from '../../public/js/entry/program-outcomes.js';

test('maps start without prescribed symbols or categories and resume without mutating saved data', () => {
    const empty = prepareCurriculumMap();
    assert.equal(empty.enabled, false);
    assert.deepEqual(empty.value.legend, []);
    assert.deepEqual(empty.value.groups, []);
    const saved = {number: '3.4', title: 'Custom map', legend: [{id: 'legend', code: 'R', description: 'Reviewed'}],
        groups: [], rows: [{subject_key: 'course', group_id: null, cells: {outcome: 'legend'}}]};
    const state = prepareCurriculumMap(saved);
    state.value.legend[0].code = 'M';
    assert.equal(state.enabled, true);
    assert.equal(saved.legend[0].code, 'R');
    assert.equal(saved.rows[0].cells.outcome, 'legend');
});

test('outcome columns follow user headings and codes while stable references survive renames and reordering', () => {
    const components = prepareProgramComponents({general: [{code: 'a', statement: 'Communicate.'}], specific: [{code: 'a', statement: 'Develop.'}]},
        {sections: [{id: 'general', number: '3.2.1', title: 'General outcomes'}, {id: 'specific', number: '3.2.2', title: 'Specific outcomes'}]});
    const first = mapColumns(components);
    assert.notEqual(first[0].id, first[1].id);
    components.programObjectives.sections.reverse();
    components.programObjectives.sections[1].title = 'Renamed general outcomes';
    components.programOutcomes.general[0].code = 'c';
    const after = mapColumns(components);
    assert.equal(after[1].id, first[0].id);
    assert.equal(after[1].code, 'c');
    assert.equal(after[1].section, '3.2.1 Renamed general outcomes');
    const resumed = prepareProgramComponents(components.programOutcomes, components.programObjectives);
    assert.equal(mapColumns(resumed)[1].id, first[0].id);
});

test('empty cells resumed from PHP JSON arrays remain writable and serialize the first selected mapping', () => {
    const state = prepareCurriculumMap({rows: [{subject_key: 'course', group_id: null, cells: []}]});
    state.value.rows[0].cells.outcome = 'legend';
    assert.deepEqual(JSON.parse(JSON.stringify(state.value)).rows[0].cells, {outcome: 'legend'});
});

test('removing a legend clears only its selections without shifting values to another symbol', () => {
    const map = {legend: [{id: 'one', code: 'R'}, {id: 'two', code: 'M'}],
        rows: [{cells: {a: 'one', b: 'two'}}, {cells: {a: 'two'}}]};
    removeMapLegend(map, 'one');
    assert.deepEqual(map.legend, [{id: 'two', code: 'M'}]);
    assert.deepEqual(map.rows.map(row => row.cells), [{b: 'two'}, {a: 'two'}]);
});

test('removing a heading unassigns its subjects and subheading subjects while retaining their mappings', () => {
    const map = {groups: [{id: 'a', parent_id: null}, {id: 'b', parent_id: null}, {id: 'a1', parent_id: 'a'}],
        rows: [{group_id: 'a', cells: {x: 'R'}}, {group_id: 'a1', cells: {y: 'M'}}, {group_id: 'b', cells: {x: 'R'}}]};
    assert.deepEqual(orderedMapGroups(map.groups).map(group => group.id), ['a', 'a1', 'b']);
    removeMapGroup(map, 'a');
    assert.deepEqual(map.groups.map(group => group.id), ['b']);
    assert.deepEqual(map.rows.map(row => row.group_id), [null, null, 'b']);
    assert.deepEqual(map.rows[1].cells, {y: 'M'});
});

test('renaming subjects cannot move mappings between same-title courses; removing sources only prunes their own references', () => {
    const map = {rows: [{subject_key: 'one', cells: {a: 'R', b: 'M'}}, {subject_key: 'two', cells: {a: 'M'}}]};
    assert.equal(reconcileMap(map, [{row_key: 'one', title: 'Same title'}, {row_key: 'two', title: 'Same title'}], [{id: 'a'}, {id: 'b'}]), 0);
    assert.equal(reconcileMap(map, [{row_key: 'one', title: 'Renamed'}], [{id: 'a'}]), 2);
    assert.deepEqual(map.rows, [{subject_key: 'one', cells: {a: 'R'}}]);
});

test('subject addition requires a destination and selection, then confirms and resets single and bulk additions', () => {
    const originalDocument = globalThis.document;
    const originalOption = globalThis.Option;
    const handlers = {};
    const makeNode = tag => ({tag, textContent: '', value: '', dataset: {}, children: [], disabled: false,
        classList: {add() {}},
        append(...children) { this.children.push(...children); },
        replaceChildren(...children) { this.children = children; if (this.tag === 'select') this.value = ''; },
        add(option) { this.children.push(option); },
        createTHead() { const child = makeNode('thead'); this.append(child); return child; },
        createTBody() { const child = makeNode('tbody'); this.append(child); return child; },
        insertRow() { const child = makeNode('tr'); this.append(child); return child; },
        insertCell() { const child = makeNode('td'); this.append(child); return child; },
        style: {},
        setAttribute(name, value) { this[name] = value; },
        focus() {},
    });
    const fields = Object.fromEntries(['map-enabled', 'map-contents', 'map-legend', 'map-groups', 'map-subject-group',
        'map-subject-search', 'map-subject-choice', 'map-assignments', 'map-matrix', 'map-pagination', 'map-source-note',
        'map-guidance', 'map-subject-hint', 'map-add-status', 'map-page'].map(name => [`[data-${name}]`, makeNode(name.endsWith('group') || name.endsWith('choice') ? 'select' : 'div')]));
    for (const action of ['add-legend', 'add-group', 'add-matching', 'add-subject', 'previous', 'next']) {
        fields[`[data-map-action="${action}"]`] = makeNode('button');
        fields[`[data-map-action="${action}"]`].dataset.mapAction = action;
    }
    const editor = {
        querySelector: selector => fields[selector] ?? null,
        querySelectorAll: () => [],
        addEventListener(type, handler) { handlers[type] = handler; },
    };
    globalThis.document = {createElement: makeNode};
    globalThis.Option = class {
        constructor(text, value) { this.textContent = text; this.value = value; }
    };
    const group = fields['[data-map-subject-group]'];
    const choice = fields['[data-map-subject-choice]'];
    const selectedButton = fields['[data-map-action="add-subject"]'];
    const bulkButton = fields['[data-map-action="add-matching"]'];
    const search = fields['[data-map-subject-search]'];
    group.matches = selector => selector.includes('[data-map-subject-group]');
    choice.matches = selector => selector.includes('[data-map-subject-choice]');
    selectedButton.closest = () => selectedButton;
    bulkButton.closest = () => bulkButton;
    try {
        const controller = initializeCurriculumMap({querySelector: () => editor}, {
            title: 'Map', groups: [{id: 'heading', title: 'General Education', number: 'A.', parent_id: null},
                {id: 'child', title: 'Core Courses', number: 'A.1.', parent_id: 'heading'}],
        }, () => [{row_key: 'course', title: 'Introduction to Computing', code: 'IT 101'},
            {row_key: 'second', title: 'Ethics', code: 'GE 2'}, {row_key: 'third', title: 'Mathematics', code: 'GE 3'}],
        () => ({programObjectives: {sections: [{id: 'general', title: 'General outcomes', number: '3.2.1'}]},
            programOutcomes: {general: [{id: 'outcome', code: 'a'}]}}), () => {});
        assert.equal(selectedButton.disabled, true);
        assert.equal(bulkButton.disabled, true);
        assert.match(fields['[data-map-subject-hint]'].textContent, /Choose a heading/);

        group.value = 'heading';
        handlers.change({target: group});
        assert.equal(selectedButton.disabled, true);
        assert.equal(bulkButton.disabled, false);
        assert.equal(bulkButton.textContent, 'Add all 3 matching subjects');
        handlers.click({target: selectedButton});
        assert.equal(controller.read().rows.length, 0);

        choice.value = 'course';
        search.value = 'computing';
        handlers.change({target: choice});
        assert.equal(selectedButton.disabled, false);
        handlers.click({target: selectedButton});
        assert.deepEqual(controller.read().rows, [{subject_key: 'course', group_id: 'heading', cells: {}}]);
        assert.equal(selectedButton.disabled, true);
        assert.equal(search.value, '');
        assert.equal(choice.value, '');
        assert.equal(group.value, 'heading');
        assert.equal(choice.children.length, 3);
        assert.match(fields['[data-map-add-status]'].textContent, /Added “Introduction to Computing” to A\. General Education\./);
        assert.equal(bulkButton.disabled, false);

        group.value = 'child';
        handlers.change({target: group});
        handlers.click({target: bulkButton});
        assert.deepEqual(controller.read().rows.map(row => [row.subject_key, row.group_id]),
            [['course', 'heading'], ['second', 'child'], ['third', 'child']]);
        assert.equal(choice.value, '');
        assert.equal(search.value, '');
        assert.equal(bulkButton.disabled, true);
        assert.equal(fields['[data-map-add-status]'].textContent, 'Added 2 subjects to A.1. Core Courses.');
        const table = fields['[data-map-matrix]'].children[0];
        assert.equal(table.children[0].children.length, 1);
        assert.deepEqual(table.children[0].children[0].children.map(cell => cell.textContent), ['Subjects', '3.2.1 General outcomes']);
        const body = table.children[1];
        const mainHeading = body.children.find(row => row.className === 'map-heading');
        const subheading = body.children.find(row => row.className === 'map-subheading');
        assert.deepEqual(mainHeading.children.map(cell => cell.textContent), ['A. General Education', 'a']);
        assert.deepEqual(subheading.children.map(cell => cell.textContent), ['A.1. Core Courses']);
        assert.equal(subheading.children[0].colSpan, 2);
    } finally {
        globalThis.document = originalDocument;
        globalThis.Option = originalOption;
    }
});
