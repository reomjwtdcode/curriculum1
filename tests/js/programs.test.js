import test from 'node:test';
import assert from 'node:assert/strict';
import { initializePrograms } from '../../public/js/programs/program-page.js';
import { initializeProgramMajors, majorNames } from '../../public/js/programs/program-majors.js';

test('program submission uses saved details and blocks unsaved changes including validation redirects and history', () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const events = {};
    const major = {value: ''};
    const details = {
        dataset: {savedProgram: JSON.stringify({college: 'agriculture', name: 'Saved program', majors: []})},
        elements: {college: {value: 'agriculture'}, name: {value: 'Unsaved changes from a validation redirect'}},
        querySelector: () => null,
        querySelectorAll: () => [major],
        addEventListener(type, handler) { events[type] = handler; },
    };
    const submit = {disabled: false, textContent: ''};
    const submission = {
        querySelector: () => submit,
        addEventListener(type, handler) { events.submit = handler; },
    };
    globalThis.document = {
        addEventListener() {},
        querySelector: selector => selector === '[data-program-details]' ? details : submission,
    };
    globalThis.window = {addEventListener(type, handler) { (events[type] ??= []).push(handler); }};
    try {
        initializePrograms();
        assert.equal(submit.disabled, true);
        assert.match(submit.textContent, /Save changes/);
        let prevented = false;
        let stopped = false;
        events.submit({preventDefault() { prevented = true; }, stopPropagation() { stopped = true; }});
        assert.equal(prevented, true);
        assert.equal(stopped, true);
        details.elements.name.value = 'Saved program';
        events.input();
        assert.equal(submit.disabled, false);
        assert.equal(submit.textContent, 'Submit program to OLOI');
        major.value = 'Unsaved major';
        events.change();
        assert.equal(submit.disabled, true);
        submit.disabled = false;
        events.pageshow.at(-1)();
        assert.equal(submit.disabled, true);
    } finally {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
    }
});

test('major rows add and remove independent fields, retain identities, and allow no majors', () => {
    const handlers = {};
    let changed = 0;
    const rows = {
        children: [],
        querySelectorAll: () => rows.children,
        append(row) { rows.children.push(row); },
        addEventListener(type, handler) { handlers.remove = handler; },
    };
    const makeRow = (name = '', id = '') => {
        const fields = {
            '[data-major-name]': {value: name, focus() { this.focused = true; }},
            '[data-major-id]': {value: id},
            '[data-major-label]': {},
            '[data-remove-major]': {setAttribute(name, value) { this[name] = value; }},
        };
        const row = {
            querySelector: selector => fields[selector],
            remove() { rows.children.splice(rows.children.indexOf(row), 1); },
            get nextElementSibling() { return rows.children[rows.children.indexOf(row) + 1]; },
            get previousElementSibling() { return rows.children[rows.children.indexOf(row) - 1]; },
        };
        fields['[data-remove-major]'].closest = () => row;
        return row;
    };
    rows.children = [makeRow('Technology', 'existing-id')];
    const template = {content: {firstElementChild: {cloneNode: () => makeRow()}}};
    const add = {
        disabled: false, focus() { this.focused = true; },
        addEventListener(type, handler) { handlers.add = handler; },
    };
    const limit = {hidden: true};
    const details = {
        querySelector: selector => ({'[data-major-rows]': rows, '[data-major-template]': template,
            '[data-add-major]': add, '[data-major-limit]': limit})[selector],
        querySelectorAll: () => rows.children.map(row => row.querySelector('[data-major-name]')),
    };
    initializeProgramMajors(details, () => changed++);
    handlers.add();
    const second = rows.children[1];
    const input = second.querySelector('[data-major-name]');
    input.value = '  Crop   Science  ';
    assert.equal(input.name, 'majors[1][name]');
    assert.equal(input.focused, true);
    assert.equal(second.querySelector('[data-major-id]').name, 'majors[1][id]');
    assert.equal(second.querySelector('[data-major-label]').htmlFor, input.id);
    assert.deepEqual(majorNames(details), ['Technology', 'Crop Science']);
    const remove = row => handlers.remove({target: {closest: () => row.querySelector('[data-remove-major]')}});
    const first = rows.children[0];
    remove(second);
    assert.equal(first.querySelector('[data-major-id]').value, 'existing-id');
    handlers.add();
    assert.equal(rows.children[1].querySelector('[data-major-name]').name, 'majors[2][name]');
    remove(first);
    assert.equal(rows.children[0].querySelector('[data-major-label]').textContent, 'Major / Track 1');
    remove(rows.children[0]);
    assert.deepEqual(majorNames(details), []);
    assert.equal(add.focused, true);
    for (let index = 0; index < 50; index++) handlers.add();
    assert.equal(add.disabled, true);
    assert.equal(limit.hidden, false);
    handlers.add();
    assert.equal(rows.children.length, 50);
    assert.ok(changed > 0);
});
