export function defaultState(view = "curricula") {
    return {
        view,
        college: "",
        department: "",
        program: "",
        effectiveYear: "",
        scope: view === "catalog" ? "all" : "latest",
        status: "",
        sort: "name_asc",
        prefix: "",
        code: "",
        keyword: "",
        wholePhrase: false,
        similarSpellings: true,
        differencesOnly: true,
        curriculum: "",
        history: "",
        left: "",
        right: "",
        page: 1,
    };
}

export function filterState(state, field, value) {
    const next = { ...state, [field]: value };
    if (field === "left" && value === next.right) next.right = "";
    if (field === "right" && value && value === next.left) next.right = "";
    if (field === "college") {
        Object.assign(next, {
            department: "",
            program: "",
            effectiveYear: "",
            curriculum: "",
            history: "",
        });
    } else if (field === "program") {
        Object.assign(next, { effectiveYear: "", curriculum: "", history: "" });
    }
    if (field === "wholePhrase" && value) next.similarSpellings = false;
    if (!["left", "right", "differencesOnly", "page"].includes(field))
        next.page = 1;
    return next;
}

export function actionState(state, action, value, field) {
    switch (action) {
        case "selectCollege":
            return filterState(state, "college", value);
        case "filterStatus":
            // Summary cards narrow the list; they always return to the list view.
            return { ...filterState(state, "status", value ?? ""), curriculum: "" };
        case "switchTab":
            return {
                ...state,
                view: value,
                scope: value === "catalog" ? "all" : "latest",
                curriculum: "",
                history: "",
                prefix: "",
                code: "",
                keyword: "",
                page: 1,
            };
        case "resetFilters":
            return {
                ...defaultState(state.view),
                left: state.left,
                right: state.right,
            };
        case "openCurriculum":
            return {
                ...state,
                view: "curricula",
                curriculum: value,
                prefix: "",
                code: "",
                keyword: "",
            };
        case "showHistory":
            return { ...state, history: value };
        case "clear":
            return { ...state, [field]: "" };
        case "compareCurriculum":
            return {
                ...state,
                view: "compare",
                curriculum: "",
                left: value,
                right: "",
            };
        default:
            return { ...state };
    }
}

export function catalogUrl(state, base) {
    const url = new URL(base);
    url.search = "";
    for (const [key, value] of Object.entries(state)) {
        if (value !== "") url.searchParams.set(key, String(value));
    }
    return url;
}
