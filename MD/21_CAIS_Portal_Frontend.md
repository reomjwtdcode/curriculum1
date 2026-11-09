# CAIS portal frontend alignment

## Checklist reading consistency

The shared checklist partial now uses a fixed colgroup across semesters and elective groups, consistent 14px header/body/source text and centered unit columns. Header cells declare column scope. Source strings and inline whitespace preservation remain unchanged; no capitalization, unit markers, blank cells or prerequisites are normalized. Narrow screens retain local horizontal scrolling. Browser visual verification remains pending.

## Revision drafts empty state and records

The previously blank Admin revision workspace now shows a permission-gated empty state when there are no editable proposals, with a link to the existing approved catalog filter. It does not create a proposal or grant creation permission. Heading and saved-proposal count use shared list styles; populated proposals use shared record content/action regions. The Chair's unfinished drafts retain their separate count and workflow. Browser visual acceptance remains pending.

## Program requests listing

The program-request index now shares heading, count and record styling with approvals. The authorized paginator supplies the request count. Requester/date metadata uses semantic labels and a time element; status and Open request share a responsive pale-green action area. Approval CSS classes were renamed to reusable request-list/record names, with no behavior changes. New program visibility and existing empty state/pagination are retained. Browser visual acceptance remains pending.

## Approval and tracking refinement

The user identified the approval screen as visually blank. The shared approval/status view now has a stronger heading, highlighted filtered count, compact pale-green filter toolbar, and records split into content/history and status/action regions. The layout stacks on smaller screens. Both filters reuse `branded-select`. Existing auto-filter behavior, pagination, authorization, status wording and review destinations are preserved. Browser visual acceptance remains outstanding; the user screenshot supplied the starting-state reference.

## Test-role select styling

The local role-preview select uses the reusable `branded-select` CSS class, with a rounded picker, CLSU states and native selected checkmark. An `@supports` guard retains the standard select in unsupported browsers. No JavaScript, role values, permissions or submission behavior changed. Production build and Blade compilation verify source integration; browser visual acceptance remains pending.

## Catalog heading follow-up

The user rejected the initial pale-green heading box as too bland and inconsistent with the desired feel. The revised `catalog-introduction` uses an open layout, responsive 30?40px bold title, short yellow underline and muted supporting copy. Existing text, actions and permissions remain unchanged. Production CSS build is checked; browser visual acceptance remains outstanding.

## Reference and scope — November 9, 2026

The user supplied the actual CAIS student-portal screenshot as the integration design reference and confirmed no host CSS or font files are available. Match its presentation through the module's shared shell and tokens, while retaining curriculum content and authorization.

Implemented in `resources/views/components/curriculum-workspace.blade.php` and `resources/css/app.css`:

- Flush 256px white desktop navigation with the existing CLSU logo and signed-in account name.
- Pale green active navigation and a yellow edge marker.
- Full-width white module header with a thin gold bottom rule.
- Near-white canvas, compact rounded controls, solid green actions and softly elevated white panels.
- Existing mobile drawer, keyboard focus, reduced-motion settings and permission-controlled links.

The system font is retained as an approximation. No student details, semester selector, calendar, logout endpoint, clock or fullscreen action is fabricated from the reference. Host authentication and role mapping remain separate integration work. Existing curriculum counts, workflows, record layouts and source values are unchanged.

Verification: production CSS build and Blade compilation passed. Explorer/script feature tests passed 12 tests with 254 assertions. Browser access host was unavailable, so screenshot comparison, responsive visual acceptance and full accessibility review remain outstanding. `DESIGN.md` and `docs/design-reference.md` record the new direction, superseding earlier floating-shell descriptions.
