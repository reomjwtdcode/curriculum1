// Same rule as CourseIdentity::split(): a letter attached to the number belongs to it ("4398A");
// only letters after a space are a separate, locked suffix ("4400 A"). An elective slot's placeholder number has
// one run of underscores, with digits before and/or after it ("4____", "44_1").
export function splitCourseCode(code) {
    const match = /^([A-Za-z][A-Za-z ]*?)\s*([0-9]*_+[0-9]*|[0-9][A-Za-z0-9]*)(\s*[A-Za-z]*)$/.exec(code ?? "");
    return match ? {prefix: match[1].trim(), number: match[2], suffix: match[3]} : null;
}

// The prefix box also takes a whole code, typed or pasted, underscores included ("CENGR 44_4", "ITELEC ____"):
// the letters stay and the number moves to the number box. Typed one key at a time, it splits at the first digit
// or underscore. Null for letters only, or for a value that is not a prefix and a number ("CENGR 44 _4").
export function splitTypedPrefix(value) {
    const parts = splitCourseCode(value);
    return parts && !parts.suffix ? {prefix: parts.prefix, number: parts.number} : null;
}

// An unusual original code starts with both boxes empty: left empty they keep it as printed, typed they replace it.
export function combineCourseCode(prefix, number, original = null) {
    const parts = original === null ? null : splitCourseCode(original);
    if (original !== null && !parts && !prefix.trim() && !number) return original;
    if (parts && prefix === parts.prefix && number === parts.number) return original;
    return `${prefix.trim()} ${number}${parts?.suffix ?? ""}`.trim();
}

export const CATALOG_NUMBER_ERROR = 'The catalog number must be 1 to 7 letters or digits and start with a digit, e.g. 1100 or 1100A.';

// Same text as CourseIdentity::UNUSUAL_CODE_ERROR.
export const UNUSUAL_CODE_ERROR = 'This source code has an unusual format. Keep it as printed, or replace it with an alphabetic prefix and a catalog number.';

// The catalog number box: 1 to 7 letters or digits, starting with a digit.
export const CATALOG_NUMBER_PATTERN = '[0-9][A-Za-z0-9]{0,6}';
export const CATALOG_NUMBER_MAX_LENGTH = 7;

// The catalog number box: one short label for every subject, so the box lines up with the prefix box, and an example
// short enough to fit inside it. The full rule shows as an error only when the number is wrong.
export function catalogNumberField(slot) {
    return {label: 'Catalog number', placeholder: slot ? 'e.g. 44_1' : 'e.g. 1100'};
}

// An elective slot's number box: the printed number or a placeholder, e.g. 1100, 4____ or 44_1.
export const SLOT_NUMBER_PATTERN = '[0-9]*_*[0-9]*';
export const SLOT_NUMBER_MAX_LENGTH = 12;

// Checked on every keystroke, so a number still being typed passes: an empty box, or "44_" before its last digit.
export function catalogNumberCanBeTyped(value, slot) {
    return slot
        ? new RegExp(`^${SLOT_NUMBER_PATTERN}$`).test(value) && value.length <= SLOT_NUMBER_MAX_LENGTH
        : /^(?:[0-9][A-Za-z0-9]*)?$/.test(value) && value.length <= CATALOG_NUMBER_MAX_LENGTH;
}

// `original` is the saved (or extracted) code. `locked` keeps its prefix and spaced suffix: true for subjects already
// in an approved version (CourseIdentity::validate checks the same). An unusual original code has no readable prefix
// to lock: it is kept as printed, or replaced by a valid code that is then checked like a new one.
export function courseCodeError(code, original = null, entryType = 'Checklist course', locked = original !== null) {
    const parts = splitCourseCode(code);
    const before = original === null ? null : splitCourseCode(original);
    if (original !== null && !before) {
        if (code === original) return "";
        if (!parts) return UNUSUAL_CODE_ERROR;
    }
    if (!parts) return "Enter an alphabetic prefix and a catalog number that starts with a digit.";
    if (locked && before && (parts.prefix !== before.prefix || parts.suffix !== before.suffix)) {
        return "The existing prefix and letter suffix are locked. Only the catalog number may change.";
    }
    if (parts.number.includes('_')) {
        return entryType === 'Elective slot' && parts.number.length <= SLOT_NUMBER_MAX_LENGTH && !parts.suffix
            ? '' : 'Placeholder codes are only for elective slots. Use up to 12 digits and underscores, such as ITELEC 4____ or CENGR 44_1.';
    }
    if (!new RegExp(`^${CATALOG_NUMBER_PATTERN}$`).test(parts.number)) {
        return CATALOG_NUMBER_ERROR;
    }
    return "";
}
