import test from 'node:test';
import assert from 'node:assert/strict';
import {createLivePreview} from '../../public/js/entry/live-preview.js';
import {RequestError} from '../../public/js/shared/http.js';

const wait = ms => new Promise(resolve => setTimeout(resolve, ms));

function harness(send) {
    const shown = [];
    const calls = [];
    const preview = createLivePreview({
        send: signal => { calls.push(signal); return send(signal, calls.length); },
        show: update => shown.push(update),
        delay: 5,
    });

    return {preview, shown, calls, last: () => shown.at(-1)};
}

test('a burst of refresh calls sends one request', async () => {
    const h = harness(async () => '<p>ok</p>');
    h.preview.refresh(); h.preview.refresh(); h.preview.refresh();
    await wait(30);
    assert.equal(h.calls.length, 1);
    assert.deepEqual(h.last(), {state: 'ready', html: '<p>ok</p>'});
    const updating = h.shown.findIndex(update => update.state === 'updating');
    assert.ok(updating >= 0 && updating < h.shown.length - 1);
});

test('an older slow response never replaces a newer one', async () => {
    const h = harness((signal, call) => wait(call === 1 ? 40 : 5).then(() => call === 1 ? 'old' : 'new'));
    h.preview.refresh();
    await wait(10);
    h.preview.refresh();
    await wait(80);
    assert.ok(!h.shown.some(update => update.html === 'old'));
    assert.deepEqual(h.last(), {state: 'ready', html: 'new'});
    assert.equal(h.calls[0].aborted, true);
});

test('a validation error keeps the old preview and shows the server message', async () => {
    const h = harness(async () => {
        throw new RequestError('Check the highlighted fields.', {
            'programObjectives.items.0.description': ['The PEO description may not be greater than 4000 characters.'],
        }, 422);
    });
    h.preview.refresh();
    await wait(30);
    assert.deepEqual(h.last(), {state: 'paused', message: 'Preview paused: The PEO description may not be greater than 4000 characters.'});
    assert.ok(!h.shown.some(update => update.state === 'ready'));
});

test('other failures show the unavailable note', async () => {
    for (const status of [0, 419, 429, 500]) {
        const h = harness(async () => { throw new RequestError('x', {}, status); });
        h.preview.refresh();
        await wait(30);
        assert.deepEqual(h.last(), {state: 'unavailable', message: 'Preview unavailable right now. Your work is not affected.'});
    }
});

test('recovers after a failure', async () => {
    const h = harness(async (signal, call) => {
        if (call === 1) throw new RequestError('x', {curriculumMap: ['Choose a subject.']}, 422);
        return 'fixed';
    });
    h.preview.refresh();
    await wait(30);
    assert.equal(h.last().state, 'paused');
    h.preview.refresh();
    await wait(30);
    assert.deepEqual(h.last(), {state: 'ready', html: 'fixed'});
});

test('ignores aborted requests', async () => {
    const h = harness(async () => { throw new DOMException('x', 'AbortError'); });
    h.preview.refresh();
    await wait(30);
    assert.ok(!h.shown.some(update => update.state === 'paused' || update.state === 'unavailable'));
});

test('an unchanged editor state is not sent again, but is retried after a failure', async () => {
    const shown = [];
    let calls = 0;
    let fail = false;
    let state = 'peo-1';
    const preview = createLivePreview({
        send: async () => { calls++; if (fail) throw new RequestError('x', {}, 500); return `<p>${state}</p>`; },
        show: update => shown.push(update), key: () => state, delay: 5,
    });
    preview.refresh();
    await wait(30);
    preview.refresh(); // e.g. a checklist edit that does not change this preview
    await wait(30);
    assert.equal(calls, 1);
    state = 'peo-2';
    preview.refresh();
    await wait(30);
    assert.equal(calls, 2);
    fail = true;
    state = 'peo-3';
    preview.refresh();
    await wait(30);
    fail = false;
    preview.refresh();
    await wait(30);
    assert.equal(calls, 4);
    assert.deepEqual(shown.at(-1), {state: 'ready', html: '<p>peo-3</p>'});
});

test('locked previews send nothing', async () => {
    const h = harness(async () => 'never');
    h.preview.setLocked(true);
    h.preview.refresh();
    await wait(30);
    assert.equal(h.calls.length, 0);
    assert.deepEqual(h.last(), {state: 'locked', message: 'The preview appears once a program is selected.'});
});

test('unlocking refreshes', async () => {
    const h = harness(async () => 'open');
    h.preview.setLocked(true);
    h.preview.setLocked(false);
    await wait(30);
    assert.equal(h.calls.length, 1);
    assert.deepEqual(h.last(), {state: 'ready', html: 'open'});
});
