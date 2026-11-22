# Curriculum Entry Stepper Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show the curriculum entry pages (Manual, Edit draft, Import) one step at a time with a step bar, Back / Next, Save unfinished draft on every step, and Submit on the last step.

**Architecture:** Front end only. The pages keep one form and all existing save/validation logic. A new ES module `public/js/entry/stepper.js` holds pure step logic (unit-tested with `node --test`) plus a small DOM binding that hides every `[data-step]` section except the current one. `entry-page.js` wires the stepper into its existing lock, save, error and preview flows.

**Tech Stack:** Laravel 10 Blade, Tailwind CSS 4 (`resources/css/app.css`), native ES modules in `public/js/`, `node --test` for JS, PHPUnit feature tests.

**Spec:** `docs/superpowers/specs/2026-11-19-entry-stepper-design.md`

## Global Constraints

- No server, route, validation or database changes.
- No Livewire, Alpine.js or jQuery; PSR-12 for any PHP.
- Step order for every page: 1 Details · 2 Program components · 3 Subjects · 4 Curriculum map · 5 Review and submit.
- Steps 2–5 locked until step 1 is satisfied (Manual/Edit: `selectionLockMessage()` is empty; Import: the PDF was extracted, i.e. `token` is set and the review panel is shown).
- Without JavaScript every section stays visible; only `mountStepper` hides sections.
- Interactive targets ≥ 44px; no horizontal scroll at phone width; colours from existing tokens only.
- `sessionStorage` reads/writes wrapped in try/catch; key `entry-step:` + `location.pathname`.
- Commit only when the user asks (CLAUDE.md overrides the per-task commit steps — skip them unless asked).
- Tests: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact` and `npm test`.

## Review Focus

1. A rejected final save whose first error is on a hidden step (e.g. `title` while on step 5) must switch to that step and focus the field — never a silent no-op.
2. Native browser validation on submit for a field in a hidden step (the browser cannot focus hidden controls) must switch steps rather than block silently.
3. Changing college/program/PDF on step 1 after reaching later steps re-locks steps 2–5; the current step must fall back to 1, not stay on a now-locked step.
4. Import before extraction: Save unfinished draft and Next are disabled (no token yet); after a successful extraction the page moves to step 2.
5. Restoring a remembered step on load when that step is locked (fresh `/curricula/create`) falls back to step 1.

---

### Task 1: Pure step logic

**Files:**
- Create: `public/js/entry/stepper.js`
- Test: `tests/js/stepper.test.js`

**Interfaces:**
- Produces:
  - `export const STEP_COUNT = 5`
  - `export function stepForErrors(keys: string[]): number | null` — lowest step owning any key. Prefix rules: `rows` → 3, `curriculumMap` → 4, `programOutcomes` / `programObjectives` → 2, `reviewed` → 5, `draftToken` and `workingDraftId` → ignored, anything else → 1. Prefix = text before the first `.`. Returns `null` when no key maps.
  - `export function resolveStep(wanted: number, isUnlocked: (step: number) => boolean): number` — `wanted` if it is an integer 1..STEP_COUNT and `isUnlocked(wanted)`, else 1.

- [ ] **Step 1: Write the failing tests** in `tests/js/stepper.test.js`:

```js
test('server errors open the earliest step that owns one', () => {
    assert.equal(stepForErrors(['reviewed', 'rows.4.code']), 3);
    assert.equal(stepForErrors(['curriculumMap.rows.0', 'title']), 1);
    assert.equal(stepForErrors(['programOutcomes.abc.0.text']), 2);
    assert.equal(stepForErrors(['curriculumMap.legend']), 4);
    assert.equal(stepForErrors(['reviewed']), 5);
    assert.equal(stepForErrors(['draftToken']), null);
    assert.equal(stepForErrors([]), null);
});
test('a locked, missing or out-of-range step falls back to step 1', () => {
    const upTo = max => step => step <= max;
    assert.equal(resolveStep(4, upTo(5)), 4);
    assert.equal(resolveStep(4, upTo(1)), 1);
    assert.equal(resolveStep(0, upTo(5)), 1);
    assert.equal(resolveStep(6, upTo(5)), 1);
    assert.equal(resolveStep(Number('x'), upTo(5)), 1);
});
```

- [ ] **Step 2: Run** `npm test` — expect FAIL (module not found).
- [ ] **Step 3: Implement** `STEP_COUNT`, `stepForErrors`, `resolveStep` in `public/js/entry/stepper.js`.
- [ ] **Step 4: Run** `npm test` — expect all pass.

---

### Task 2: Step markup on the entry pages

**Files:**
- Create: `resources/views/curriculum/shared/entry/partials/stepper-nav.blade.php`
- Create: `resources/views/curriculum/shared/entry/partials/stepper-footer.blade.php`
- Modify: `resources/views/curriculum/shared/entry/manual.blade.php`
- Modify: `resources/views/curriculum/chair/entry/import.blade.php`
- Modify: `resources/views/curriculum/shared/entry/partials/program-outcomes.blade.php` (add `data-step="2"`)
- Modify: `resources/views/curriculum/shared/entry/partials/curriculum-map.blade.php` (add `data-step="4"`, heading "4. Curriculum map", intro sentence: "Define your legend and headings, add subjects from step 3, then fill the map. …")
- Test: `tests/Feature/EntryStepperTest.php`

**Interfaces:**
- Produces (DOM contract for Task 3):
  - `<nav data-entry-stepper aria-label="Curriculum entry steps" class="entry-steps">` containing an `<ol>` of five `<button type="button" data-step-target="n">` with `<span>n</span>` + label. Replaces the old anchor `.entry-steps` nav. Labels — Manual: `Curriculum details`, `Program components`, `Subjects`, `Curriculum map`, `Review and submit`; Import: `Program and document`, `Program components`, `Review subjects`, `Curriculum map`, `Review and submit`. Partial takes `$labels` (list of 5 strings).
  - Each section carries `data-step="n"`. Import step 1 is the `data-extract-form` element.
  - Footer partial: `<div data-step-footer class="entry-step-footer">` with `[data-save-working-draft]` button (`button-secondary`, "Save unfinished draft"), `<button type="button" data-step-back class="button-secondary">Back</button>`, `<button type="button" data-step-next class="button-primary">Next</button>`. Placed once, after the last step (Manual: after the `</form>`; Import: after `data-review-panel`), before the subject-row include.
  - The step 5 sections no longer contain a `[data-save-working-draft]` button (exactly one per page, in the footer).
- Section order inside the forms: Manual — details, outcomes, **subjects (`3. Subjects by year and semester`)**, **map**, review (`5. Review and submit`). Import — inside the save form: outcomes, **review subjects (`3. Review the extracted checklist`)**, **map**, save (`5. Review and submit`). Step-bar nav on Import moves out of the save form to directly after the page header.

- [ ] **Step 1: Write the failing feature test** `tests/Feature/EntryStepperTest.php` (`withCredentials()` in `setUp`, as in `CurriculumImportTest`):

```php
public function test_manual_entry_renders_five_steps_with_subjects_before_the_map(): void
{
    $html = $this->get('/curricula/create')->assertOk()
        ->assertSee('data-entry-stepper', false)
        ->assertSeeInOrder(['data-step-target="1"', 'data-step-target="2"', 'data-step-target="3"', 'data-step-target="4"', 'data-step-target="5"'], false)
        ->assertSeeInOrder(['data-step="1"', 'data-step="2"', '3. Subjects by year and semester', '4. Curriculum map', '5. Review and submit'], false)
        ->getContent();
    $this->assertSame(1, substr_count($html, 'data-save-working-draft'));
    $this->assertStringContainsString('data-step-footer', $html);
}

