import test from 'node:test';
import assert from 'node:assert/strict';
import {webcrypto} from 'node:crypto';
import {preparePrerequisites} from '../../public/js/entry/prerequisites.js';

test('row preparation supports browsers without randomUUID and retains existing links', () => {
    const original = Object.getOwnPropertyDescriptor(globalThis, 'crypto');
    Object.defineProperty(globalThis, 'crypto', {
        configurable: true,
        value: {getRandomValues: webcrypto.getRandomValues.bind(webcrypto)},
    });
    try {
        const rows = Array.from({length: 500}, () => preparePrerequisites({prerequisites: 'NONE'}));
        assert.equal(new Set(rows.map(row => row.row_key)).size, 500);
        for (const row of rows) {
            assert.match(row.row_key, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
            assert.equal(row.prerequisite_text, 'NONE');
        }
        const existing = {...rows[1], prerequisite_subjects: [rows[0].row_key]};
        assert.deepEqual(preparePrerequisites(existing), existing);
    } finally {
        if (original) Object.defineProperty(globalThis, 'crypto', original);
        else delete globalThis.crypto;
    }
});
