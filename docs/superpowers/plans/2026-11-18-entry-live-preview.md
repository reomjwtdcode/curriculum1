# Entry Live Preview Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A pinned, live preview pane beside the Program components and Curriculum map editors on the entry page, drawn by the server from the same code and Blade partials as the curriculum page.

**Architecture:** Two POST routes render the editor's current (unsaved) state through `ProgramOutcomes` / `CurriculumMap` validation and display code and the catalog partials (with a new `$preview` flag), returning the HTML in the usual `ModuleResponse` JSON envelope. A small ES module debounces requests, drops stale responses, and swaps the pane body. Nothing is saved.

**Tech Stack:** Laravel 10, Blade, Tailwind CSS 4 (`resources/css/app.css`), native ES modules in `public/js/`, PHPUnit feature tests, `node --test` for JS.

**Spec:** `docs/superpowers/specs/2026-11-18-entry-live-preview-design.md`

## Global Constraints

- PHP: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan ...` (PATH php is 8.3). PSR-12.
- No Livewire, Alpine.js or jQuery. JS uses `request()` from `public/js/shared/http.js` (adds `X-CSRF-TOKEN`, expects `{success, message, data, errors}`).
- Preview HTML is server-rendered Blade with `{{ }}` escaping only; never build HTML from typed strings in JS.
- An older response must never replace a newer preview (`MD/guidelines/03-review-checklist.md`).
- The preview writes nothing: no DB, no cache (`php artisan cache:clear` is forbidden without asking; it is never needed here).
- Debounce 300 ms. Rate limiter `curriculum-preview`: 120 per minute, by user ID, fallback IP.
- Side by side from Tailwind `lg` (64rem / 1024 px): columns `minmax(0,3fr) minmax(0,2fr)`.
- Exact copy:
  - Pane title: `Preview · how it will look`
  - Updating: `Updating…`
  - Paused: `Preview paused: ` + first server validation message
  - Unavailable: `Preview unavailable right now. Your work is not affected.`
  - Locked body: `The preview appears once a program is selected.`
- With `$preview` false, the catalog partials render byte-for-byte as today (curriculum page and PDF unchanged).
- Do not commit. The developer commits on `main` only when they ask (CLAUDE.md). Each task ends by running the tests.
- Full suite after each task: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact` and `npm test`.

## Review Focus

1. **Session expired (419) or throttled (429) mid-typing**: pane shows the "unavailable" note, keeps the last preview, and the next successful refresh clears the note. Test in Task 3 (`recovers after a failure`).
2. **A mapped subject deleted from the checklist**: server returns 422; pane shows "Preview paused: Choose a subject from this curriculum…", and recovers once the map row is pruned. Test in Task 2 (`test_map_row_for_a_removed_subject_returns_422`) and Task 3 (`recovers after a failure`).
3. **Selecting a program unlocks the editor**: unlocking must trigger a refresh, otherwise the pane stays on the locked text. Test in Task 3 (`unlocking refreshes`).
4. **Duplicate element IDs** on the entry page from the inserted partial (breaks `aria-labelledby` of the real editor). Every `id=` in preview HTML starts with `preview-`. Test in Tasks 1 and 2.
5. **Aborted requests** (`AbortError` from the previous request) must not show "unavailable". Test in Task 3 (`ignores aborted requests`).

---

### Task 1: Components preview endpoint

**Files:**
- Create: `app/Http/Controllers/Curriculum/Shared/EntryPreviewController.php`
- Create: `app/Http/Requests/Curriculum/EntryPreviewRequest.php`
- Create: `app/Services/Curriculum/Import/EntryPreview.php`
- Create: `resources/views/curriculum/shared/entry/preview/components.blade.php`
- Modify: `resources/views/curriculum/shared/catalog/partials/program-outcomes.blade.php` (add `$preview`)
- Modify: `routes/web.php:82-112` (inside the `can:import-curricula` group, before `/{curriculum}/edit`)
- Modify: `app/Providers/AppServiceProvider.php:45-46` (add limiter)
- Test: `tests/Feature/EntryPreviewTest.php`

**Interfaces:**
- Produces:
  - Route `POST /curricula/preview/components`, name `curricula.preview.components`, middleware `throttle:curriculum-preview`.
  - `EntryPreview::components(array $input): string` — `$input` keys `programObjectives` (array), `programOutcomes` (array), `programName` (?string). Returns rendered HTML. Throws `ValidationException`.
  - `EntryPreviewController::components(EntryPreviewRequest $request, EntryPreview $preview): ModuleResponse` → `new ModuleResponse(['html' => …], 'Preview updated.')`.
  - `program-outcomes.blade.php` accepts `$preview` (bool, default false).

