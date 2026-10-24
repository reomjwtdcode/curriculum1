import {request, feedback, loading, initializeNavigationLoading, showErrors} from '../shared/http.js';
import {initializeSelects} from '../shared/searchable-select.js';
import {actionState, filterState, catalogUrl} from './catalog-state.js';
import {initializeSidebar} from '../shared/sidebar.js';
import {initializeApprovalActions} from '../approval/approval-actions.js';

export function initializeExplorer() {
    let root = document.querySelector('[data-explorer]');
    if (!root) return;
    initializeNavigationLoading();
    initializeApprovalActions();
    const sidebar = initializeSidebar(() => root);
    let state = JSON.parse(root.dataset.state);
    let renderedSearch = new URL(window.location.href).search;
    let controller;
    let sequence = 0;
    let debounce;
    function sync() {
        sidebar.restore();
        root.querySelectorAll('[data-filter]').forEach(input => {
            if (input.type === 'checkbox') input.checked = Boolean(state[input.name]);
            else input.value = state[input.name] ?? '';
        });
        initializeSelects(root);
    }
    async function update({push = true, focusHistory = false} = {}) {
        clearTimeout(debounce);
        controller?.abort();
        controller = new AbortController();
        const current = ++sequence;
        const focused = document.activeElement;
        const focusId = focused?.id;
        const cursor = typeof focused?.selectionStart === 'number' ? focused.selectionStart : null;
        root.setAttribute('aria-busy', 'true');
        feedback();
        loading(true, 'Updating catalog...');
        try {
            const data = await request(catalogUrl(state, window.location.href), {signal: controller.signal});
            if (current !== sequence) return;
            loading(false);
            // This fragment is rendered and escaped by our Blade templates.
            const parsed = new DOMParser().parseFromString(data.html, 'text/html');
            const replacement = parsed.querySelector('[data-explorer]');
            if (!replacement) throw new Error('The catalog response was incomplete. Please try again.');
            sidebar.close();
            root.replaceWith(replacement);
            root = replacement;
            state = data.state;
            sync();
            if (push) window.history.pushState(null, '', catalogUrl(state, window.location.href));
            renderedSearch = new URL(window.location.href).search;
            feedback();
            if (focusHistory) {
                const history = root.querySelector('#subject-history');
                history?.scrollIntoView({behavior: 'smooth', block: 'start'});
                history?.focus({preventScroll: true});
            } else if (focusId) {
                const input = document.getElementById(focusId);
                input?.focus({preventScroll: true});
                if (cursor !== null && ['text', 'search'].includes(input?.type)) input.setSelectionRange(cursor, cursor);
            }
        } catch (error) {
            if (current !== sequence || error.name === 'AbortError') return;
            loading(false);
            showErrors(root, error);
            if (error.status !== 422) feedback(error.message, () => update({push}));
        } finally {
            if (current === sequence) {
                loading(false);
                root.removeAttribute('aria-busy');
            }
        }
    }
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-action]');
        if (button && root.contains(button)) {
            state = actionState(state, button.dataset.action, button.dataset.value, button.dataset.field);
            void update({focusHistory: button.dataset.action === 'showHistory'});
        }
        const link = event.target.closest('a[href]');
        if (link?.getAttribute('href')?.startsWith('#')) return;
        if (link && root.contains(link) && new URL(link.href).searchParams.has('page') && !event.ctrlKey && !event.metaKey) {
            event.preventDefault();
            state = filterState(state, 'page', new URL(link.href).searchParams.get('page'));
            void update();
        }
    });
    function changeFilter(event) {
        const input = event.target;
        if (!root.contains(input) || !input.matches('[data-filter]')) return;
        if (['text', 'search'].includes(input.type)) return;
        state = filterState(state, input.name, input.type === 'checkbox' ? input.checked : input.value);
        void update();
    }
    document.addEventListener('change', changeFilter);
    document.addEventListener('selection-change', changeFilter);
    document.addEventListener('input', event => {
        const input = event.target;
        if (!root.contains(input) || !input.matches('input[data-filter]:not([type="checkbox"])')) return;
        state = filterState(state, input.name, input.value);
        clearTimeout(debounce);
        controller?.abort();
        sequence++;
        // Search only after three seconds without another keystroke.
        debounce = setTimeout(() => void update(), 3000);
    });
    document.addEventListener('submit', event => {
        if (root.contains(event.target) && event.target.matches('[data-search-form]')) { event.preventDefault(); void update(); }
    });
    window.addEventListener('popstate', () => {
        if (new URL(window.location.href).search === renderedSearch) return;
        const params = Object.fromEntries(new URL(window.location.href).searchParams);
        state = params;
        void update({push: false});
    });
    sync();
}
