import { initializeNavigationLoading } from "../shared/http.js";

export function initializeAccess() {
    initializeNavigationLoading();
    document.querySelectorAll("[data-access-form]").forEach((form) => {
        const role = form.querySelector('[name="role"]');
        const assignments = form.querySelector("[data-program-assignments]");
        const help = form.querySelector("[data-role-scope]");
        const college = form.querySelector("[data-college-select]");
        function showPrograms() {
            form.querySelectorAll("[data-program-college]").forEach((option) => {
                option.hidden = option.dataset.programCollege !== college.value;
            });
        }
        college.addEventListener("change", showPrograms);
        function update() {
            const chair = role.value === "Department Chair";
            assignments.hidden = !chair;
            assignments.disabled = !chair;
            college.required = chair;
            help.textContent = {
                ADMIN: "ADMIN can view approved curricula across all colleges and departments. No program assignments are needed.",
                OLOI: "OLOI can view and review curricula across all colleges and departments. No program assignments are needed.",
                "Department Chair": "Choose the college whose programs this Department Chair can access.",
            }[role.value] ?? "Choose a module role.";
        }
        role.addEventListener("change", update);
        update();
        showPrograms();
    });
}
