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
    panel.replaceChildren(document.createTextNode(message));
    panel.hidden = !message;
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
            target.textContent = messages.join(" ");
            target.hidden = false;
        }
        const input = [...root.querySelectorAll("[name]")].find(
            (node) => node.name === field,
        );
        if (input) {
            input.setAttribute("aria-invalid", "true");
            const details = input.closest("details");
            if (details) details.open = true;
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
    feedback(error.message);
}
