import {request} from '../shared/http.js';

const LOCKED = 'The preview appears once a program is selected.';
const UNAVAILABLE = 'Preview unavailable right now. Your work is not affected.';

/**
 * Live preview beside an entry editor (MD/24_Program_Outcomes.md, MD/25_Curriculum_Map.md).
 * - refresh() waits for a pause (delay ms) and asks send() for the pane's HTML.
 * - Only the latest request may update the pane: the previous one is aborted, and a late answer is ignored.
 * - send(signal) resolves to HTML, or rejects with a RequestError (422 → "paused", anything else → "unavailable").
 * - show(update) gets {state: 'updating' | 'ready' | 'paused' | 'unavailable' | 'locked', html?, message?}.
 * - key() (optional) describes what the preview depends on; when it matches the last drawn state nothing is sent,
 *   so edits elsewhere on the page don't cost a request. A failure or lock forgets it, so the next refresh retries.
 */
export function createLivePreview({send, show, key = null, delay = 300}) {
    let timer = null;
    let controller = null;
    let latest = 0;
    let locked = false;
    let drawn = null;

    async function run() {
        timer = null;
        const current = key?.() ?? null;
        if (current !== null && current === drawn) return;
        controller?.abort();
        controller = new AbortController();
        const id = ++latest;
        show({state: 'updating'});
        try {
            const html = await send(controller.signal);
            if (id === latest && !locked) {
                drawn = current;
                show({state: 'ready', html});
            }
        } catch (error) {
            if (id !== latest || locked || error?.name === 'AbortError') return;
            drawn = null;
            if (error?.status === 422) {
                const first = Object.values(error.errors ?? {})[0];
                show({state: 'paused', message: `Preview paused: ${[first].flat()[0] ?? error.message}`});
            } else {
                show({state: 'unavailable', message: UNAVAILABLE});
            }
        }
    }

    function refresh() {
        if (locked) return;
        clearTimeout(timer);
        timer = setTimeout(run, delay);
    }

    function setLocked(value) {
        if (value === locked) return;
        locked = value;
        if (locked) {
            clearTimeout(timer);
            timer = null;
            controller?.abort();
            latest++;
            drawn = null;
            show({state: 'locked', message: LOCKED});
        } else {
            refresh();
        }
    }

    return {refresh, setLocked};
}

/**
 * Wires a preview pane (<aside data-live-preview data-preview-url>) to the server. collect() returns the request body;
 * while active() is false (the curriculum map is switched off) the pane is hidden and nothing is sent.
 */
export function mountLivePreview(aside, {collect, active = () => true}) {
    const status = aside.querySelector('[data-preview-status]');
    const updating = aside.querySelector('[data-preview-updating]');
    const body = aside.querySelector('[data-preview-body]');
    const preview = createLivePreview({
        send: signal => request(aside.dataset.previewUrl, {method: 'POST', body: collect(), signal}).then(data => data.html),
        key: () => JSON.stringify(collect()),
        show(update) {
            // "Updating…" is visual only; the status line (a live region) announces only problems.
            updating.hidden = update.state !== 'updating';
            if (update.state !== 'updating') status.textContent = update.message ?? '';
            // Server-rendered Blade output: every typed value is already escaped (EntryPreview).
            if (update.state === 'ready') body.innerHTML = update.html;
            if (update.state === 'locked') body.textContent = update.message;
        },
    });

    return {
        refresh() {
            aside.hidden = !active();
            if (!aside.hidden) preview.refresh();
        },
        setLocked(locked) {
            if (!locked) aside.hidden = !active();
            preview.setLocked(locked);
        },
    };
}
