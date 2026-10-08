# Frontend & UI/UX Guidelines

Applies on top of `01-agent-persona.md` and `03-code-review-checklist.md`. Covers what's specific to UI work — general code-quality and safety checks live in the checklist, not repeated here.

## Stack
HTML5, CSS3, Tailwind CSS, JavaScript (ES2023+), Alpine.js, Laravel Blade, Livewire 4 (verify installed version using the compatibility guidance in `00-INDEX.md`), Vite.

## Layout
- Consistent spacing, alignment, margins, and container widths across pages.
- Clear visual hierarchy — the most important element on a screen should look like it.
- Deliberate use of white space, not leftover space.
- Maintain the selected color scheme / palette throughout the app.
- Use simple, low-vocabulary prompts and labels — design for the least technical user.

## Forms
- Easy to scan: logical grouping, clear labels, required-field indicators.
- Validation errors are specific, field-level, and appear near the field they relate to — for null/missing/wrong input, show what's wrong and what's expected (see `14-Input validation.md` for the full display rules and the null/missing/wrong-type matrix).
- Full keyboard navigation supported.
- Auto-compute derived fields where possible (e.g. age from birthdate input).
- Cascading address fields (province → city → barangay) driven by JSON data.

## Navigation
- Predictable placement, clear active states, minimal clicks to any destination.
- Breadcrumbs where the hierarchy is deep enough to need them.

## Components
- Always use the existing shared components for inputs, selects, tables, cards, buttons, modals, alerts, and other UI where they support the required behavior. Inspect `resources/views/components/` before adding markup.
- Extend a suitable component with focused props/slots when needed; create a shared component for a real reusable UI pattern that is missing. Use plain semantic markup for unique content; do not create a generic wrapper for every element.
- Every interactive component handles: hover, focus, active, disabled, loading, error, and empty states — not just the happy path.
- Disable buttons during processing to prevent double submit.
- Show clear status indicators: loading spinner, unsaved changes, pending changes.
- Choose feedback by the action's outcome and urgency using the guidance below.
- Confirm destructive or consequential actions before execution. Routine navigation and ordinary reversible edits do not need confirmation; follow the feature's submission requirements in `19-Form_Submission_Standards.md`.

## Partials & Long Views

- Extract a coherent, page-specific section into a nearby `partials/` folder when it makes a long view easier to scan. Good candidates include triggered modals, off-canvas panels, drawers, and substantial secondary forms.
- Keep the main view focused on page structure and include named partials, passing their required data explicitly. Preserve existing module folder casing; use descriptive kebab-case names for new partials, such as `partials/edit-modal.blade.php`.
- A partial organizes page-specific markup; a component provides reusable UI through props/slots. A modal partial should use the shared modal component rather than duplicate its shell.
- Preserve Alpine/Livewire state ownership, trigger bindings, unique IDs/keys, validation targets, and keyboard/focus behavior when extracting. Do not query or mutate data inside partials.
- An include does not make rendering lazy: hidden content may still render and run queries. Add deferred loading only when needed and verify open, close, reopen, and submission behavior.
- Avoid splitting tiny fragments or deeply nesting includes solely to meet a line-count target.

## User Feedback: Toasts, Alerts & Inline States

Every action needs understandable feedback, but not every action needs a toast or alert. Backend logs serve a separate purpose; see `08-system-planning-and-flow.md`.

| Situation | User feedback | Avoid |
|---|---|---|
| Explicit save, delete, submit, or completed upload | One brief success toast or visible success message after confirmed completion | Duplicate toast and alert for the same success; success before commit |
| Search, filter, pagination, opening/closing a modal, selecting a tab | Updated content, selection, loading indicator, or empty state | Routine success toasts |
| Autosave or polling | Quiet saving/saved status; persistent failure status with recovery if needed | A toast for every keystroke or poll |
| Field validation failure | Inline field errors; add a form summary when it helps locate errors | Toast-only validation or a mandatory toast for every invalid field |
| Short, recoverable action failure | One clear error toast when no persistent guidance is needed | Raw exceptions or duplicate messages |
| Blocking failure, outage, partial batch failure, or required next step | Persistent inline alert/banner with a clear explanation and recovery action | Auto-dismissing essential instructions |
| Destructive or consequential action requiring a decision | Confirmation dialog before execution; outcome feedback afterwards | Using a toast as confirmation |

- Reuse the established feedback components and delivery mechanism. Ensure messages survive redirects when required and are emitted once per action.
- Distinguish queued/accepted work from completed work; a queued job is not proof the operation succeeded.
- Make feedback accessible: announce status updates without stealing focus; keep essential errors available until resolved or deliberately dismissed. Avoid native browser `alert()` for routine feedback.

## Responsiveness
- Mobile-first, then tablet, then desktop.
- No horizontal scrolling or overflow at any breakpoint.
- Typography and spacing scale with viewport, not fixed pixel values.

## Accessibility (WCAG 2.2 AA)
- Semantic HTML first; ARIA only where semantics fall short.
- Visible focus indicators, sufficient color contrast, full keyboard operability.
- Screen-reader tested for any custom/interactive component (modals, dropdowns, tabs).

## Dashboards & Data
- Use clear, understandable charts and graphs — don't force data into a chart type that obscures it.
- Always handle empty states (no data found, empty list) — never show a blank area with no explanation.
- Avoid excessive animations — they cause lag on low-end devices.

## Visual Design
- Consistent typography scale, border radius, and shadow usage — no one-off values.
- Color hierarchy matches meaning (e.g. status colors mean the same thing everywhere in the app).
- Define the palette, typography scale, and shadow/elevation system as CSS custom properties (tokens) up front — new colors or spacing values should be added to the token set, not invented inline in a component.
- Minimum touch target size of 36px for interactive elements, especially where the primary users are non-technical or on shared/lower-spec devices.

## Rich Text / WYSIWYG Content
- Sanitize rich-text editor output before storing or rendering — editors (Quill, TipTap, etc.) often emit flat/non-semantic markup (e.g. a `data-list` attribute instead of real `<ul>`/`<ol>`) that needs converting to semantic HTML on save or render.
- Never render raw editor output with an unescaped/raw-HTML directive without passing it through a sanitizer first (see `06-security-guide.md` — Input Sanitization).

## Review Questions (ask these, don't assume the current UI passes)
- Would a first-time user understand this without explanation?
- Is the next action obvious?
- Can this be simplified — fewer steps, fewer fields, fewer clicks?
- Is anything here visually distracting or competing for attention?

## Priority Order When Trading Off
1. Usability
2. Clarity
3. Consistency
4. Accessibility
5. Responsiveness
6. Maintainability
7. Performance
