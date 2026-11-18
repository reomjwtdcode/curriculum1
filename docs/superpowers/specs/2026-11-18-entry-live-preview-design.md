# Live preview for Program components and the Curriculum map (entry page)

Date: 2026-11-18. Status: design, waiting for the developer's approval.

## Why

On the curriculum entry page, the Program components editor (PEOs, Program Outcomes, relationship tables) and the
Curriculum map editor (legend, subject headings, subjects) are a stack of labels, text boxes and Move up / Move down /
Remove buttons. A Chair filling them in cannot picture what the result will look like, so they don't know what to type
or whether they got it right. The developer wants a better experience: while you type, you see the finished section.

Success: a Chair who has never used the editor can type a heading such as `A.` / `General Education` and immediately
see it appear as a row in a table that looks like the curriculum page.

## Goals

- A **live preview pane** beside each of the two editor panels: Program components and Curriculum map.
- The preview looks **exactly like the curriculum page** (catalog view) for that section.
- It redraws while you type: after a pause of about 300 ms.
- Places that are still empty show grey hints instead of vanishing (for example "Subjects you add in step 3 appear
  here"), so the Chair sees where the next step's content will land.

## Non-goals

- Changing the editors' controls (Move up / Move down / Remove, label fields). Separate improvement, after the
  developer has tried the preview.
- A preview of the checklist (semester tables): not asked for.
- The PDF's print layout (the PDF uses `printMap` styles and page breaks). The preview follows the curriculum page.
- Working offline.

## Anti-goals (would make this a failure even if it works)

- The preview shows something different from what the curriculum page later shows.
- Typing feels slower, the cursor jumps, or focus moves into the preview.
- The preview saves anything, or changes what is saved.
- A screen reader announces the preview on every keystroke.

## Constraints

- Laravel 10, Blade, Tailwind; frontend JavaScript is native ES modules in `public/js/` with `fetch()`. No Livewire,
  Alpine.js or jQuery (`MD/guidelines/05-frontend-ui.md`).
- Authorization is rechecked on every `fetch()` endpoint; CSRF on every POST (`MD/guidelines/04-security-and-validation.md`).
- Overlapping `fetch()` requests must not race (`MD/guidelines/03-review-checklist.md`): an older, slower response must
  never replace a newer preview.
- Never put untrusted strings into `innerHTML`. The preview HTML is rendered by Blade with `{{ }}` escaping on the
  server, so every typed value arrives escaped; a test proves it.
- Record-level access rules belong in `AccessScope` only. This endpoint reads and writes no record, so it needs none.

## Approaches considered

1. **The server draws the preview (chosen by the developer).** After a ~300 ms pause the page POSTs the editor's
   current state; the server runs the same validation and display code as the curriculum page
   (`ProgramOutcomes::validate()` / `objectivesForDisplay()` / `forDisplay()`, `CurriculumMap::validate()` /
   `forDisplay()`) and the same Blade partials, and returns the pane's HTML.
   Good: one source of truth, so the preview cannot drift from the real page. Cost: a short delay, one new route,
   a small request per typing pause.
2. **The browser draws the preview.** JavaScript rebuilds the tables from the editor state. Instant, but the arranging
   rules (`CurriculumMap::forDisplay()` column chunking by 12/24, section column spans, unassigned subjects) and the
   table markup would exist twice and eventually disagree. Rejected for that reason.

Layout options shown to the developer in the browser: (A) side by side with a pinned preview, (B) preview under each
section, (C) Edit / Preview tabs. **The developer picked A.**

## Design

### What the user sees

```
┌─ Form ──────────────────────┐ ┌─ Preview · how it will look ───┐
│ Label  Heading              │ │ A. General Education   a b c   │
│ [A. ] [General Education  ] │ │   A.1. GE Core Courses         │
│   [A.1.] [GE Core Courses ] │ │   Subjects you add in step 3…  │
│ [B. ] [Common Courses     ] │ │ B. Common Courses      a b c   │
└─────────────────────────────┘ └────────────────────────────────┘
```

- **Wide screens (Tailwind `lg`, 1024 px and up):** each of the two panels becomes two columns: the form on the left
  (about 60%), the preview on the right (about 40%). The preview is `position: sticky` near the top of the viewport,
  with its own scroll (`max-height` of the viewport) so it stays in view while the form scrolls. Wide tables scroll
  horizontally inside the pane.
- **Narrow screens:** the preview sits under the form, full width.
- The pane has a visible title, **"Preview · how it will look"**, a light tinted background and a dashed border, so it
  reads as a picture, not as more fields. It contains no inputs or links.
- A small status line in the pane header: nothing when up to date, "Updating…" while a request is out,
  "Preview paused: {first validation message from the server}" after a validation error (the last good preview stays
  visible), and "Preview unavailable right now. Your work is not affected." after a network or server error.
  The server's message is shown because some errors (for example a map row whose subject was just removed from the
  checklist) have no highlighted field in the editor.
