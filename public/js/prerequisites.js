import { semesterLabel } from "./checklist.js";

function createRowKey() {
    if (typeof globalThis.crypto.randomUUID === "function") {
        return globalThis.crypto.randomUUID();
    }
    // randomUUID may be unavailable on HTTP LAN hosts. getRandomValues also
    // works there and keeps UUID v4 row keys compatible with server validation.
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0"));
    return [
        hex.slice(0, 4).join(""),
        hex.slice(4, 6).join(""),
        hex.slice(6, 8).join(""),
        hex.slice(8, 10).join(""),
        hex.slice(10).join(""),
    ].join("-");
}

export function preparePrerequisites(row) {
    return {
        ...row,
        row_key: row.row_key ?? createRowKey(),
        prerequisite_subjects: row.prerequisite_subjects ?? [],
        prerequisite_text: Object.hasOwn(row, "prerequisite_text")
            ? row.prerequisite_text
            : row.prerequisites,
    };
}

function placement(row) {
    const year = Number(row.year_level);
    const semester = Number(row.semester);
    return Number.isInteger(year) &&
        year >= 1 &&
        year <= 10 &&
        Number.isInteger(semester) &&
        semester >= 1 &&
        semester <= 4
        ? year * 4 + semester
        : null;
}

export function earlierSubjects(rows, row) {
    const current = placement(row);
    if (current === null) return [];
    return rows.filter(
        (subject) =>
            subject.row_key !== row.row_key &&
            subject.entry_type !== "Elective option" &&
            String(subject.code ?? "").trim() &&
            String(subject.title ?? "").trim() &&
            placement(subject) !== null &&
            placement(subject) < current,
    );
}

export function renderPrerequisites(node, row, rows, index) {
    const choices = earlierSubjects(rows, row);
    const eligible = new Set(choices.map((subject) => subject.row_key));
    const group = node.querySelector("[data-prerequisite-group]");
    group.name = `rows.${index}.prerequisite_subjects`;
    group.setAttribute("aria-describedby", `${group.name}-error`);
    group.querySelector("[data-error]").dataset.error = group.name;
    group.querySelector("[data-error]").id = `${group.name}-error`;
    const search = group.querySelector("[data-prerequisite-search]");
    search.id = `row-${index}-prerequisite-search`;
    group.querySelector("[data-prerequisite-search-label]").htmlFor = search.id;
    const list = group.querySelector("[data-prerequisite-choices]");
    const selected = group.querySelector("[data-prerequisite-selected]");
    list.replaceChildren();
    selected.replaceChildren();
    group.querySelector("[data-prerequisite-count]").textContent =
        `Choose earlier subjects (${row.prerequisite_subjects.length} selected)`;
    const missing = row.prerequisite_subjects.some((key) => !eligible.has(key));
    group.querySelector("[data-prerequisite-warning]").hidden = !missing;
    group.querySelector("[data-prerequisite-help]").textContent =
        placement(row) === null
            ? "Set the year level and semester to choose earlier subjects."
            : choices.length
              ? "Select all required subjects. You can choose more than one."
              : "No subjects from earlier semesters are available yet.";
    for (const subject of choices) {
        const fragment = group
            .querySelector("[data-prerequisite-choice-template]")
            .content.cloneNode(true);
        const input = fragment.querySelector("input");
        input.value = subject.row_key;
        input.checked = row.prerequisite_subjects.includes(subject.row_key);
        fragment.querySelector("span").textContent =
            `${subject.code} — ${subject.title} (Year ${subject.year_level}, ${semesterLabel(subject.semester)})`;
        list.append(fragment);
    }
    for (const key of row.prerequisite_subjects) {
        const subject = rows.find((item) => item.row_key === key);
        const button = document.createElement("button");
        button.type = "button";
        button.className = "button-secondary text-xs";
        button.dataset.removePrerequisite = key;
        button.textContent = `${subject?.code || "Removed subject"}${eligible.has(key) ? "" : " (not eligible)"} ×`;
        button.setAttribute(
            "aria-label",
            `Remove prerequisite ${subject?.code || "removed subject"}`,
        );
        selected.append(button);
    }
    filterPrerequisites(group);
}

export function filterPrerequisites(group) {
    const query = group
        .querySelector("[data-prerequisite-search]")
        .value.toLocaleLowerCase();
    let visible = 0;
    group
        .querySelectorAll("[data-prerequisite-choices] label")
        .forEach((label) => {
            label.hidden = !label.textContent
                .toLocaleLowerCase()
                .includes(query);
            if (!label.hidden) visible++;
        });
    group.querySelector("[data-prerequisite-empty]").hidden = visible > 0;
}
