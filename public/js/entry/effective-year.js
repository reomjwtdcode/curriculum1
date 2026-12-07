// Effective year on the entry forms: two boxes, one per year, digits only
// (docs/superpowers/specs/2026-12-07-effective-year-typed-design.md). The hidden effectiveYear field carries the
// saved value, e.g. 2024-2025. Same rule as the server (Validation/EffectiveYear).

export const FORMAT_MESSAGE = 'Enter both years as four digits, e.g. 2024 and 2025.';
export const ORDER_MESSAGE = 'The second year must be later than the first, e.g. 2024 and 2025.';

/** What a box may hold: digits only, at most four. */
export function cleanYear(text) {
    return String(text ?? '').replace(/\D/g, '').slice(0, 4);
}

/** Two years found in pasted text, such as "SY 2018-2019", or null. */
export function splitYears(text) {
    const years = String(text ?? '').match(/\d{4}/g);
    return years && years.length >= 2 ? [years[0], years[1]] : null;
}

/** The value to save: blank when both boxes are blank, otherwise both as typed, so the server refuses a gap. */
export function effectiveYearValue(first, second) {
    return first === '' && second === '' ? '' : `${first}-${second}`;
}

/** The two years of a saved value: ['2024', '2025'] from '2024-2025'. */
export function yearsOf(value) {
    const match = /^(\d{4})-(\d{4})$/.exec(value ?? '');
    return match ? [match[1], match[2]] : ['', ''];
}

/** Shown while typing: only the order, once both years are complete. Other problems wait for Save. */
export function effectiveYearProblem(first, second) {
    return /^\d{4}$/.test(first) && /^\d{4}$/.test(second) && Number(second) <= Number(first) ? ORDER_MESSAGE : '';
}

/** Keeps both boxes, the hidden field and the order message in step. Null when the page has no effective year. */
export function mountEffectiveYear(root) {
    const field = root.querySelector('[data-effective-year]');
    if (!field) return null;
    const first = field.querySelector('[data-effective-year-first]');
    const second = field.querySelector('[data-effective-year-second]');
    const hidden = field.querySelector('[name="effectiveYear"]');
    const error = field.querySelector('[data-error="effectiveYear"]');
    let showingOrder = false;

    const update = () => {
        hidden.value = effectiveYearValue(first.value, second.value);
        const problem = effectiveYearProblem(first.value, second.value);
        if (problem || showingOrder) {
            error.textContent = problem;
            error.hidden = !problem;
            for (const box of [first, second]) box.setAttribute('aria-invalid', problem ? 'true' : 'false');
            showingOrder = Boolean(problem);
        }
    };
    for (const box of [first, second]) {
        box.addEventListener('input', () => {
            const pasted = splitYears(box.value);
            if (pasted) {
                [first.value, second.value] = pasted;
            } else {
                // Keep the cursor where it was when a letter is removed.
                const caret = box.selectionStart ?? box.value.length;
                const cleaned = cleanYear(box.value);
                if (cleaned !== box.value) {
                    const position = Math.min(cleanYear(box.value.slice(0, caret)).length, cleaned.length);
                    box.value = cleaned;
                    box.setSelectionRange(position, position);
                }
            }
            update();
        });
    }

    return {
        set(value) {
            [first.value, second.value] = yearsOf(value);
            hidden.value = value ?? '';
        },
    };
}
