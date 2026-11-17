import test from 'node:test';
import assert from 'node:assert/strict';
import {initializeApprovalActions} from '../../public/js/approval/approval-actions.js';

function fixture(action) {
    const handlers = {};
    const windowHandlers = {};
    const attributes = {};
    const error = {hidden: true};
    const remarks = {value: 'Correct the subject units.', focus() { this.focused = true; }, setAttribute(name, value) { this[name] = value; }};
    // Curricula: approve-oloi, approve, return-draft, return-ched. Program requests: approve, return.
    const buttons = (action === 'submit' ? ['submit'] : ['approve-oloi', 'approve', 'return-draft', 'return-ched', 'return'])
        .map(value => ({name: action === 'submit' ? '' : 'action', value: action === 'submit' ? '' : value,
            disabled: false, dataset: {}, textContent: value, isConnected: true,
            focus() { this.focused = true; }}));
    const added = [];
    const fields = {};
    const listeners = {};
    const node = () => ({textContent: '', disabled: false, focus() { this.focused = true; }});
    for (const selector of ['#confirmation-title', '#confirmation-message', '[data-confirm-curriculum]', '[data-confirm-accept]', '[data-confirm-initial]']) fields[selector] = node();
    const dialog = {
        open: false, dataset: {}, openCount: 0,
        closest: () => null,
        querySelector: selector => fields[selector],
        addEventListener(type, handler) { (listeners[type] ??= new Set()).add(handler); },
        removeEventListener(type, handler) { listeners[type]?.delete(handler); },
        showModal() { this.open = true; this.openCount++; },
        close() { this.open = false; this.dispatch('close'); },
        dispatch(type, target = {}) {
            for (const handler of [...listeners[type] ?? []]) handler({target, preventDefault() {}});
        },
    };
    const form = {
        dataset: {curriculumLabel: 'BSFT_2024', isProposal: 'true'},
        isConnected: true, nativePosts: 0,
        reportValidity: () => true,
        matches: () => true,
        setAttribute(name, value) { attributes[name] = value; },
        removeAttribute(name) { delete attributes[name]; },
        append(input) { added.push(input); input.remove = () => added.splice(added.indexOf(input), 1); },
        querySelector(selector) {
            if (selector === '[name="remarks"]') return remarks;
            if (selector === '[data-approval-remarks-error]') return error;
            if (selector === 'input[name="action"]') return action === 'submit' ? {value: 'submit'} : null;
            if (selector === '[data-approval-pending-action]') return added.find(input => 'approvalPendingAction' in input.dataset);
            if (selector === '[data-approval-confirmed]') return added.find(input => 'approvalConfirmed' in input.dataset);
        },
        querySelectorAll: () => buttons,
    };
    const state = {handlers, windowHandlers, attributes, error, remarks, buttons, added, dialog, fields, form};
    globalThis.HTMLFormElement = {prototype: {submit() { this.nativePosts++; }}};
    globalThis.document = {
        body: {style: {overflow: 'auto'}},
        activeElement: buttons[0],
        addEventListener(type, handler) { handlers[type] = handler; },
        createElement: () => ({dataset: {}}),
        getElementById: id => id === 'curriculum-confirmation' ? dialog : null,
        querySelectorAll: () => form.dataset.submitting === 'true' ? [form] : [],
    };
    globalThis.window = {
        addEventListener(type, handler) { windowHandlers[type] = handler; },
    };
    state.submit = (button = buttons.find(button => button.value === action) ?? buttons[0]) => {
        let prevented = false;
        return Promise.resolve(handlers.submit({target: form, submitter: button, preventDefault() { prevented = true; }}))
            .then(() => prevented);
    };
    state.click = selector => dialog.dispatch('click', {closest: query => query === selector ? fields[selector] ?? {} : null});
    initializeApprovalActions();
    return state;
}

