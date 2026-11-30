export function semesterLabel(value) {
    return Number(value) === 3 ? "Mid Year/Summer" : `Semester ${value || "?"}`;
}

export function validUnitInput(value) {
    return /^[0-9]{1,2}$/.test(String(value)) && Number(value) <= 12;
}

export function unitLimitError(row) {
    const fields = [row.lecture_units, row.laboratory_units, row.units];
    if (fields.some((value) => value !== null && value !== undefined && value !== "" && !validUnitInput(value))) {
        return "Use whole numbers from 0 to 12 only.";
    }
    if (Number(row.lecture_units || 0) + Number(row.laboratory_units || 0) > 12) {
        return "Maximum total is 12 units. Reduce lecture or laboratory units.";
    }
    if ([row.lecture_units, row.laboratory_units].some((value) => value === null || value === undefined || value === "")) {
        return "Lecture and laboratory units are required. Enter 0 if there are no units.";
    }
    if (row.units === null || row.units === undefined || row.units === "") {
        return "Total units is required. Enter lecture and laboratory units to calculate it.";
    }
    return "";
}

// A lecture-only or laboratory-only subject is normal; only a zero total needs a second look.
export function zeroUnitWarning(row) {
    return validUnitInput(row.units) && Number(row.units) === 0
        ? "0 units entered. Check that zero is intentional before saving."
        : "";
}

export function blankRow(previous = {}, page = null) {
    return {
        code: "",
        title: "",
        lecture_units: "",
        laboratory_units: "",
        units: "",
        prerequisites: "",
        year_level: previous.year_level ?? 1,
        semester: previous.semester ?? 1,
        entry_type: "Checklist course",
        elective_group: "",
        specialization: "",
        source_page: page,
    };
}

export function checklistSummary(rows) {
    const checklist = rows.filter(
        (row) => row.entry_type !== "Elective option",
    );
    const semesters = new Map();
    let units = 0;
    let missing = 0;
    for (const row of checklist) {
        const valid =
            row.units !== null &&
            String(row.units).trim() !== "" &&
            validUnitInput(row.units);
        const amount = valid ? Number(row.units) : 0;
        if (!valid) missing++;
        units += amount;
        const placement = `Year ${row.year_level || "?"} / ${semesterLabel(row.semester)}`;
        semesters.set(placement, (semesters.get(placement) ?? 0) + amount);
    }
    return {
        count: checklist.length,
        options: rows.length - checklist.length,
        units,
        missing,
        semesters,
    };
}

export function calculatedUnits(row) {
    const cells = [row.lecture_units, row.laboratory_units].map((value) =>
        String(value ?? ""),
    );
    const numbers = cells.filter((value) => value !== "");
    if (
        numbers.length !== 2 ||
        numbers.some((value) => !validUnitInput(value))
    )
        return "";
    const total = numbers.reduce((sum, value) => sum + Number(value), 0);
    return total <= 12
        ? String(total)
        : "";
}

export function updateRow(row, field, value) {
    // Empty placement is nullable for elective options; source text stays verbatim.
    const next = {
        ...row,
        [field]:
            ["year_level", "semester"].includes(field) && value === ""
                ? null
                : value,
    };
    // Manual and PDF rows alike: changing lecture or laboratory units recalculates the total.
    // A printed PDF total stays until one of them is edited (and can still be typed over in the PDF editor).
    if (["lecture_units", "laboratory_units"].includes(field))
        next.units = calculatedUnits(next);
    return next;
}
