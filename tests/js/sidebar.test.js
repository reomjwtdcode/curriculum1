import test from 'node:test';
import assert from 'node:assert/strict';
import {initializeSidebar} from '../../public/js/shared/sidebar.js';

test('mobile menu manages focus, Escape, backdrop, replacement and desktop resizing', () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const events = {};
    const media = {matches: false, addEventListener: (_, callback) => { media.change = callback; }};
    const element = () => ({
        dataset: {}, attributes: {}, hidden: true,
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        focus() { document.activeElement = this; },
    });
    const makeRoot = () => {
        const controls = Object.fromEntries(['sidebar', 'sidebar-toggle', 'sidebar-close', 'sidebar-backdrop', 'sidebar-content', 'college-disclosure'].map(key => [key, element()]));
        const last = element();
        controls.sidebar.querySelector = () => controls['sidebar-close'];
        controls.sidebar.querySelectorAll = () => [controls['sidebar-close'], last];
        return {controls, last, contains: () => true, querySelector: selector => controls[selector.slice(6, -1)]};
    };
    let root = makeRoot();
    const click = selector => events.click({target: {closest: query => query.includes(selector) ? {} : null}});
    const key = (key, shiftKey = false) => events.keydown({key, shiftKey, preventDefault() {}});
    try {
        globalThis.document = {body: {style: {overflow: 'auto'}}, addEventListener: (type, callback) => { events[type] = callback; }};
        globalThis.window = {matchMedia: () => media};
        const sidebar = initializeSidebar(() => root);
        assert.equal(root.controls['college-disclosure'].open, false);
        root.controls['college-disclosure'].open = true;
        events.toggle({target: root.controls['college-disclosure']});
        root = makeRoot();
        sidebar.restore();
        assert.equal(root.controls['college-disclosure'].open, true);
        root.controls['college-disclosure'].open = false;
        events.toggle({target: root.controls['college-disclosure']});
        root = makeRoot();
        sidebar.restore();
        assert.equal(root.controls['college-disclosure'].open, false);
        click('[data-sidebar-toggle]');
        assert.equal(root.controls.sidebar.dataset.open, 'true');
        assert.equal(root.controls['sidebar-toggle'].attributes['aria-expanded'], 'true');
        assert.equal(root.controls['sidebar-content'].inert, true);
        assert.equal(root.controls['sidebar-backdrop'].hidden, false);
        assert.equal(document.body.style.overflow, 'hidden');
        key('Tab', true);
        assert.equal(document.activeElement, root.last);
        key('Tab');
        assert.equal(document.activeElement, root.controls['sidebar-close']);
        key('Escape');
        assert.equal(document.activeElement, root.controls['sidebar-toggle']);
        assert.equal(document.body.style.overflow, 'auto');
        for (const selector of ['[data-sidebar-close]', '[data-sidebar-backdrop]', '[data-sidebar] [data-action]']) {
            click('[data-sidebar-toggle]');
            click(selector);
            assert.equal(root.controls.sidebar.dataset.open, 'false');
        }
        click('[data-sidebar-toggle]');
        sidebar.close();
        root = makeRoot(); // AJAX replaces the explorer DOM, listeners must use the new root.
        click('[data-sidebar-toggle]');
        assert.equal(root.controls.sidebar.dataset.open, 'true');
        media.matches = true;
        media.change();
        assert.equal(root.controls['sidebar-content'].inert, false);
        assert.equal(document.body.style.overflow, 'auto');
        assert.equal(root.controls.sidebar.attributes['aria-modal'], undefined);
    } finally {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
    }
});

test('on editor pages (focus mode) the menu opens as a drawer on wide screens too', () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const events = {};
    const element = () => ({dataset: {}, attributes: {}, hidden: true,
        setAttribute(name, value) { this.attributes[name] = value; }, removeAttribute(name) { delete this.attributes[name]; },
        focus() { document.activeElement = this; }});
    const controls = Object.fromEntries(['sidebar', 'sidebar-toggle', 'sidebar-close', 'sidebar-backdrop', 'sidebar-content'].map(key => [key, element()]));
    controls.sidebar.querySelector = () => controls['sidebar-close'];
    const root = (focus) => ({dataset: focus ? {workspaceFocus: ''} : {}, contains: () => true, querySelector: selector => controls[selector.slice(6, -1)]});
    let current = root(true);
    const click = selector => events.click({target: {closest: query => query.includes(selector) ? {} : null}});
    try {
        globalThis.document = {body: {style: {overflow: 'auto'}}, addEventListener: (type, callback) => { events[type] = callback; }};
        globalThis.window = {matchMedia: () => ({matches: true, addEventListener() {}})};
        initializeSidebar(() => current);
        click('[data-sidebar-toggle]');
        assert.equal(controls.sidebar.dataset.open, 'true');
        assert.equal(controls['sidebar-backdrop'].hidden, false);
        assert.equal(controls.sidebar.attributes['aria-modal'], 'true');
        click('[data-sidebar-backdrop]');
        assert.equal(controls.sidebar.dataset.open, 'false');

        current = root(false); // Other pages keep the fixed sidebar on wide screens.
        click('[data-sidebar-toggle]');
        assert.equal(controls.sidebar.dataset.open, 'false');
    } finally {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
    }
});
