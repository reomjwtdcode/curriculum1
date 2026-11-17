// Use Laravel's asset base, including any configured subdirectory or asset host.
const moduleBase = new URL(
    document.querySelector('meta[name="curriculum-js-base"]').content,
    window.location.href,
).href.replace(/\/$/, "");

try {
    if (document.body.dataset.workspaceNavigation === "true") {
        const { initializeSidebar } = await import(`${moduleBase}/shared/sidebar.js`);
        const workspace = document.querySelector('[data-workspace]');
        if (workspace) initializeSidebar(() => workspace);
    }
    const screen = document.body.dataset.curriculumPage;
    if (screen === "explorer") {
        const { initializeExplorer } = await import(
            `${moduleBase}/catalog/catalog-page.js`
        );
        initializeExplorer();
    } else if (screen === "entry") {
        const { initializeEntry } = await import(`${moduleBase}/entry/entry-page.js`);
        initializeEntry();
    } else if (screen === "approval") {
        const { initializeApprovalPage } = await import(`${moduleBase}/approval/approval-page.js`);
        initializeApprovalPage();
    } else if (screen === "programs") {
        const { initializePrograms } = await import(`${moduleBase}/programs/program-page.js`);
        initializePrograms();
    } else if (screen === "access") {
        const { initializeAccess } = await import(`${moduleBase}/access/access-page.js`);
        initializeAccess();
    } else if (screen === "static") {
        // Read-only pages (the change log) need no page script.
    } else {
        throw new Error("Unknown curriculum screen.");
    }
} catch {
    const feedback = document.getElementById("request-feedback");
    feedback.textContent =
        "The page scripts could not be loaded. Refresh the page to try again.";
    feedback.hidden = false;
}
