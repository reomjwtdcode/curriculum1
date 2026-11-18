import test from 'node:test';
import assert from 'node:assert/strict';
import {createUnsavedChanges, leavingUrl, LEAVE_CONFIRMATION} from '../../public/js/entry/unsaved-changes.js';

const page = 'http://curriculum1.test/curricula/create';

function click(href, extra = {}) {
    const link = {href, target: extra.target ?? '', hasAttribute: name => name === 'download' && Boolean(extra.download)};
    return {button: 0, ctrlKey: false, metaKey: false, shiftKey: false, altKey: false, defaultPrevented: false,
        ...extra, target: {closest: selector => selector === 'a[href]' ? (extra.noLink ? null : link) : null}};
}

test('changes before the page finishes loading do not count', () => {
    const changes = createUnsavedChanges();
    changes.markDirty();
    assert.equal(changes.dirty, false);
    changes.start();
    changes.markDirty();
    assert.equal(changes.dirty, true);
});

test('saving clears the unsaved flag', () => {
    const changes = createUnsavedChanges();
    changes.start();
    changes.markDirty();
    changes.markSaved();
    assert.equal(changes.dirty, false);
});

test('closing or reloading the tab is held only while there are unsaved changes', () => {
    const changes = createUnsavedChanges();
    changes.start();
    const clean = {prevented: false, preventDefault() { this.prevented = true; }};
    changes.beforeUnload(clean);
    assert.equal(clean.prevented, false);
    changes.markDirty();
    const dirty = {prevented: false, preventDefault() { this.prevented = true; }};
    changes.beforeUnload(dirty);
    assert.equal(dirty.prevented, true);
    assert.equal(dirty.returnValue, '');
});

test('plain clicks on links to another page are the ones to confirm', () => {
    assert.equal(leavingUrl(click('http://curriculum1.test/curricula/drafts'), page), 'http://curriculum1.test/curricula/drafts');
    assert.equal(leavingUrl(click(page + '#map'), page), null, 'same page');
    assert.equal(leavingUrl(click('http://curriculum1.test/x', {ctrlKey: true}), page), null, 'new tab');
    assert.equal(leavingUrl(click('http://curriculum1.test/x', {button: 1}), page), null, 'middle click');
    assert.equal(leavingUrl(click('http://curriculum1.test/x', {target: '_blank'}), page), null, 'new window');
    assert.equal(leavingUrl(click('http://curriculum1.test/x', {download: true}), page), null, 'download');
    assert.equal(leavingUrl(click('http://curriculum1.test/x', {defaultPrevented: true}), page), null, 'handled elsewhere');
    assert.equal(leavingUrl(click('', {noLink: true}), page), null, 'not a link');
});

test('the confirmation uses plain wording', () => {
    assert.deepEqual(LEAVE_CONFIRMATION, {action: 'leave-page', title: 'Leave without saving?',
        message: 'Your changes to this curriculum will be lost.', curriculum: '', label: 'Leave page'});
});
