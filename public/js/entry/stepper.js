// Curriculum entry stepper: one section ([data-step]) visible at a time (docs/superpowers/specs/2026-11-19-entry-stepper-design.md).

export const STEP_COUNT = 5;

const ERROR_STEPS = {programOutcomes: 2, programObjectives: 2, rows: 3, semesterNotes: 3, curriculumMap: 4, reviewed: 5};
const IGNORED_ERRORS = new Set(['draftToken', 'workingDraftId']);

/** The earliest step owning one of the server's error keys, or null when none does. */
export function stepForErrors(keys) {
    const steps = keys
        .map(key => key.split('.')[0])
        .filter(prefix => !IGNORED_ERRORS.has(prefix))
        .map(prefix => ERROR_STEPS[prefix] ?? 1);

    return steps.length ? Math.min(...steps) : null;
}

/** The wanted step when it exists and is unlocked; otherwise step 1. */
export function resolveStep(wanted, isUnlocked) {
    return Number.isInteger(wanted) && wanted >= 1 && wanted <= STEP_COUNT && isUnlocked(wanted) ? wanted : 1;
}

/**
 * The step a page opens on. A remembered step that is still locked waits ("pending") only when restoreLater is set
 * (a resumed draft whose program is still loading); otherwise it is dropped, so a fresh page never jumps ahead later.
 */
export function startStep(saved, isUnlocked, restoreLater) {
    const step = resolveStep(saved, isUnlocked);
    const waits = restoreLater && step !== saved && Number.isInteger(saved) && saved > 1 && saved <= STEP_COUNT;

    return {step, pending: waits ? saved : null};
}

/** After the locks change: open a waiting step once it unlocks, else stay, or go back to step 1 when locked. */
export function refreshStep({current, pending, isUnlocked}) {
    if (pending && pending !== current && isUnlocked(pending)) return {step: pending, pending: null};

    return {step: isUnlocked(current) ? current : 1, pending};
}

/**
 * Whether the bottom bar (Save / Back / Next) is floating over the step: its own place, marked by the element right
 * after it, is below the screen. On a short step the bar sits in its own place and needs no top line or shadow.
 */
export function barFloats(endTop, screenHeight) {
    return endTop > screenHeight + 1;
}

/** Why Import's Next is locked: the program choice first, then the PDF extraction. */
export function importLockReason(selectionMessage, extracted) {
    return selectionMessage || (extracted ? '' : 'Extract the Program of Study to continue.');
}

const storageKey = url => `entry-step:${new URL(url, window.location.href).pathname}`;

function readStep(key) {
    try {
        return Number(window.sessionStorage.getItem(key));
    } catch {
        return NaN;
    }
}

function writeStep(key, step) {
    try {
        window.sessionStorage.setItem(key, String(step));
    } catch {
        // Private windows or blocked storage: the page then reopens on step 1.
    }
}

/**
 * Shows one [data-step] section at a time inside root. Without the step bar ([data-entry-stepper]) nothing is hidden.
 * isUnlocked(step) says whether a step may be opened; onChange(step) runs when another step is shown;
 * lockReason() explains a locked Next; restoreLater lets a remembered step open once it unlocks (resumed drafts).
 */
export function mountStepper(root, {isUnlocked, onChange = () => {}, lockReason = () => '', restoreLater = false}) {
    const nav = root.querySelector('[data-entry-stepper]');
    if (!nav) return null;
    const sections = [...root.querySelectorAll('[data-step]')];
    const targets = [...nav.querySelectorAll('[data-step-target]')];
    const back = root.querySelector('[data-step-back]');
    const next = root.querySelector('[data-step-next]');
    const reason = root.querySelector('[data-step-lock-reason]');
    const key = storageKey(window.location.href);
    let current = 0;
    let pending = null;
    let claimedInvalid = false;

    function apply() {
        for (const target of targets) {
            const step = Number(target.dataset.stepTarget);
            target.disabled = step !== 1 && !isUnlocked(step);
            if (step === current) target.setAttribute('aria-current', 'step');
            else target.removeAttribute('aria-current');
        }
        if (back) back.hidden = current === 1;
        if (next) {
            next.hidden = current === STEP_COUNT;
            next.disabled = !isUnlocked(current + 1);
        }
        if (reason) {
            reason.textContent = next && !next.hidden && next.disabled ? lockReason() : '';
            reason.hidden = !reason.textContent;
        }
    }

    function show(step, {focus = false} = {}) {
        const target = resolveStep(step, isUnlocked);
        const changed = target !== current;
        current = target;
        for (const section of sections) section.hidden = Number(section.dataset.step) !== current;
        apply();
        writeStep(key, current);
        if (focus) {
            const section = sections.find(item => !item.hidden);
            // The step bar is pinned, so scroll to the new step's top (its scroll-margin clears the pinned bars),
            // but only when that top is out of view: at the top of the page nothing moves.
            const margin = section ? parseFloat(getComputedStyle(section).scrollMarginTop) || 0 : 0;
            if (section && section.getBoundingClientRect().top < margin) section.scrollIntoView({block: 'start'});
            const heading = section?.querySelector('h2');
            if (heading) {
                heading.tabIndex = -1;
                heading.focus({preventScroll: true});
            }
        }
        if (changed) onChange(current);
    }

    /** Opens the step that contains element, so the caller can focus it. */
    function showFor(element) {
        const section = element?.closest('[data-step]');
        if (section?.hidden) show(Number(section.dataset.step));
    }

    function refresh() {
        const decision = refreshStep({current, pending, isUnlocked});
        pending = decision.pending;
        if (decision.step !== current) show(decision.step);
        else apply();
    }

    const go = step => {
        pending = null;
        show(step, {focus: true});
    };
    nav.addEventListener('click', event => {
        const target = event.target.closest('[data-step-target]');
        if (target && !target.disabled) go(Number(target.dataset.stepTarget));
    });
    back?.addEventListener('click', () => go(current - 1));
    next?.addEventListener('click', () => go(current + 1));

    // The browser cannot focus an invalid field on a hidden step: open that step, then show the message.
    // Only the first invalid field of one check counts; a listener that already handled it (preventDefault) wins.
    root.addEventListener('invalid', event => {
        if (claimedInvalid) return;
        claimedInvalid = true;
        setTimeout(() => { claimedInvalid = false; });
        if (event.defaultPrevented || !event.target.closest('[data-step]')?.hidden) return;
        showFor(event.target);
        setTimeout(() => event.target.reportValidity());
    }, true);

    // The bar's top line and shadow show only while it floats (CSS: [data-floating]). The observer also fires when a
    // step change, typing or a resize moves the bar's own place across the bottom of the screen.
    const footer = root.querySelector('[data-step-footer]');
    const footerEnd = root.querySelector('[data-step-footer-end]');
    if (footer && footerEnd && 'IntersectionObserver' in window) {
        new IntersectionObserver(([entry]) => {
            footer.dataset.floating = String(barFloats(entry.boundingClientRect.top, entry.rootBounds?.height ?? window.innerHeight));
        }).observe(footerEnd);
    }

    root.dataset.stepperReady = '';
    const start = startStep(readStep(key), isUnlocked, restoreLater);
    pending = start.pending;
    show(start.step);

    return {
        show: step => go(step),
        showFor,
        refresh,
        current: () => current,
        /** Remember the current step for the page a save is about to open (same step after the reload). */
        rememberFor: url => writeStep(storageKey(url), current),
        /** The work was submitted: reopening this page starts again at step 1. */
        forget: () => writeStep(key, 1),
    };
}
