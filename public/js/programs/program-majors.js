export function majorNames(details) {
    return [...details.querySelectorAll('[data-major-name]')]
        .map(input => input.value.trim().replace(/\s+/gu, ' ')).filter(Boolean);
}

export function initializeProgramMajors(details, onChange) {
    const rows = details.querySelector('[data-major-rows]');
    if (!rows) return;
    const template = details.querySelector('[data-major-template]');
    const add = details.querySelector('[data-add-major]');
    const limit = details.querySelector('[data-major-limit]');
    let nextIndex = rows.querySelectorAll('[data-major-row]').length;
    const refresh = () => {
        const current = rows.querySelectorAll('[data-major-row]');
        current.forEach((row, index) => {
            row.querySelector('[data-major-label]').textContent = `Major / Track ${index + 1}`;
            row.querySelector('[data-remove-major]').setAttribute('aria-label', `Remove major ${index + 1}`);
        });
        add.disabled = current.length >= 50;
        limit.hidden = !add.disabled;
    };
    add.addEventListener('click', () => {
        if (add.disabled) return;
        const row = template.content.firstElementChild.cloneNode(true);
        const index = nextIndex++;
        const input = row.querySelector('[data-major-name]');
        input.id = `program-major-${index}`;
        input.name = `majors[${index}][name]`;
        row.querySelector('[data-major-id]').name = `majors[${index}][id]`;
        row.querySelector('[data-major-label]').htmlFor = input.id;
        rows.append(row);
        refresh();
        input.focus();
        onChange();
    });
    rows.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-major]');
        if (!button) return;
        const row = button.closest('[data-major-row]');
        const focusTarget = row.nextElementSibling?.querySelector('[data-major-name]')
            ?? row.previousElementSibling?.querySelector('[data-major-name]') ?? add;
        row.remove();
        refresh();
        focusTarget.focus();
        onChange();
    });
    refresh();
}