public function test_import_renders_the_same_five_steps_with_the_upload_as_step_one(): void
{
    $html = $this->get('/curricula/import')->assertOk()
        ->assertSeeInOrder(['data-entry-stepper', 'data-extract-form', '3. Review the extracted checklist', '4. Curriculum map', '5. Review and submit'], false)
        ->getContent();
    $this->assertMatchesRegularExpression('/<form[^>]*data-extract-form[^>]*data-step="1"|<form[^>]*data-step="1"[^>]*data-extract-form/', $html);
    $this->assertSame(1, substr_count($html, 'data-save-working-draft'));
}
```

- [ ] **Step 2: Run** `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=EntryStepperTest` — expect FAIL.
- [ ] **Step 3: Create the two partials and update the four views** per the Interfaces block.
- [ ] **Step 4: Run** the filtered test — expect PASS; then the full suite — expect no regressions (watch `CurriculumMapTest`, `CurriculumImportTest`, `ChangeLogTest`).

---

### Task 3: Stepper behaviour on the page

**Files:**
- Modify: `public/js/entry/stepper.js` (add DOM binding)
- Modify: `public/js/entry/entry-page.js`
- Modify: `resources/css/app.css` (`.entry-steps` block near line 339 and the override near line 686)

**Interfaces:**
- Consumes: Task 1 exports; Task 2 DOM contract.
- Produces: `export function mountStepper(root: HTMLElement, { isUnlocked: (step) => boolean, onChange?: (step) => void, canSaveDraft: () => boolean }): { show(step: number): void, showFor(element: Element): void, refresh(): void, current(): number }`
  - `mountStepper` returns `null` when `root` has no `[data-entry-stepper]`.
  - `show(step)`: `resolveStep`, set `hidden` on every `[data-step]` except the current, `aria-current="step"` on its button (removed elsewhere), disable locked step buttons, `data-step-back` hidden on step 1, `data-step-next` hidden on step 5 and disabled when step+1 is locked, scroll the step's section top into view, focus its `h2` (give it `tabindex="-1"`), save to `sessionStorage`, call `onChange(step)` only when the step changed.
  - `showFor(element)`: `show(Number(element.closest('[data-step]')?.dataset.step))` when that section is hidden; no-op otherwise. Must not move focus away from the caller's later `focus()` (only focus the heading when called through `show` directly by the user — pass an internal flag).
  - `refresh()`: re-apply locks; if the current step became locked, `show(1)`.
  - Restores the remembered step on mount via `resolveStep`.
  - Registers a capture-phase `invalid` listener on `root`: if the target is in a hidden step, `showFor(target)` then `queueMicrotask(() => target.reportValidity())`.

- [ ] **Step 1: Implement `mountStepper`** in `public/js/entry/stepper.js` per the contract above. Step-bar clicks call `show(n)`; Back/Next call `show(current ∓ 1)`.
- [ ] **Step 2: Wire it into `initializeEntry()`** in `public/js/entry/entry-page.js`:
  - Mount after `sections` is created: `isUnlocked: step => step === 1 || (manual ? !selectionLockMessage() : Boolean(token) && !root.querySelector('[data-review-panel]').hidden)`; `onChange`: step 2 → `componentsPreview.refresh()`, step 4 → `mapEditor.refresh(); mapPreview.refresh()`.
  - `syncSelection()` ends with `stepper?.refresh()`; it also disables `[data-save-working-draft]` when `!manual && !token`.
  - `invalidatePreview()` (Import) and a successful extraction call `stepper?.refresh()`; extraction success then calls `stepper.show(2)` instead of scrolling to the review panel.
  - Before every reveal-and-focus of a row (`locate-course-error` handler, `validateAllUnitFields`, `validateAllCourseCodes`): `stepper?.showFor(node)`.
  - In both `catch (error)` blocks that call `showErrors` (save and unfinished save): first `const step = stepForErrors(Object.keys(error.errors ?? {})); if (step) stepper?.show(step);` — keep the existing extract-form catch unchanged (its errors are all step 1).
- [ ] **Step 3: Style** in `resources/css/app.css`: `.entry-steps` keeps its grid but becomes a five-column row from `sm` up (`sm:grid-cols-5`); buttons replace links (same look; `[aria-current="step"]` gets the yellow number + `var(--color-workspace-soft)` background; `:disabled` uses `opacity-50 cursor-not-allowed`). Below `sm`, hide the label text and show numbers only, keeping each button ≥ 44px. Add `.entry-step-footer { display:flex; flex-wrap:wrap; align-items:center; gap:0.75rem; margin-top:1.25rem; }` with Back/Next pushed right (`margin-left:auto` on a wrapper).
- [ ] **Step 4: Run** `npm run build`, `npm test`, and the PHP suite — expect all pass.
- [ ] **Step 5: Check in the browser** at `/curricula/create` and `/curricula/import` (desktop and ~375px wide): steps 2–5 locked until program chosen; Next/Back/step-bar work; Save unfinished draft works on step 2; submit with an empty title from step 5 jumps to step 1 and focuses Curriculum name; changing the program after reaching step 3 returns to step 1 only if the selection becomes incomplete; reload on Edit draft returns to the remembered step. Run every Review Focus item.
  - **Partly done Nov 22** (headless Chrome, Chair, 1440px and 375px, nothing saved):
    - Checked: steps 2–5 locked until a college and program are chosen, and the locked Next explains why. Next
      walks steps 1 → 5. Phones show numbers only and "Save draft" on one row. Import step 1 is locked the same way.
      No console errors.
    - Fixed: on short steps the bar showed its top line mid-page; the line and shadow now show only while it
      floats (`barFloats`, `data-floating`).
    - Not checked: Back and step-bar clicks, Save unfinished draft, submitting with an empty title, changing the
      program after step 3, and reloading Edit draft.

---

### Task 4: Docs

**Files:**
- Modify: `docs/curriculum-module.md` (entry workflow description: one step at a time, order, draft save on every step)
- Modify: `docs/design-reference.md` (add a "November 19 entry stepper" entry under the menu-button entry)

- [ ] **Step 1: Update both docs** — describe the behaviour above in plain language; no code.
- [ ] **Step 2: Run** the PHP suite and `npm test` once more — expect all pass.
