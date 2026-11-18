import { confirmAction } from '../shared/confirmation-dialog.js';

/** The app's own dialog for links inside the app (the browser's dialog would leave the "Opening page…" overlay stuck). */
export const LEAVE_CONFIRMATION = {
    action: 'leave-page',
    title: 'Leave without saving?',
    message: 'Your changes to this curriculum will be lost.',
    curriculum: '',
    label: 'Leave page',
};

/** Tracks whether the entry form has changes that are not saved yet. Changes before start() (page setup) don't count. */
export function createUnsavedChanges() {
    let started = false;
    let dirty = false;

    return {
        get dirty() { return dirty; },
        start() { started = true; },
        markDirty() { if (started) dirty = true; },
        markSaved() { dirty = false; },
        /** Closing the tab, reloading or Back: the browser shows its own "Leave site?" dialog. */
        beforeUnload(event) {
            if (!dirty) return;
            event.preventDefault();
            event.returnValue = '';
        },
    };
}

/** The URL a click would leave this page for, or null (new tab, download, same page, handled elsewhere, not a link). */
export function leavingUrl(event, currentHref) {
    const link = event.target?.closest?.('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey ||
        event.altKey || link.hasAttribute('download') || (link.target && link.target !== '_self')) return null;
    const destination = new URL(link.href, currentHref);
    const current = new URL(currentHref);
    if (destination.origin === current.origin && destination.pathname === current.pathname &&
        destination.search === current.search) return null;

    return destination.href;
}

/**
 * Warns before leaving the entry page with unsaved changes (MD/Codebase_Explained.md, "Manual entry").
 * Typing or changing a field marks the page dirty; search/filter boxes don't. Saving calls changes.markSaved().
 */
export function guardUnsavedChanges(root, changes) {
    root.addEventListener('input', markFromField, true);
    root.addEventListener('change', markFromField, true);
    window.addEventListener('beforeunload', event => changes.beforeUnload(event));
    // Capture phase: runs before the navigation overlay's handler, which skips prevented clicks.
    document.addEventListener('click', event => {
        if (!changes.dirty) return;
        const url = leavingUrl(event, window.location.href);
        if (!url) return;
        event.preventDefault();
        confirmAction(LEAVE_CONFIRMATION).then(leave => {
            if (!leave) return;
            changes.markSaved();
            window.location.assign(url);
        });
    }, true);

    function markFromField(event) {
        if (event.target.matches?.('[type="search"], [data-editor-search]')) return;
        changes.markDirty();
    }
}
