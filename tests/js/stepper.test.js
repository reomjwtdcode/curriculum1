import test from 'node:test';
import assert from 'node:assert/strict';
import {STEP_COUNT, stepForErrors, resolveStep, startStep, refreshStep, importLockReason, barFloats} from '../../public/js/entry/stepper.js';

test('the entry pages have five steps', () => {
    assert.equal(STEP_COUNT, 5);
});

test('server errors open the earliest step that owns one', () => {
    assert.equal(stepForErrors(['reviewed', 'rows.4.code']), 3);
    assert.equal(stepForErrors(['curriculumMap.rows.0', 'title']), 1);
    assert.equal(stepForErrors(['programOutcomes.abc.0.text']), 2);
    assert.equal(stepForErrors(['programObjectives.items']), 2);
    assert.equal(stepForErrors(['curriculumMap.legend']), 4);
    assert.equal(stepForErrors(['semesterNotes.1-2', 'reviewed']), 3);
    assert.equal(stepForErrors(['reviewed']), 5);
    assert.equal(stepForErrors(['draftToken']), null);
    assert.equal(stepForErrors(['workingDraftId', 'rows']), 3);
    assert.equal(stepForErrors([]), null);
});

test('a locked, missing or out-of-range step falls back to step 1', () => {
    const upTo = max => step => step <= max;
    assert.equal(resolveStep(4, upTo(5)), 4);
    assert.equal(resolveStep(4, upTo(1)), 1);
    assert.equal(resolveStep(0, upTo(5)), 1);
    assert.equal(resolveStep(6, upTo(5)), 1);
    assert.equal(resolveStep(2.5, upTo(5)), 1);
    assert.equal(resolveStep(Number('x'), upTo(5)), 1);
});

test('a fresh page never keeps an old remembered step waiting to open later', () => {
    // Earlier visit ended on step 5; this /curricula/create has nothing selected yet.
    assert.deepEqual(startStep(5, step => step === 1, false), {step: 1, pending: null});
});

test('a resumed draft opens its remembered step once the program has loaded', () => {
    assert.deepEqual(startStep(3, step => step === 1, true), {step: 1, pending: 3});
    assert.deepEqual(startStep(3, () => true, true), {step: 3, pending: null});
    assert.deepEqual(startStep(0, step => step === 1, true), {step: 1, pending: null});
});

test('refreshing opens a waiting step once unlocked, otherwise keeps or locks back to step 1', () => {
    const all = () => true;
    const first = step => step === 1;
    assert.deepEqual(refreshStep({current: 1, pending: 3, isUnlocked: all}), {step: 3, pending: null});
    assert.deepEqual(refreshStep({current: 1, pending: 3, isUnlocked: first}), {step: 1, pending: 3});
    assert.deepEqual(refreshStep({current: 4, pending: null, isUnlocked: first}), {step: 1, pending: null});
    assert.deepEqual(refreshStep({current: 4, pending: null, isUnlocked: all}), {step: 4, pending: null});
});

test('the bottom bar floats only while its own place is below the screen', () => {
    // barFloats(top of the marker right after the bar, screen height)
    assert.equal(barFloats(1400, 900), true, 'long step: the bar floats over the content');
    assert.equal(barFloats(652, 900), false, 'short step: the bar sits under the content');
    assert.equal(barFloats(900, 900), false, 'exactly at the bottom edge: in its own place');
    assert.equal(barFloats(900.5, 900), false, 'sub-pixel rounding is not floating');
    assert.equal(barFloats(-40, 900), false, 'scrolled past the bar');
});

test('import says why the next step is locked', () => {
    assert.equal(importLockReason('Select a college before continuing.', false), 'Select a college before continuing.');
    assert.equal(importLockReason('', false), 'Extract the Program of Study to continue.');
    assert.equal(importLockReason('', true), '');
});