- Before anything is typed, the pane shows the section's empty state with hints (see "Empty-state text").
- When the Curriculum map checkbox ("Include a curriculum map in this version") is off, the map's preview pane is
  hidden along with the map's contents. While the panel is locked ("Select a college and program…"), both panes show
  only "The preview appears once a program is selected."

### What each pane shows

- **Program components pane:** the same content as `catalog/partials/program-outcomes.blade.php`: the PEO heading,
  introduction and PEO list; the Program Outcomes heading, introduction, sections and statements; the relationship
  tables with check marks.
- **Curriculum map pane:** the same content as the curriculum page's map section: the map heading and
  `catalog/partials/curriculum-map-table.blade.php` (with `printMap => false`), including the legend.

### Server

- Two routes inside the existing `can:import-curricula` group in `routes/web.php`. That Gate is
  `curricula.create` or `curricula.edit-draft` or `curricula.revise-approved` (`AppServiceProvider`), the same group
  the entry page and revisions already sit in, so everyone who can open the editor can use the preview:
  - `POST /curricula/preview/components` → name `curricula.preview.components`
  - `POST /curricula/preview/map` → name `curricula.preview.map`
  - Both with a new rate limiter `curriculum-preview`: 120 per minute, keyed by user ID (fallback IP), defined next
    to the others in `AppServiceProvider`.
- One controller, `App\Http\Controllers\Curriculum\Shared\EntryPreviewController`, with `components()` and `map()`.
- Request body (JSON), using the same keys the editor already saves:
  - components: `programObjectives`, `programOutcomes`, `programName` (string, max 255, display only).
  - map: the above plus `curriculumMap` and `subjects` (a list of `{row_key, title}` from the checklist rows, at most
    500 entries, each string max 255).
- Processing, reusing existing code only:
  - components: `ProgramOutcomes::validate($outcomes, false, $objectives)` (draft rules, not submission rules), then
    `objectivesForDisplay()` and `forDisplay()` exactly as `CatalogPageFactory` does (lines 122 and 129).
  - map: `CurriculumMap::validate($map, $subjects, $outcomes, $objectives, false)`, then `forDisplay()` exactly as
    `CatalogPageFactory` does (line 123). Draft validation is still strict about references (a row's subject must be
    in `subjects`, cells must use defined outcomes and legend symbols, subject `row_key`s must be unique). The editor's
    `reconcileMap()` already prunes most of these; whatever remains gives the "Preview paused" state, never a crash.
- Response: `200` with the usual `ModuleResponse` JSON envelope, `data.html` holding only the pane's inner HTML,
  rendered from the existing partials (the shared `request()` helper in `public/js/shared/http.js` expects that
  envelope). A `ValidationException` returns the normal `422` JSON. The endpoint reads nothing from and writes nothing to the
  database or cache.
- No record-level check: the endpoint renders posted data only. The route guard rechecks the coarse permission on
  every request.

### Partials

