export function initializeSidebar(getRoot) {
    const desktop = window.matchMedia('(min-width: 64rem)');
    let open = false;
    let previousOverflow = '';
    let collegesOpen = false;

    function restore() {
        const disclosure = getRoot().querySelector('[data-college-disclosure]');
        if (disclosure) disclosure.open = collegesOpen;
    }

    document.addEventListener('toggle', event => {
        if (event.target === getRoot().querySelector('[data-college-disclosure]')) collegesOpen = event.target.open;
    }, true);

    function close() {
        if (!open) return;
        setOpen(false);
        getRoot().querySelector('[data-sidebar-toggle]')?.focus();
    }

    function setOpen(value) {
        const root = getRoot();
        const sidebar = root.querySelector('[data-sidebar]');
        // Editor pages (data-workspace-focus) hide the sidebar on wide screens too, so it opens as a drawer there.
        const focus = root.dataset?.workspaceFocus !== undefined;
        open = value && (!desktop.matches || focus);
        sidebar.dataset.open = String(open);
        root.querySelector('[data-sidebar-toggle]').setAttribute('aria-expanded', String(open));
        root.querySelector('[data-sidebar-backdrop]').hidden = !open;
        root.querySelector('[data-sidebar-content]').inert = open;
        if (open) {
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
            sidebar.querySelector('[data-sidebar-close]').focus();
        } else {
            document.body.style.overflow = previousOverflow;
            sidebar.removeAttribute('role');
            sidebar.removeAttribute('aria-modal');
        }
    }

    document.addEventListener('click', event => {
        const root = getRoot();
        if (!root.contains(event.target)) return;
        if (event.target.closest('[data-sidebar-toggle]')) setOpen(!open);
        else if (event.target.closest('[data-sidebar-close], [data-sidebar-backdrop], [data-sidebar] [data-action]')) close();
    });
    document.addEventListener('keydown', event => {
        if (!open) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'Tab') {
            const controls = [...getRoot().querySelector('[data-sidebar]').querySelectorAll('button:not(:disabled), a[href], summary')]
                .filter(node => !node.getClientRects || node.getClientRects().length > 0);
            const first = controls[0];
            const last = controls.at(-1);
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
    desktop.addEventListener('change', close);
    restore();
    return {close, restore};
}