- [ ] **Step 1: Write the failing tests** in `tests/Feature/EntryPreviewTest.php` (extends `Tests\TestCase`; default user is a Chair with every program assigned). Use fixed UUIDs, e.g. `PEO = '11111111-1111-4111-8111-111111111111'`, `OUTCOME = '22222222-2222-4222-8222-222222222222'`, section id `general`. Helper `components(array $overrides = [])` posts JSON to `/curricula/preview/components` with:

```php
['programName' => 'BS Information Technology',
 'programObjectives' => ['number' => '3.1', 'title' => 'Program Educational Objectives', 'introduction' => '',
     'outcome_number' => '3.2', 'outcome_introduction' => '',
     'items' => [['id' => self::PEO, 'description' => 'Extensively-trained professionals']],
     'sections' => [['id' => 'general', 'number' => '3.2.1', 'title' => 'General outcomes']]],
 'programOutcomes' => ['general' => [['id' => self::OUTCOME, 'code' => 'a', 'statement' => 'Communicate effectively.', 'peo_ids' => [self::PEO]]]]]
```

Tests:
- `test_components_preview_shows_typed_values`: 200, `json('success') === true`; `json('data.html')` contains `3.1 Program Educational Objectives`, `Extensively-trained professionals`, `3.2.1 General outcomes`, `Communicate effectively.`, `&#10003;` (or `✓`), and does not contain `class="panel`.
- `test_components_preview_escapes_markup`: PEO description `<b>x</b>` → html contains `&lt;b&gt;x&lt;/b&gt;`, not `<b>x</b>`.
- `test_components_preview_empty_states`: items `[]`, sections `[]`, outcomes `[]` → html contains `Your PEOs appear here as you type them.` and `Your outcome sections appear here.`; a section with no outcomes → `Outcomes you add to this section appear here.`; a PEO with empty description → `Type this PEO's description in the form.`; an outcome with empty statement → `Type this outcome's statement in the form.`
- `test_components_preview_ids_are_prefixed`: every match of `/\bid="([^"]+)"/` in html starts with `preview-`.
- `test_components_preview_rejects_invalid_input`: PEO description of 4001 chars → 422, `json('errors')` has key `programObjectives.items.0.description`.
- `test_components_preview_relationship_empty_states`: sections `[]` → `Relationship tables appear once you add outcome sections.`
- `test_components_preview_writes_nothing`: `CurriculumPublication::count()` and `CurriculumProposal::count()` (`App\Models\Cais`) before/after → unchanged.
- `test_preview_needs_the_editor_permission`: `syncRoles([Roles::OLOI])` → 403; `syncRoles([Roles::ADMIN])` → 403; logged out (`auth()->logout()`) → 401 or redirect (assert not 200).

- [ ] **Step 2: Run to verify they fail**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=EntryPreviewTest`
Expected: FAIL (404 for the route).

- [ ] **Step 3: Implement**

- Limiter in `AppServiceProvider`: `RateLimiter::for('curriculum-preview', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->getKey() ?? $r->ip()))`.
- `EntryPreviewRequest`: `authorize()` returns true with the comment `// The route group's import-curricula Gate is the HTTP authorization boundary.` (same as `EntryRequest`). `rules()`: `programName` nullable string max:255; `programObjectives` sometimes array; `programOutcomes` sometimes array; `curriculumMap` sometimes array; `subjects` sometimes array max:500; `subjects.*.row_key` nullable string max:255; `subjects.*.title` nullable string max:255. Deep rules stay in `ProgramOutcomes` / `CurriculumMap`.
- `EntryPreview::components()`: `$objectives = $programOutcomes->validateObjectives($in['programObjectives'] ?? [])`; `$outcomes = $programOutcomes->validate($in['programOutcomes'] ?? [], false, $in['programObjectives'] ?? [])`; render `curriculum.shared.entry.preview.components` with `programObjectives => objectivesForDisplay($objectives)` and `outcomeGroups => forDisplay($outcomes, $in['programName'] ?: 'the selected program', $objectives['sections'] ?? null)` (mirrors `CatalogPageFactory:122-133`).
- `preview/components.blade.php`: `@include('curriculum.shared.catalog.partials.program-outcomes', ['preview' => true])`.
- `program-outcomes.blade.php` with `$preview` true: no outer `<section class="panel …">` and no `<h3>Program components</h3>` (keep the inner sections); IDs prefixed `preview-` (`@php($p = ($preview ?? false) ? 'preview-' : '')`); empty and blank texts from Step 1 replace "…recorded in this version", "(blank)" (PEO description) and "Statement not recorded in this version."; in the relationships part, "No outcome relationship tables recorded in this version." becomes the relationship text from Step 1 and "No relationships recorded for this group." becomes `Outcomes you add to this section appear here.` `$preview` false: output unchanged.
- Route: `Route::post('/preview/components', [EntryPreviewController::class, 'components'])->middleware('throttle:curriculum-preview')->name('preview.components');`

