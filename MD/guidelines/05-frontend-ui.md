# Frontend and UI

UI-specific rules on top of `03-review-checklist.md`. Colors: follow `docs/design-reference.md` and the tokens in `resources/css/app.css`.

**Stack:** Laravel 10 Blade, Tailwind CSS, native JavaScript ES modules in `public/js/` (lazy loaded by `public/js/app.js`), `fetch()` with `async`/`await`. Vite builds CSS only. No Livewire, Alpine.js or jQuery.

## Layout and navigation

- Consistent spacing, alignment and container widths; a clear visual hierarchy (the most important element looks like it); deliberate white space.
- Keep the module's palette everywhere. Simple, low-vocabulary labels — design for the least technical user.
- Predictable navigation with clear active states and few clicks; breadcrumbs only where the hierarchy needs them.
- Every workspace page starts with `<x-ui.layout.page-header>` (title, description, optional count, actions). Don't add "Back to …" links to pages the sidebar already reaches; detail pages use its `back` prop.
- Status uses `<x-curriculum-status>`; page messages use `.alert-success` / `.alert-danger`; inline links use `.text-link`.

## Forms

- Logical grouping, clear labels, required-field markers, full keyboard navigation.
- Errors are specific, inline next to their field, and say what is expected (`04-security-and-validation.md`).
- Auto-compute derived fields where possible (for example total units from lecture + laboratory units).

## Components and partials

- Shared Blade components live in `resources/views/components/`, grouped by type: `ui/{buttons,forms,data-display,layout,notifications}/` for generic UI and `curriculum/` for module-specific pieces (`<x-ui.buttons.button>`, `<x-curriculum.status>`). Use an existing one for inputs, selects, tables, cards, buttons, modals and alerts; extend it with focused props/slots when needed. Create a new one only for a real reusable pattern. Plain semantic markup for one-off content.
- Every interactive component handles hover, focus, active, disabled, loading, error and empty states.
- Disable buttons while processing (no double submit); show loading, unsaved and pending status.
- Confirm destructive or consequential actions; routine navigation and reversible edits need no confirmation.
- Extract a coherent page-specific section (modal, drawer, large secondary form) into a nearby `partials/` folder when it makes a long view easier to scan. Pass data explicitly; keep JS state, trigger bindings, unique IDs, validation targets and focus behavior intact. Partials never query or change data.
- An include doesn't make rendering lazy: hidden content still renders. Don't split tiny fragments or nest includes deeply just to shorten a file.

## User feedback

Every action needs understandable feedback, but not every action needs a toast. Logs are separate (`06-api-and-database.md`).

| Situation | Feedback | Avoid |
|---|---|---|
| Save, delete, submit, completed upload | One success message after the change is confirmed | Duplicate toast + alert; success before commit |
| Search, filter, paging, opening a modal or tab | Updated content, loading indicator, or empty state | Routine success toasts |
| Autosave | Quiet saving/saved status; persistent failure with recovery | A toast per keystroke |
| Field validation failure | Inline field errors (+ summary in long forms) | Toast-only validation |
| Short recoverable failure | One clear error message | Raw exceptions, duplicates |
| Blocking failure, partial batch failure, required next step | Persistent inline alert with explanation and recovery | Auto-dismissing essential instructions |
| Destructive or consequential decision | Confirmation dialog first, outcome after | A toast as confirmation |

- Messages survive redirects when needed (this module flashes `curriculum-success` / `curriculum-error`) and appear once per action.
- Queued or accepted work is not completed work. Announce status changes accessibly without stealing focus; no browser `alert()`.

## Responsiveness and accessibility

- Mobile first; no horizontal scrolling at any breakpoint; typography and spacing scale with the viewport.
- WCAG 2.2 AA: semantic HTML first, ARIA only where needed; visible focus, sufficient contrast, full keyboard operation; screen-reader check for custom widgets (modals, dropdowns, tabs).
- Interactive targets at least 36px, especially for non-technical users on shared or low-spec devices.

## Visual design and data

- Consistent type scale, radius and shadows — no one-off values. New colors or spacing go into the token set, not inline.
- Status colors mean the same thing everywhere, and never carry meaning by color alone.
- Clear charts that fit the data; always explain empty states; avoid heavy animation.

## Review questions

Would a first-time user understand it without help? Is the next action obvious? Can it be simpler (fewer steps, fields, clicks)? Is anything distracting?

**When trading off:** usability → clarity → consistency → accessibility → responsiveness → maintainability → performance.
