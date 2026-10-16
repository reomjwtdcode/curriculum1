export function refreshSelect(container) {
    const select = container.querySelector("select");
    const trigger = container.querySelector("[data-select-trigger]");
    container.querySelector("[data-select-label]").textContent =
        select.selectedOptions[0]?.textContent ??
        select.options[0]?.textContent ??
        "Choose an option";
    trigger.disabled = select.disabled;
    if (select.disabled) {
        container.querySelector("[data-select-panel]").hidden = true;
        trigger.setAttribute("aria-expanded", "false");
    }
    container.dataset.committed = select.value;
}

export function initializeSelects(root = document) {
    root.querySelectorAll("[data-searchable-select]").forEach((container) => {
        if (container.dataset.ready) {
            refreshSelect(container);
            return;
        }
        container.dataset.ready = "true";
        const trigger = container.querySelector("[data-select-trigger]");
        const panel = container.querySelector("[data-select-panel]");
        const search = container.querySelector("[data-select-search]");
        const select = container.querySelector("select");
        const close = () => {
            panel.hidden = true;
            trigger.setAttribute("aria-expanded", "false");
        };
        const commit = () => {
            refreshSelect(container);
            close();
            trigger.focus();
            select.dispatchEvent(
                new CustomEvent("selection-change", { bubbles: true }),
            );
        };
        trigger.addEventListener("click", () => {
            panel.hidden = !panel.hidden;
            trigger.setAttribute("aria-expanded", String(!panel.hidden));
            if (!panel.hidden) {
                container.dataset.committed = select.value;
                search.value = "";
                search.dispatchEvent(new Event("input"));
                search.focus();
            }
        });
        trigger.addEventListener("keydown", (event) => {
            if (["ArrowDown", "ArrowUp"].includes(event.key)) {
                event.preventDefault();
                if (panel.hidden) trigger.click();
                else search.focus();
            }
        });
        search.addEventListener("input", () => {
            let visible = 0;
            for (const option of select.options) {
                option.hidden = !option.textContent
                    .toLocaleLowerCase()
                    .includes(search.value.toLocaleLowerCase());
                if (!option.hidden) visible++;
            }
            container.querySelector("[data-select-empty]").hidden = visible > 0;
        });
        search.addEventListener("keydown", (event) => {
            if (event.key === "ArrowDown") {
                event.preventDefault();
                select.focus();
            }
            if (event.key === "Enter") {
                event.preventDefault();
                const option =
                    [...select.options].find(
                        (item) => !item.hidden && item.selected,
                    ) ?? [...select.options].find((item) => !item.hidden);
                if (option) {
                    select.value = option.value;
                    commit();
                }
            }
        });
        // A size-list changes its value on arrow keys. Commit on click/Enter so
        // keyboard navigation is not interrupted by an AJAX replacement.
        select.addEventListener("change", (event) => event.stopPropagation());
        select.addEventListener("input", (event) => event.stopPropagation());
        select.addEventListener("click", (event) => {
            // Scrollbar/empty-space clicks must not confirm a choice and close the list.
            if (
                event.target.tagName === "OPTION" ||
                select.value !== container.dataset.committed
            )
                commit();
        });
        select.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
                event.preventDefault();
                commit();
            }
        });
        container.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                select.value = container.dataset.committed;
                close();
                trigger.focus();
            }
        });
        container.addEventListener("focusout", (event) => {
            if (!container.contains(event.relatedTarget)) {
                select.value = container.dataset.committed;
                close();
            }
        });
        refreshSelect(container);
    });
}