- [ ] **Step 4: Run to verify they pass**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=EntryPreviewTest`
Expected: PASS. Then the full suite: all green (catalog and PDF tests prove `$preview` false is unchanged).

---

### Task 2: Map preview endpoint

**Files:**
- Modify: `app/Services/Curriculum/Import/EntryPreview.php`
- Modify: `app/Http/Controllers/Curriculum/Shared/EntryPreviewController.php`
- Create: `resources/views/curriculum/shared/entry/preview/map.blade.php`
- Modify: `resources/views/curriculum/shared/catalog/partials/curriculum-map-table.blade.php` (add `$preview`)
- Modify: `routes/web.php` (next to the Task 1 route)
- Test: `tests/Feature/EntryPreviewTest.php`

**Interfaces:**
- Consumes: Task 1's `EntryPreviewRequest`, limiter, controller.
- Produces:
  - Route `POST /curricula/preview/map`, name `curricula.preview.map`, middleware `throttle:curriculum-preview`.
  - `EntryPreview::map(array $input): string` — `$input` as Task 1 plus `curriculumMap` (array) and `subjects` (list of `{row_key, title}`).
  - `curriculum-map-table.blade.php` accepts `$preview` (bool, default false).

- [ ] **Step 1: Write the failing tests** (same file). Helper `map(array $mapOverrides = [], array $subjects = null)` posts the Task 1 payload plus fixed UUIDs `LEGEND`, `HEADING`, `SUBHEADING`, `SUBJECT`:

```php
'subjects' => [['row_key' => self::SUBJECT, 'title' => 'Introduction to Computing']],
'curriculumMap' => ['number' => '3.4', 'title' => 'Curriculum map',
    'legend' => [['id' => self::LEGEND, 'code' => 'I', 'description' => 'Introduced']],
    'groups' => [['id' => self::HEADING, 'number' => 'A.', 'title' => 'General Education', 'parent_id' => null],
                 ['id' => self::SUBHEADING, 'number' => 'A.1.', 'title' => 'GE Core Courses', 'parent_id' => self::HEADING]],
    'rows' => [['subject_key' => self::SUBJECT, 'group_id' => self::SUBHEADING, 'cells' => [self::OUTCOME => self::LEGEND]]]]
```

Tests:
- `test_map_preview_shows_headings_subjects_and_legend`: 200; html contains `3.4 Curriculum map`, `A. General Education`, `A.1. GE Core Courses`, `Introduction to Computing`, `Introduced`, and the subject appears after `A.1. GE Core Courses` (`strpos` order).
- `test_map_preview_empty_states`: legend/groups/rows `[]` → `Headings you create in step 2 appear here.` and `Legend symbols you define in step 1 appear here.`; one heading with no rows → `Subjects you add in step 3 appear under this heading.`; outcomes `[]` and sections `[]` → `Outcome columns come from Program components above.`
- `test_map_preview_ids_are_prefixed`: same assertion as Task 1.
- `test_map_row_for_a_removed_subject_returns_422`: `subjects` `[]` with the row above → 422, errors has `curriculumMap.rows.0.subject_key`.

- [ ] **Step 2: Run to verify they fail**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=EntryPreviewTest`
Expected: the four new tests FAIL (404).

- [ ] **Step 3: Implement**

- `EntryPreview::map()`: validate objectives and outcomes as in `components()`, then `$map = $curriculumMap->validate($in['curriculumMap'] ?? [], $subjects, $outcomes, $objectives, false)` and `$view = $curriculumMap->forDisplay($map, $subjects, $outcomes, $objectives)`; render `preview/map.blade.php` with `mapView => $view`. Share the objectives/outcomes step with `components()` through one private method.
- `preview/map.blade.php`: when `$mapView` is null, render nothing (the pane is hidden by JS when the map is off). Otherwise an `<h4 id="preview-map-heading">` with `$mapView['heading']`, a `div.curriculum-map-scroll` (`role="region"`, `aria-labelledby="preview-map-heading"`, `tabindex="0"`) containing the table partial with `['mapView' => $mapView, 'printMap' => false, 'preview' => true]`.
- `curriculum-map-table.blade.php` with `$preview` true: a heading/subheading with no rows gets one row `<td colspan="{{ count($columnGroup['columns']) + 1 }}" class="text-muted">Subjects you add in step 3 appear under this heading.</td>`; no groups → a `<p>` with the step 2 text; no column groups → the "Outcome columns…" text instead of "No program outcome columns recorded for this map."; empty legend → the step 1 text in place of the list. `$preview` false: unchanged.
- Route: `Route::post('/preview/map', [EntryPreviewController::class, 'map'])->middleware('throttle:curriculum-preview')->name('preview.map');`

