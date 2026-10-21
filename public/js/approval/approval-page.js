import { initializeNavigationLoading, loading } from "../shared/http.js";

export function initializeApprovalPage() {
    const form = document.querySelector("[data-approval-filters]");
    if (!form) return;
    initializeNavigationLoading();
    form.addEventListener("change", (event) => {
        if (event.target.matches("select[name]")) form.requestSubmit();
    });
    form.addEventListener("submit", () => loading(true, "Updating curricula..."));
    // Keep the submit button as a fallback when page scripts are unavailable.
    form.querySelector('[type="submit"]').hidden = true;
}
