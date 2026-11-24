import { loading, feedback } from "../shared/http.js";
import { confirmAction, cancelConfirmation } from '../shared/confirmation-dialog.js';

function confirmationMessage(form, action) {
    if (form.dataset.programRequest === 'true') {
        const options = {
            submit: {title: 'Submit program to OLOI?', label: 'Submit program',
                message: 'Send the saved program details for review. Editing will be locked while it is For Approval.'},
            approve: {title: 'Approve program?', label: 'Approve program',
                message: 'Make this program available for curriculum entry using the confirmed CAIS mapping. Each curriculum will need its own review.'},
            return: {title: 'Return program for corrections?', label: 'Return for corrections',
                message: 'Share your remarks with the Chair. Saved corrections are required before resubmission.'},
        }[action];
        return options ? {...options, action, curriculum: form.dataset.curriculumLabel} : null;
    }
    // OLOI's actions match ApprovalService::DECISIONS. CHED is not a user: OLOI records CHED's decision.
    const returnMessage = 'Your remarks will be shared with the Department Chair. They must save corrections before submitting again.';
    const options = {
        submit: {title: 'Submit to OLOI?', label: 'Submit to OLOI',
            message: 'Send this curriculum for review. Editing will be locked while it is For Approval.'},
        'approve-oloi': {title: 'Approve and send to CHED?', label: 'Approved by OLOI, waiting for CHED',
            message: 'The curriculum stays locked as Waiting for CHED. Record CHED\'s decision here once it arrives.'},
        approve: {title: 'Record approval by OLOI and CHED?', label: 'Approved by OLOI and CHED',
            message: form.dataset.isProposal === 'true' ? 'This creates the official curriculum version.'
                : 'This curriculum will be marked as Approved.'},
        'return-draft': {title: 'Return for draft corrections?', label: 'Return for draft corrections',
            message: returnMessage},
        'return-ched': {title: 'Return for corrections in accordance with CHED?', label: 'Return for CHED corrections',
            message: returnMessage},
    }[action];
    return options ? {...options, action, curriculum: form.dataset.curriculumLabel || 'Selected curriculum'} : null;
}

function resetPendingForm(form) {
    delete form.dataset.submitting;
    form.removeAttribute('aria-busy');
    form.querySelector('[data-approval-pending-action]')?.remove();
    form.querySelector('[data-approval-confirmed]')?.remove();
    form.querySelectorAll('button[type="submit"]').forEach(button => {
        button.disabled = button.dataset.approvalDisabled === 'true';
        button.textContent = button.dataset.approvalLabel;
        delete button.dataset.approvalLabel;
        delete button.dataset.approvalDisabled;
    });
}

export function initializeApprovalActions() {
    // Delegation keeps the guard active after catalog fragments are replaced.
    document.addEventListener("submit", async (event) => {
        const form = event.target;
        if (!form.matches("[data-approval-action-form]")) return;
        event.preventDefault();
        if (form.dataset.submitting === "true" || form.dataset.confirming === 'true') return;
        const action = event.submitter?.name === 'action'
            ? event.submitter.value : form.querySelector('input[name="action"]')?.value;
        const remarks = form.querySelector('[name="remarks"]');
        const error = form.querySelector("[data-approval-remarks-error]");
        // "return" is a program request; "return-draft" and "return-ched" are curricula. All need remarks.
        if (action?.startsWith("return") && !remarks.value.trim()) {
            event.preventDefault();
            error.textContent = "Enter remarks explaining the corrections needed before returning this curriculum.";
            error.hidden = false;
            remarks.setAttribute("aria-invalid", "true");
            remarks.focus();
            return;
        }
        // Recording CHED's approval needs the date CHED noted the contents. Program requests have no such field.
        const chedDate = form.querySelector('[name="ched_noted_on"]');
        if (action === "approve" && chedDate && !chedDate.value) {
            const chedError = form.querySelector("[data-approval-ched-error]");
            chedError.textContent = "Enter the date CHED noted the contents.";
            chedError.hidden = false;
            chedDate.setAttribute("aria-invalid", "true");
            chedDate.focus();
            return;
        }
        const options = confirmationMessage(form, action);
        if (!options) return;
        form.dataset.confirming = 'true';
        try {
            if (!await confirmAction(options) || !form.isConnected || !form.reportValidity()) return;
            // Add acknowledgement only after confirmation. Cancel never changes the form or record.
            const confirmed = document.createElement('input');
            confirmed.type = 'hidden';
            confirmed.name = 'confirmed';
            confirmed.value = '1';
            confirmed.dataset.approvalConfirmed = '';
            form.append(confirmed);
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
                event.submitter.textContent = action.startsWith("return") ? "Returning..."
                    : {approve: "Approving...", 'approve-oloi': "Approving...", submit: "Submitting..."}[action] ?? "Saving...";
            }
            loading(true, "Saving curriculum decision...");
            HTMLFormElement.prototype.submit.call(form);
        } catch {
            if (form.dataset.submitting === 'true') resetPendingForm(form);
            loading(false);
            feedback('The confirmation could not be completed. Refresh the page and try again.');
        } finally {
            delete form.dataset.confirming;
        }
    });
    document.addEventListener("input", (event) => {
        const form = event.target.closest("[data-approval-action-form]");
        if (!form || event.target.name !== "remarks") return;
        event.target.setAttribute("aria-invalid", "false");
        form.querySelector("[data-approval-remarks-error]").hidden = true;
    });
    window.addEventListener("pageshow", () => {
        cancelConfirmation();
        document.querySelectorAll('[data-approval-action-form][data-submitting="true"]').forEach((form) => {
            resetPendingForm(form);
        });
    });
}