- The two catalog partials get an optional `$preview` flag (default `false`). With `$preview` true they:
  - drop the outer `panel` wrapper and outer heading of `program-outcomes.blade.php` (the pane has its own title);
  - use the preview empty-state text below instead of "…recorded in this version";
  - give their element IDs a `preview-` prefix so they never duplicate IDs on the entry page.
- With `$preview` false the curriculum page and PDF render exactly as today (existing tests prove it).

#### Empty-state text (preview only)

| Where | Text |
|---|---|
| No PEOs | Your PEOs appear here as you type them. |
| No outcome sections | Your outcome sections appear here. |
| Outcome section with no outcomes | Outcomes you add to this section appear here. |
| Map heading with no subjects | Subjects you add in step 3 appear under this heading. |
| No map headings | Headings you create in step 2 appear here. |
| No legend symbols | Legend symbols you define in step 1 appear here. |
| Map with no outcome columns | Outcome columns come from Program components above. |

### Browser

- New module `public/js/entry/live-preview.js` exporting `createLivePreview({ pane, url, collect })`:
  - `refresh()` schedules a POST 300 ms after the last call (debounce).
  - Sends JSON through the shared helper in `public/js/shared/http.js`, which adds the `X-CSRF-TOKEN` header.
  - Aborts the previous in-flight request with an `AbortController` and tags each request with a sequence number;
    a response is applied only if it is the latest.
  - On `200` replaces the pane body with the returned HTML (server-escaped Blade output); on `422` keeps the old
    body and shows "Preview paused…"; on any other failure keeps the old body and shows "Preview unavailable…".
  - Never moves focus. The pane body has `aria-live="off"`; the status line is `role="status"`.
- `entry-page.js` creates one preview per panel and calls `refresh()`:
  - components preview: from the existing outcomes `onChange` callback (currently `resetReview`), plus once on load.
  - map preview: from the map editor's `onChange`, from the outcomes `onChange` (columns come from outcomes), and
    whenever checklist rows change (subject titles), plus once on load.
- Program name for the preview: the same value `entry-page.js` already passes to `initializeProgramOutcomes`.

### Layout CSS

- Wrap each panel's existing `<fieldset data-entry-controls>` and a new `<aside data-live-preview>` in a grid:
  one column below `lg`, `minmax(0,3fr) minmax(0,2fr)` at `lg` and up. Tokens and classes follow the existing
  workspace styles; no new colours outside the existing palette.

## Tests

- Feature (`tests/Feature/EntryPreviewTest.php`):
  - a Chair gets `200` and the HTML contains a typed PEO, a typed outcome statement, a typed map heading and a
    subject title in the right heading;
  - markup typed into a PEO (`<b>x</b>`) comes back escaped;
  - empty input returns the preview empty-state texts;
  - invalid input (for example an over-long PEO) returns `422`;
  - users without `import-curricula` (OLOI, Admin) get `403`; guests are redirected;
  - nothing is written to the database (row counts unchanged);
  - the catalog page and PDF still render as before (existing tests stay green).
- JavaScript (`tests/js/live-preview.test.js`, the existing Node test setup): debounce sends one request for a burst
  of changes; a slow older response does not replace a newer one; `422` keeps the old body and shows the paused note.

## Docs to update when built

- The MD doc that describes the entry page's Program components and Curriculum map sections (and
  `MD/Codebase_Explained.md` if it lists routes or JS modules).

## Calls made by Claude (not asked of the developer; correct any)

- 300 ms debounce; 120 previews per minute per user.
- Breakpoint `lg` (1024 px) for side by side; 60/40 split.
- Pane title "Preview · how it will look" and the empty-state texts above, plus (added while planning):
  "Type this PEO's description in the form.", "Type this outcome's statement in the form." and
  "Relationship tables appear once you add outcome sections."
- The preview appears wherever the entry editor appears: new curricula, drafts and revisions (same Blade partials).
- Showing the server's first validation message in the paused state.

## Left to the builder

- Exact Tailwind classes, spacing and the tinted pane colour (from the existing palette).
- Whether the two controller actions share a private helper.
- Where in `entry-page.js` the "checklist rows changed" hook is cleanest to attach.
