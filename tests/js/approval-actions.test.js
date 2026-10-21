import test from 'node:test';
import assert from 'node:assert/strict';
import {initializeApprovalActions} from '../../public/js/approval/approval-actions.js';

test('approval decisions require return remarks, preserve the action, and block duplicate submissions', () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const handlers = {};
    const windowHandlers = {};
    const attributes = {};
    const error = {hidden: true};
    const remarks = {value: '', focus() { this.focused = true; }, setAttribute(name, value) { this[name] = value; }};
    const buttons = ['approve', 'return'].map(value => ({name: 'action', value, disabled: false, dataset: {}, textContent: value}));
    let chosenAction = null;
    const form = {
        dataset: {},
        matches: () => true,
        setAttribute(name, value) { attributes[name] = value; },
        removeAttribute(name) { delete attributes[name]; },
        append(input) { chosenAction = input; input.remove = () => { chosenAction = null; }; },
        querySelector(selector) {
            if (selector === '[name="remarks"]') return remarks;
            if (selector === '[data-approval-remarks-error]') return error;
            return chosenAction;
        },
        querySelectorAll: () => buttons,
    };
    globalThis.document = {
        addEventListener(type, handler) { handlers[type] = handler; },
        createElement: () => ({dataset: {}}),
        getElementById: () => null,
        querySelectorAll: () => [form],
    };
    globalThis.window = {addEventListener(type, handler) { windowHandlers[type] = handler; }};
    const submit = (button) => {
        let prevented = false;
        handlers.submit({target: form, submitter: button, preventDefault() { prevented = true; }});
        return prevented;
    };
    try {
        initializeApprovalActions();
        assert.equal(submit(buttons[1]), true);
        assert.equal(error.hidden, false);
        assert.equal(remarks.focused, true);
        assert.equal(buttons[1].disabled, false);
        remarks.value = 'Correct the subject units.';
        assert.equal(submit(buttons[1]), false);
        assert.equal(chosenAction.value, 'return');
        assert.equal(form.dataset.submitting, 'true');
        assert.ok(buttons.every(button => button.disabled));
        assert.equal(submit(buttons[1]), true);
        assert.equal(submit(buttons[0]), true);
        windowHandlers.pageshow();
        assert.equal(chosenAction, null);
        assert.ok(buttons.every(button => !button.disabled));
        remarks.value = '';
        assert.equal(submit(buttons[0]), false);
        assert.equal(chosenAction.value, 'approve');
    } finally {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
    }
});
