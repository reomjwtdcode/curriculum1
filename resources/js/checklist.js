export function blankRow(previous = {}, page = null) {
    return {code: '', title: '', lecture_units: '', laboratory_units: '', units: '', prerequisites: '',
        year_level: previous.year_level ?? 1, semester: previous.semester ?? 1,
        entry_type: 'Checklist course', elective_group: '', source_page: page};
}

export function checklistSummary(rows) {
    const checklist = rows.filter(row => row.entry_type !== 'Elective option');
    const semesters = new Map();
    let units = 0;
    let missing = 0;
    for (const row of checklist) {
        const valid = row.units !== null && String(row.units).trim() !== '' && Number.isFinite(Number(row.units))
            && Number(row.units) >= 0 && Number(row.units) <= 100;
        const amount = valid ? Number(row.units) : 0;
        if (!valid) missing++;
        units += amount;
        const placement = `Year ${row.year_level || '?'} / Semester ${row.semester || '?'}`;
        semesters.set(placement, (semesters.get(placement) ?? 0) + amount);
    }
    return {count: checklist.length, options: rows.length - checklist.length, units, missing, semesters};
}

export function updateRow(row, field, value) {
    // Empty placement is nullable for elective options; source text stays verbatim.
    return {...row, [field]: ['year_level', 'semester'].includes(field) && value === '' ? null : value};
}
