import test from 'node:test';
import assert from 'node:assert/strict';
import {
    cleanYear, splitYears, effectiveYearValue, yearsOf, effectiveYearProblem, mountEffectiveYear,
    FORMAT_MESSAGE, ORDER_MESSAGE,
} from '../../public/js/entry/effective-year.js';

test('a box keeps only digits, at most four', () => {
    assert.equal(cleanYear('20a1'), '201');
    assert.equal(cleanYear('20181'), '2018');
    assert.equal(cleanYear(' 2018 '), '2018');
    assert.equal(cleanYear('SY'), '');
});

test('pasted text with two years fills both boxes', () => {
    assert.deepEqual(splitYears('SY 2018-2019'), ['2018', '2019']);
    assert.deepEqual(splitYears('S.Y. 2018 - 2019'), ['2018', '2019']);
    assert.equal(splitYears('2018'), null);
    assert.equal(splitYears('SY 2'), null);
});

test('the two boxes become the saved value', () => {
    assert.equal(effectiveYearValue('2018', '2019'), '2018-2019');
    assert.equal(effectiveYearValue('2024', '2026'), '2024-2026');
    assert.equal(effectiveYearValue('', ''), '');
    // Anything incomplete is sent as typed, so the server refuses it instead of saving "Not confirmed".
    assert.equal(effectiveYearValue('2018', ''), '2018-');
    assert.equal(effectiveYearValue('', '2019'), '-2019');
    assert.equal(effectiveYearValue('201', '2019'), '201-2019');
});

test('a saved value fills the two boxes', () => {
    assert.deepEqual(yearsOf('2025-2026'), ['2025', '2026']);
    assert.deepEqual(yearsOf(''), ['', '']);
    assert.deepEqual(yearsOf(null), ['', '']);
});

test('the second year must be later than the first', () => {
    assert.equal(effectiveYearProblem('2027', '2026'), ORDER_MESSAGE);
    assert.equal(effectiveYearProblem('2024', '2024'), ORDER_MESSAGE);
    assert.equal(effectiveYearProblem('2024', '2026'), '');
    assert.equal(effectiveYearProblem('2024', '20'), '');
    assert.equal(ORDER_MESSAGE, 'The second year must be later than the first, e.g. 2024 and 2025.');
    assert.equal(FORMAT_MESSAGE, 'Enter both years as four digits, e.g. 2024 and 2025.');
});

function fakeField() {
    const box = () => ({
        value: '', selectionStart: null, attributes: {}, listeners: {},
        addEventListener(type, handler) { this.listeners[type] = handler; },
        setAttribute(name, value) { this.attributes[name] = value; },
        setSelectionRange() {},
    });
    const first = box();
    const second = box();
    const hidden = {value: ''};
    const error = {textContent: '', hidden: true};
    const parts = {
        '[data-effective-year-first]': first, '[data-effective-year-second]': second,
        '[name="effectiveYear"]': hidden, '[data-error="effectiveYear"]': error,
    };
    const field = {querySelector: selector => parts[selector] ?? null};
    const root = {querySelector: selector => (selector === '[data-effective-year]' ? field : null)};
    const type = (target, value) => { target.value = value; target.listeners.input({target}); };
    return {root, first, second, hidden, error, type};
}

test('the boxes, the saved value and the order message stay in step', () => {
    const {root, first, second, hidden, error, type} = fakeField();
    const effectiveYear = mountEffectiveYear(root);

    type(first, 'SY 2018-2019');
    assert.deepEqual([first.value, second.value, hidden.value], ['2018', '2019', '2018-2019']);

    type(first, '2027');
    type(second, '2026');
    assert.equal(hidden.value, '2027-2026');
    assert.equal(error.hidden, false);
    assert.equal(error.textContent, ORDER_MESSAGE);
    assert.equal(second.attributes['aria-invalid'], 'true');

    type(second, '20x28');
    assert.equal(second.value, '2028');
    assert.equal(hidden.value, '2027-2028');
    assert.equal(error.hidden, true);
    assert.equal(second.attributes['aria-invalid'], 'false');

    effectiveYear.set('2025-2026');
    assert.deepEqual([first.value, second.value, hidden.value], ['2025', '2026', '2025-2026']);
    effectiveYear.set('');
    assert.deepEqual([first.value, second.value, hidden.value], ['', '', '']);
    assert.equal(mountEffectiveYear({querySelector: () => null}), null);
});