- [ ] **Step 4: Run to verify they pass**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=EntryPreviewTest`, then the full suite. Expected: PASS, all green.

---

### Task 3: Live preview module (browser)

**Files:**
- Create: `public/js/entry/live-preview.js`
- Test: `tests/js/live-preview.test.js`

**Interfaces:**
- Produces:
  - `createLivePreview({ send, show, delay = 300 })` → `{ refresh(): void, setLocked(locked: boolean): void }`.
    - `send(signal: AbortSignal): Promise<string>` resolves to HTML; rejects with `RequestError` (`status`, `errors`) or an `AbortError`.
    - `show(update)` where `update` is one of `{ state: 'updating' }`, `{ state: 'ready', html }`, `{ state: 'paused', message }`, `{ state: 'unavailable', message }`, `{ state: 'locked', message }`.
  - `mountLivePreview(aside: HTMLElement, { collect: () => object, active?: () => boolean })` → `{ refresh, setLocked }`. Reads `aside.dataset.previewUrl`; `send` = `request(url, {method: 'POST', body: collect(), signal}).then(data => data.html)`; `show` writes `[data-preview-status]` (`textContent`) and, for `ready`, sets `[data-preview-body]` to the server HTML; for `locked`, sets the body's `textContent` to the message. When `active()` is false, `aside.hidden = true` and no request is sent; when it turns true again, `aside.hidden = false` and it refreshes.

- [ ] **Step 1: Write the failing tests** (`node:test`, no DOM; use `delay: 5` and a `wait(ms)` helper; import `RequestError` from `../../public/js/shared/http.js`):
- `a burst of refresh calls sends one request`: 3 × `refresh()` → after 30 ms `send` called once, last `show` is `{state: 'ready', html: '<p>ok</p>'}`, and a `{state: 'updating'}` came before it.
- `an older slow response never replaces a newer one`: first `send` resolves `'old'` after 40 ms, second resolves `'new'` after 5 ms; `refresh()`, wait 10, `refresh()`, wait 80 → no `show` with `html: 'old'`, last is `'new'`; the first call's `signal.aborted === true`.
- `a validation error keeps the old preview and shows the server message`: `send` rejects `new RequestError('Check the highlighted fields.', {'programObjectives.items.0.description': ['The PEO description may not be greater than 4000 characters.']}, 422)` → last `show` is `{state: 'paused', message: 'Preview paused: The PEO description may not be greater than 4000 characters.'}` and no `ready` after it.
- `other failures show the unavailable note`: statuses 0, 419, 429, 500 → `{state: 'unavailable', message: 'Preview unavailable right now. Your work is not affected.'}`.
- `recovers after a failure`: reject once (422), then resolve `'fixed'` → last `show` is `ready` with `'fixed'`.
- `ignores aborted requests`: `send` rejects `new DOMException('x', 'AbortError')` → no `paused`/`unavailable` shown.
- `locked previews send nothing`: `setLocked(true)`, `refresh()` → `send` never called; `show` got `{state: 'locked', message: 'The preview appears once a program is selected.'}`.
- `unlocking refreshes`: `setLocked(true)`, then `setLocked(false)` → `send` called once after the delay.

- [ ] **Step 2: Run to verify they fail**

Run: `node --test tests/js/live-preview.test.js`
Expected: FAIL (module not found).

- [ ] **Step 3: Implement `public/js/entry/live-preview.js`** with the interfaces above: one `setTimeout` debounce, one `AbortController` per request (abort the previous one first), and a sequence counter. A settled request calls `show` only if it is still the latest. `mountLivePreview` is not unit-tested (DOM); keep it a thin adapter.

- [ ] **Step 4: Run to verify they pass**

Run: `npm test`
Expected: all JS tests PASS.

---

### Task 4: Wire the panes into the entry page

**Files:**
- Modify: `resources/views/curriculum/shared/entry/partials/program-outcomes.blade.php:5-53`
- Modify: `resources/views/curriculum/shared/entry/partials/curriculum-map.blade.php:5-72`
- Modify: `resources/css/app.css` (near `.map-field-row`, line ~150)
- Modify: `public/js/entry/entry-page.js:53-62, 254-257, 336-345`
- Test: `tests/Feature/EntryPreviewTest.php`

**Interfaces:**
- Consumes: Task 3 `mountLivePreview`; routes `curricula.preview.components`, `curricula.preview.map`.

- [ ] **Step 1: Write the failing test** `test_entry_page_has_both_preview_panes`: `GET /curricula/create` → 200; sees `data-live-preview="components"`, `data-live-preview="map"`, `route('curricula.preview.components')`, `route('curricula.preview.map')` and `Preview · how it will look` (twice: `substr_count` = 2).

- [ ] **Step 2: Run to verify it fails**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=test_entry_page_has_both_preview_panes`
Expected: FAIL.

