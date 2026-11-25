import { initializeNavigationLoading } from "../shared/http.js";
import { confirmAction } from "../shared/confirmation-dialog.js";

/** The confirmation box shown before the Super Admin deactivates an account (MD/32). */
export function deactivationOptions(name) {
    return {
        action: "deactivate",
        title: "Deactivate this account?",
        message: "They will be signed out and cannot sign in until you reactivate the account. Their name stays on approvals and change logs.",
        curriculum: name,
        subject: "User",
        label: "Deactivate",
    };
}

export function initializeAccess() {
    initializeNavigationLoading();
    // One listener for every Deactivate form, so rows added later are covered too.
    document.addEventListener("submit", async (event) => {
        const form = event.target.closest?.("[data-confirm-deactivate]");
        if (!form) return;
        event.preventDefault();
        if (await confirmAction(deactivationOptions(form.dataset.userName))) form.submit();
    });
    document.querySelectorAll("[data-access-form]").forEach((form) => {
        const role = form.querySelector('[name="role"]');
        const assignments = form.querySelector("[data-program-assignments]");
        const help = form.querySelector("[data-role-scope]");
        const college = form.querySelector("[data-college-select]");
        const department = form.querySelector("[data-department-select]");
        function showPrograms() {
            let count = 0;
            form.querySelectorAll("[data-program-departments]").forEach((option) => {
                option.hidden = !JSON.parse(option.dataset.programDepartments).includes(department.value);
                if (!option.hidden) count += 1;
            });
            form.querySelector("[data-no-programs]").hidden = !department.value || count > 0;
        }
        function showDepartments() {
            department.querySelectorAll("[data-college]").forEach((option) => {
                option.hidden = option.dataset.college !== college.value;
                option.disabled = option.hidden;
            });
            if (department.selectedOptions[0]?.disabled) department.value = "";
            showPrograms();
        }
        college.addEventListener("change", showDepartments);
        department.addEventListener("change", showPrograms);
        function update() {
            const chair = role.value === "Department Chair";
            assignments.hidden = !chair;
            assignments.disabled = !chair;
            college.required = chair;
            department.required = chair;
            // Each role option carries its description (Roles::DESCRIPTIONS), so the texts live in one place.
            help.textContent = role.selectedOptions[0]?.dataset.description || "Choose a module role.";
        }
        role.addEventListener("change", update);
        update();
        showDepartments();
    });
}
