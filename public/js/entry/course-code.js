export function splitCourseCode(code) {
    const match = /^([A-Za-z][A-Za-z ]*?)\s*([0-9]+_*|_+)(\s*[A-Za-z]*)$/.exec(code ?? "");
    return match ? {prefix: match[1].trim(), number: match[2], suffix: match[3]} : null;
}

export function combineCourseCode(prefix, number, original = null) {
    const parts = original === null ? null : splitCourseCode(original);
    if (original !== null && !parts) return original;
    if (parts && prefix === parts.prefix && number === parts.number) return original;
    return `${prefix.trim()} ${number}${parts?.suffix ?? ""}`.trim();
}

export const CATALOG_NUMBER_ERROR = 'The catalog number must contain 1 to 4 digits.';

export function courseCodeError(code, original = null, entryType = 'Checklist course') {
    const parts = splitCourseCode(code);
    const before = original === null ? null : splitCourseCode(original);
    if (original !== null && !before) {
        return code === original ? "" : "This source code has an unusual format and must remain unchanged.";
    }
    if (!parts) return "Enter an alphabetic prefix and a numeric catalog number.";
    if (before && (parts.prefix !== before.prefix || parts.suffix !== before.suffix)) {
        return "The existing prefix and letter suffix are locked. Only the catalog number may change.";
    }
    if (parts.number.includes('_')) {
        return entryType === 'Elective slot' && parts.number.length <= 12 && !parts.suffix
            ? '' : 'Placeholder codes are only for elective slots. Use up to 12 digits and trailing underscores, such as ITELEC 4____.';
    }
    if (!/^[0-9]{1,4}$/.test(parts.number)) {
        return CATALOG_NUMBER_ERROR;
    }
    return "";
}
