import test from 'node:test';
import assert from 'node:assert/strict';
import {initializeApprovalPage} from '../../public/js/approval/approval-page.js';

test('approval status and sort changes submit the filter form automatically', () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const handlers = {};
    const button = {hidden: false};
    let submissions = 0;
    const form = {
        addEventListener(type, handler) { handlers[type] = handler; },
        querySelector() { return button; },
        requestSubmit() { submissions++; },
    };
    globalThis.document = {
        querySelector() { return form; },
        addEventListener() {},
    };
    globalThis.window = {addEventListener() {}};
    try {
        initializeApprovalPage();
        assert.equal(button.hidden, true);
        for (const name of ['status', 'sort']) {
            handlers.change({target: {name, matches: selector => selector === 'select[name]'}});
        }
        assert.equal(submissions, 2);
        handlers.change({target: {matches: () => false}});
        assert.equal(submissions, 2);
    } finally {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
    }
});
