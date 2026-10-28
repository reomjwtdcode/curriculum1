import { initializeNavigationLoading } from "../shared/http.js";

export function initializeAccess() {
    initializeNavigationLoading();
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
            help.textContent = {
                ADMIN: "ADMIN can view approved curricula across all colleges and departments. No program assignments are needed.",
                OLOI: "OLOI can view and review curricula across all colleges and departments. No program assignments are needed.",
                "Department Chair": "Choose the college and department whose primary and supporting programs this chair can access.",
            }[role.value] ?? "Choose a module role.";
        }
        role.addEventListener("change", update);
        update();
        showDepartments();
    });
}
