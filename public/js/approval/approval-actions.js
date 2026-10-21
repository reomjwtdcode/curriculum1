import { loading } from "../shared/http.js";

export function initializeApprovalActions() {
    // Delegation keeps the guard active after catalog fragments are replaced.
    document.addEventListener("submit", (event) => {
        const form = event.target;
        if (!form.matches("[data-approval-action-form]")) return;
        if (form.dataset.submitting === "true") {
            event.preventDefault();
            return;
        }
        const action = event.submitter?.value ?? form.querySelector('input[name="action"]')?.value;
        const remarks = form.querySelector('[name="remarks"]');
        const error = form.querySelector("[data-approval-remarks-error]");
        if (action === "return" && !remarks.value.trim()) {
            event.preventDefault();
            error.textContent = "Enter remarks explaining the corrections needed before returning this curriculum.";
            error.hidden = false;
            remarks.setAttribute("aria-invalid", "true");
            remarks.focus();
            return;
        }
        // Disabled submit buttons are not included in native form submissions.
        // Preserve their chosen action in a hidden field before disabling them.
        if (event.submitter?.name === "action") {
            const chosenAction = document.createElement("input");
            chosenAction.type = "hidden";
            chosenAction.name = "action";
            chosenAction.value = action;
            chosenAction.dataset.approvalPendingAction = "";
            form.append(chosenAction);
        }
        form.dataset.submitting = "true";
        form.setAttribute("aria-busy", "true");
        form.querySelectorAll('button[type="submit"]').forEach((button) => {
            button.dataset.approvalLabel = button.textContent;
            button.dataset.approvalDisabled = String(button.disabled);
            button.disabled = true;
        });
        if (event.submitter) {
            event.submitter.textContent = {approve: "Approving...", return: "Returning...", submit: "Submitting..."}[action] ?? "Saving...";
        }
        loading(true, "Saving curriculum decision...");
    });
    document.addEventListener("input", (event) => {
        const form = event.target.closest("[data-approval-action-form]");
        if (!form || event.target.name !== "remarks") return;
        event.target.setAttribute("aria-invalid", "false");
        form.querySelector("[data-approval-remarks-error]").hidden = true;
    });
    window.addEventListener("pageshow", () => {
        document.querySelectorAll('[data-approval-action-form][data-submitting="true"]').forEach((form) => {
            delete form.dataset.submitting;
            form.removeAttribute("aria-busy");
            form.querySelector("[data-approval-pending-action]")?.remove();
            form.querySelectorAll('button[type="submit"]').forEach((button) => {
                button.disabled = button.dataset.approvalDisabled === "true";
                button.textContent = button.dataset.approvalLabel;
                delete button.dataset.approvalLabel;
                delete button.dataset.approvalDisabled;
            });
        });
    });
}
