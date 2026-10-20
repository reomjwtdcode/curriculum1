export function semesterLabel(value) {
    return Number(value) === 3 ? "Mid Year/Summer" : `Semester ${value || "?"}`;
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
            Number.isFinite(Number(row.units)) &&
            Number(row.units) >= 0 &&
            Number(row.units) <= 100;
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
        String(value ?? "").trim(),
    );
    const numbers = cells.filter((value) => !["", "-", "<>"].includes(value));
    if (
        !numbers.length ||
        numbers.some((value) => !/^(?:\d+(?:\.\d*)?|\.\d+)$/.test(value))
    )
        return "";
    const total = numbers.reduce((sum, value) => sum + Number(value), 0);
    return Number.isFinite(total) && total <= 100
        ? String(Number(total.toPrecision(15)))
        : "";
}

export function updateRow(row, field, value, calculateUnits = false) {
    // Empty placement is nullable for elective options; source text stays verbatim.
    const next = {
        ...row,
        [field]:
            ["year_level", "semester"].includes(field) && value === ""
                ? null
                : value,
    };
    if (calculateUnits && ["lecture_units", "laboratory_units"].includes(field))
        next.units = calculatedUnits(next);
    return next;
}
