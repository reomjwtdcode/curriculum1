import test from 'node:test';
import assert from 'node:assert/strict';
import {sourceControls, CHANGE_SOURCE_CONFIRMATION} from '../../public/js/entry/import-source.js';

test('before extraction the program and document can be chosen and extracted', () => {
    assert.deepEqual(sourceControls({extracted: false, busy: false}),
        {fieldsDisabled: false, extractHidden: false, changeHidden: true});
});

test('after extraction the program and document are fixed until Change is chosen', () => {
    assert.deepEqual(sourceControls({extracted: true, busy: false}),
        {fieldsDisabled: true, extractHidden: true, changeHidden: false});
});

test('nothing on step 1 can change while a request is running', () => {
    assert.equal(sourceControls({extracted: false, busy: true}).fieldsDisabled, true);
});

test('changing the source warns that the extracted subjects and corrections are cleared', () => {
    assert.equal(CHANGE_SOURCE_CONFIRMATION.action, 'change-source');
    assert.match(CHANGE_SOURCE_CONFIRMATION.message, /clears the extracted subjects/);
    assert.match(CHANGE_SOURCE_CONFIRMATION.message, /every correction/);
    assert.match(CHANGE_SOURCE_CONFIRMATION.message, /subjects placed in the curriculum map/);
    assert.ok(CHANGE_SOURCE_CONFIRMATION.label);
});