test('centered confirmation cancels safely and submits the selected action once after accepting', async () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const originalFormElement = globalThis.HTMLFormElement;
    try {
        const cases = [
            ['submit', false, /submit/i], ['approve-oloi', false, /send to CHED/], ['approve', false, /OLOI and CHED/],
            ['return-draft', false, /draft corrections/], ['return-ched', false, /accordance with CHED/],
            ['submit', true, /submit program/i], ['approve', true, /approve program/i], ['return', true, /return program/i],
        ];
        for (const [action, program, title] of cases) {
            const state = fixture(action);
            if (program) state.form.dataset.programRequest = 'true';
            const before = JSON.stringify(state.form.dataset);
            const cancelled = state.submit();
            assert.equal(state.dialog.open, true);
            assert.equal(state.fields['[data-confirm-initial]'].focused, true);
            assert.equal(document.body.style.overflow, 'hidden');
            assert.match(state.fields['[data-confirm-curriculum]'].textContent, /BSFT_2024/);
            assert.match(state.fields['#confirmation-title'].textContent, title);
            if (program) assert.match(state.fields['#confirmation-title'].textContent, /program/);
            state.click('[data-confirm-cancel]');
            assert.equal(await cancelled, true);
            assert.equal(state.dialog.open, false);
            assert.equal(state.buttons[0].focused, true);
            assert.equal(document.body.style.overflow, 'auto');
            assert.equal(state.added.length, 0);
            assert.equal(JSON.stringify(state.form.dataset), before);
            assert.equal(state.attributes['aria-busy'], undefined);
            assert.ok(state.buttons.every(button => !button.disabled));
            assert.equal(state.remarks.value, 'Correct the subject units.');
            assert.equal(state.form.nativePosts, 0);
            const accepted = state.submit();
            assert.equal(await state.submit(), true); // A second click while the dialog is open.
            assert.equal(state.dialog.openCount, 2);
            state.click('[data-confirm-accept]');
            state.click('[data-confirm-accept]');
            assert.equal(await accepted, true);
            assert.equal(state.form.nativePosts, 1);
            assert.equal(state.added.find(input => input.name === 'confirmed').value, '1');
            assert.equal(state.added.find(input => input.name === 'action')?.value ?? 'submit', action);
            assert.equal(state.form.dataset.submitting, 'true');
            assert.ok(state.buttons.every(button => button.disabled));
            for (const button of state.buttons) assert.equal(await state.submit(button), true);
            assert.equal(state.dialog.openCount, 2);
            assert.equal(state.form.nativePosts, 1);

            state.windowHandlers.pageshow();
            assert.equal(state.added.length, 0);
            assert.ok(state.buttons.every(button => !button.disabled));
            assert.equal(state.form.dataset.submitting, undefined);
            assert.equal(state.attributes['aria-busy'], undefined);
            const escaped = state.submit();
            state.dialog.dispatch('cancel');
            assert.equal(await escaped, true);
            assert.equal(state.form.nativePosts, 1);
            assert.equal(state.dialog.openCount, 3);
        }
    } finally {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
        globalThis.HTMLFormElement = originalFormElement;
    }
});

test('every return requires remarks before opening the confirmation dialog', async () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const originalFormElement = globalThis.HTMLFormElement;
    try {
        for (const action of ['return-draft', 'return-ched', 'return']) {
            const state = fixture(action);
            if (action === 'return') state.form.dataset.programRequest = 'true';
            state.remarks.value = '';
            assert.equal(await state.submit(), true);
            assert.equal(state.dialog.openCount, 0);
            assert.equal(state.added.length, 0);
            assert.equal(state.error.hidden, false);
            assert.equal(state.remarks.focused, true);
            assert.ok(state.buttons.every(button => !button.disabled));
        }
    } finally {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
        globalThis.HTMLFormElement = originalFormElement;
    }
});

test('backdrop, restored pages, and a detached form cannot send a decision', async () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const originalFormElement = globalThis.HTMLFormElement;
    try {
        for (const dismissal of ['backdrop', 'history', 'detached']) {
            const state = fixture('approve');
            const pending = state.submit();
            if (dismissal === 'backdrop') state.dialog.dispatch('click', state.dialog);
            if (dismissal === 'history') state.windowHandlers.pageshow();
            if (dismissal === 'detached') {
                state.form.isConnected = false;
                state.click('[data-confirm-accept]');
            }
            await pending;
            assert.equal(state.form.nativePosts, 0);
            assert.equal(state.added.length, 0);
            assert.equal(state.form.dataset.confirming, undefined);
            assert.equal(state.dialog.open, false);
            assert.ok(state.buttons.every(button => !button.disabled));
        }
    } finally {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
        globalThis.HTMLFormElement = originalFormElement;
    }
});