- [ ] **Step 3: Implement**

- In each entry partial, wrap the existing `<fieldset data-entry-controls>` and a new aside in `<div class="entry-preview-layout">`:

```blade
<aside class="entry-preview" data-live-preview="components" data-preview-url="{{ route('curricula.preview.components') }}" aria-labelledby="components-preview-title">
    <div class="entry-preview-header">
        <h3 id="components-preview-title" class="text-sm font-semibold text-cobra-green">Preview · how it will look</h3>
        <p data-preview-status role="status" class="text-xs text-muted"></p>
    </div>
    <div data-preview-body aria-live="off">The preview appears once a program is selected.</div>
</aside>
```

  (The map aside uses `data-live-preview="map"`, `map-preview-title` and `curricula.preview.map`.)
- CSS: `.entry-preview-layout` single-column grid with gap; at `min-width: 64rem` `grid-template-columns: minmax(0,3fr) minmax(0,2fr)`. `.entry-preview`: dashed border in `var(--color-workspace-line)`, light tint from the existing palette, rounded, padding, `min-width: 0`; at `64rem` `position: sticky; top: 1rem; align-self: start; max-height: calc(100vh - 2rem); overflow: auto`. Preview tables scroll inside (`.curriculum-map-scroll` already does).
- `entry-page.js`:
  - Keep the program-name expression from line 56 in a `const programName` and pass it to both `initializeProgramOutcomes` and the previews.
  - After `mapEditor` is created: `componentsPreview = mountLivePreview(root.querySelector('[data-live-preview="components"]'), {collect: () => ({...outcomes.read(), programName})})` and `mapPreview = mountLivePreview(root.querySelector('[data-live-preview="map"]'), {collect: () => ({...outcomes.read(), programName, curriculumMap: mapEditor.read(), subjects: rows.map(row => ({row_key: row.row_key, title: row.title}))}), active: () => !Array.isArray(mapEditor.read())})`. (`mapEditor.read()` returns `[]` when the map is off.)
  - `resetReview()` (called on checklist and outcome changes) also calls `componentsPreview?.refresh(); mapPreview?.refresh();`.
  - The map editor's `onChange` lambda (line 62) also calls `mapPreview?.refresh()`.
  - `syncSelection()` calls `componentsPreview?.setLocked(Boolean(message)); mapPreview?.setLocked(Boolean(message));` (use `message`, not `fieldset.disabled`, which is also true while saving).
  - Call both `refresh()` once after setup.

- [ ] **Step 4: Run tests**

Run: the filter above, then the full PHP suite and `npm test`. Expected: all PASS.

- [ ] **Step 5: Check in the browser** (developer or the `run` skill): open `/curricula/create`, choose a college and program, type a PEO and a map heading. Expected: pane updates ~0.3 s after typing stops; on a ≥1024 px window it stays pinned while scrolling; on a narrow window it sits under the form; turning the map checkbox off hides the map pane.
  - **Partly done Nov 22** (headless Chrome, Chair, 1440px and 375px, nothing saved):
    - Checked: text typed into Program components (PEO introduction) appeared in the preview pane within about
      2 seconds, on desktop beside the form and on a phone. No failed preview requests and no console errors.
    - Not checked: the pane staying pinned while scrolling, and the curriculum map preview (the map was left off).

---

### Task 5: Docs

**Files:**
- Modify: `MD/24_Program_Outcomes.md`, `MD/25_Curriculum_Map.md` (a short "Live preview" section: what it shows, when it pauses, that nothing is saved, the routes and limiter)
- Modify: `MD/Codebase_Explained.md:154` (add `live-preview.js` to the editor's helpers list) and the lookup table rows at `:279-280` (add `Import/EntryPreview`, `EntryPreviewController`)

- [ ] **Step 1: Update the three docs** with the behaviour above (exact copy from Global Constraints).
- [ ] **Step 2: Run the full PHP suite and `npm test` once more.** Expected: all green. Report to the developer; do not commit unless asked.
