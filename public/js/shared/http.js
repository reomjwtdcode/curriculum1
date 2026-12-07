import {revealDisclosure} from './disclosures.js';

let loadingFocus = null;
let loadingTimer = null;

export function loading(active, message = "Loading...") {
    clearTimeout(loadingTimer);
    loadingTimer = null;
    const overlay = document.getElementById("request-loading");
    const content = document.getElementById("page-content");
    if (!overlay || !content) return;
    if (active) {
        const show = () => {
            loadingTimer = null;
            if (overlay.hidden) loadingFocus = document.activeElement;
            document.getElementById("request-loading-message").textContent = message || "Loading...";
            overlay.hidden = false;
            content.inert = true;
            content.setAttribute("aria-busy", "true");
        };
        // Fast operations finish without briefly flashing a blocking overlay.
        if (overlay.hidden) loadingTimer = setTimeout(show, 750);
        else show();
    }
    if (!active) {
        overlay.hidden = true;
        content.inert = false;
        content.setAttribute("aria-busy", "false");
        if (loadingFocus?.isConnected) loadingFocus.focus({ preventScroll: true });
        loadingFocus = null;
    }
}

export function initializeNavigationLoading() {
    document.addEventListener("click", (event) => {
        const link = event.target.closest("a[href]");
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey ||
            event.shiftKey || event.altKey || link.hasAttribute("download") ||
            (link.target && link.target !== "_self")) return;
        const destination = new URL(link.href, window.location.href);
        const current = new URL(window.location.href);
        if (destination.origin !== current.origin ||
            (destination.pathname === current.pathname && destination.search === current.search)) return;
        // Allow page handlers to cancel links used for AJAX or other interactions.
        queueMicrotask(() => {
            if (!event.defaultPrevented) loading(true, "Opening page...");
        });
    });
    // Back/forward navigation can restore this document from the browser cache.
    window.addEventListener("pageshow", () => loading(false));
    window.addEventListener("pagehide", () => loading(false));
}

export class RequestError extends Error {
    constructor(message, errors = {}, status = 0) {
        super(message);
        this.errors = errors ?? {};
        this.status = status;
    }
}

export async function request(url, { method = "GET", body, signal } = {}) {
    const headers = {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
    };
    if (method !== "GET") {
        headers["X-CSRF-TOKEN"] =
            document.querySelector('meta[name="csrf-token"]')?.content ?? "";
        if (!(body instanceof FormData)) {
            headers["Content-Type"] = "application/json";
            body = JSON.stringify(body);
        }
    }
    let response;
    try {
        response = await fetch(url, {
            method,
            body,
            signal,
            headers,
            credentials: "same-origin",
        });
    } catch (error) {
        if (error.name === "AbortError") throw error;
        throw new RequestError(
            "The server could not be reached. Check your connection and try again.",
        );
    }
    let result;
    try {
        result = await response.json();
    } catch {
        throw new RequestError(
            response.status === 419
                ? "Your session expired. Refresh the page before trying again."
                : "The server returned an unexpected response. Please try again.",
            {},
            response.status,
        );
    }
    if (!response.ok || result.success !== true) {
        throw new RequestError(
            result.message ?? "The request could not be completed.",
            result.errors,
            response.status,
        );
    }
    return result.data;
}

export function feedback(message = "", retry = null) {
    const panel = document.getElementById("request-feedback");
    const text = document.createElement("p");
    text.className = "font-semibold leading-relaxed";
    text.textContent = message;
    panel.replaceChildren(text);
    panel.hidden = !message;
    if (message) {
        const close = document.createElement("button");
        close.type = "button";
        close.className = "mt-3 text-xs font-semibold underline";
        close.textContent = "Dismiss message";
        close.addEventListener("click", () => { panel.hidden = true; });
        panel.append(close);
    }
    if (retry) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "button-secondary ml-3";
        button.textContent = "Try again";
        button.addEventListener("click", retry, { once: true });
        panel.append(button);
    }
}

export function clearErrors(root) {
    root.querySelectorAll("[data-error]").forEach((node) => {
        node.textContent = "";
        node.hidden = true;
    });
    root.querySelectorAll('[aria-invalid="true"]').forEach((node) =>
        node.setAttribute("aria-invalid", "false"),
    );
}

export function showErrors(root, error) {
    clearErrors(root);
    for (const [field, messages] of Object.entries(error.errors ?? {})) {
        const target = [...root.querySelectorAll("[data-error]")].find(
            (node) => node.dataset.error === field,
        );
        if (target) {
            target.textContent = messages.join(" ").replace(/rows\.\d+\.([a-z_]+)(?:\.\d+)?/g, (_, name) => name.replaceAll('_', ' '));
            target.hidden = false;
        }
        let input = [...root.querySelectorAll("[name]")].find(
            (node) => node.name === field,
        );
        if (input?.type === "hidden" && input.dataset.rowField === "code") {
            input = input.closest("[data-row]")?.querySelector('[data-code-part="number"]') ?? input;
        }
        if (input?.type === "hidden" && input.closest("[data-effective-year]")) {
            // Both year boxes are marked; the cursor goes to the first.
            const boxes = input.closest("[data-effective-year]").querySelectorAll("[data-effective-year-first], [data-effective-year-second]");
            boxes.forEach((box) => box.setAttribute("aria-invalid", "true"));
            input = boxes[0] ?? input;
        }
        if (input) {
            input.setAttribute("aria-invalid", "true");
            revealDisclosure(input);
            const panel = input.closest("[data-select-panel]");
            if (panel) {
                panel.hidden = false;
                panel.parentElement
                    .querySelector("[data-select-trigger]")
                    .setAttribute("aria-expanded", "true");
            }
        }
    }
    const first = root.querySelector('[aria-invalid="true"]');
    if (first) {
        first.focus();
        first.scrollIntoView({ block: "center" });
    }
    const issues = Object.entries(error.errors ?? {});
    feedback(issues.length ? "Your changes haven't been saved yet" : error.message);
    if (issues.length) {
        const list = document.createElement("ul");
        list.className = "mt-3 max-h-48 list-disc space-y-2 overflow-y-auto pl-5 text-sm";
        for (const [field, messages] of issues) {
            const item = document.createElement("li");
            const row = /^rows\.(\d+)\./.exec(field);
            const subject = row ? root.querySelector(`[data-row][data-index="${row[1]}"]`) : null;
            const code = subject?.querySelector('[data-row-field="code"]')?.value;
            const year = subject?.querySelector('[data-row-field="year_level"]')?.value;
            const semester = subject?.querySelector('[data-row-field="semester"]')?.value;
            const title = subject?.querySelector('[data-row-field="title"]')?.value;
            const label = `${code || title || 'Course without a catalog code'} · Year ${year || '?'} / ${semester === '3' ? 'Mid Year/Summer' : `Semester ${semester || '?'}`}`;
            const message = String(Array.isArray(messages) ? messages.join(" ") : messages)
                .replace(/rows\.\d+\.([a-z_]+)(?:\.\d+)?/g, (_, name) => name.replaceAll('_', ' '));
            if (subject) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'text-left underline font-semibold';
                button.textContent = `${label}: ${message} — Locate course`;
                button.addEventListener('click', () => root.dispatchEvent(new CustomEvent('locate-course-error', { detail: { field } })));
                item.append(button);
            } else {
                item.textContent = message;
            }
            list.append(item);
        }
        document.getElementById("request-feedback").append(list);
    }
}
