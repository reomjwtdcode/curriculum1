// Resolve public assets against the page, not the Vite development server.
const moduleBase = new URL(
    document.querySelector('meta[name="curriculum-js-base"]').content,
    window.location.href,
).href.replace(/\/$/, '');

try {
    const [{initializeExplorer}, {initializeEntry}] = await Promise.all([
        import(/* @vite-ignore */ `${moduleBase}/explorer.js`),
        import(/* @vite-ignore */ `${moduleBase}/entry.js`),
    ]);
    initializeExplorer();
    initializeEntry();
} catch {
    const feedback = document.getElementById('request-feedback');
    feedback.textContent = 'The page scripts could not be loaded. Refresh the page to try again.';
    feedback.hidden = false;
}
