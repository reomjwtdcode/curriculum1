# Checklist Table in the Subject Editor — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** In Manual entry, Import and Edit draft, show each semester's subjects as the read-only checklist table with an Edit column. Edit opens the pop-up subject editor in every mode.

**Architecture:** Browser side only. Small pure helpers produce the cell text, and the semester tables use them. `EditorSections.render` draws one table per semester and keeps each subject's form fields in a CSS-hidden holder. `entry-page.js` creates the pop-up editor in every mode, instead of only in Edit draft, and opens it from the Edit buttons, the Add buttons and error locating.

**Tech Stack:** Native ES modules in `public/js/`, Blade, Tailwind CSS (built by Vite), `node --test` for JS, PHPUnit via Herd PHP 8.4.

**Spec:** `docs/superpowers/specs/2026-12-07-checklist-table-editor-design.md`

## Global Constraints

- No Livewire, Alpine.js or jQuery. Build DOM with `createElement`/`textContent`, never `innerHTML` with row data.
- The table reuses the read-only classes `catalog-table checklist-table` and the column classes `checklist-code-column`, `checklist-unit-column`, `checklist-prerequisite-column`.
- Column headers, exactly: `Catalog code`, `Descriptive title`, `Lecture units`, `Laboratory units`, `Total units`, `Prerequisites`, and a last column whose header is a screen-reader-only `Edit`.
- Blank code shows `No code` and blank title shows `No title`, both muted. Blank units and prerequisites show `—`. Elective slots get the small `Elective slot` line, and unfinished subjects get a brown `Unfinished` line.
- Prerequisite text rule (same as `ChecklistPrerequisites::resolve`): chosen codes joined with `", "`, then `"; " + text` when text is not empty; with no codes, just the text.
- Saving, validation, stored data, the server and the read-only page do not change.
- CLAUDE.md: run `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact` after changes. Do not commit unless the user asks; commits go directly on `main`.
- CSS changes need `npm run build` (Vite builds CSS only).

## Review Focus

- A refused save with errors on two subjects in one semester: the pop-up opens on the lower-indexed one, and form fields never appear in the page or the Edit cell. Owned by Task 2 (browser check 6).
- Cancel on a new subject leaves no empty row in the table. Cancel on an existing one shows its old values again. Owned by Task 2 (browser check 3).
- Search: "N of M subjects shown" counts table rows, semesters without matches hide, and clearing the search restores them. Owned by Task 2 (browser check 5).
- Escape closes the pop-up like Cancel, and focus goes back to that row's Edit button. For a new subject, focus goes to that semester's + Add subject. Owned by Task 2 (browser check 4).
- At 390px wide, the table scrolls sideways and the Edit button stays visible at the right edge. Long titles and prerequisites wrap. Owned by Task 2 (browser check 7).

---

### Task 1: Cell text helpers

**Files:**
- Modify: `public/js/entry/prerequisites.js` (add export)
- Modify: `public/js/entry/editor-sections.js:62-81` (add exports; header text uses the new helper)
- Test: `tests/js/prerequisites.test.js`, `tests/js/editor-sections.test.js`

**Interfaces:**
- Produces:
  - `prerequisiteText(row, rows) -> string` in `prerequisites.js`. It reads `row.prerequisite_subjects ?? []` and `row.prerequisite_text ?? ''`. It looks each chosen key up in `rows` by `row_key` and skips keys that are missing or have a blank code. It returns `''` when there is nothing to show.
  - `subjectCells(row, rows) -> {code: string|null, title: string|null, lecture_units: string, laboratory_units: string, units: string, prerequisites: string, slot: boolean}` in `editor-sections.js`. `code` and `title` are the value as entered, or `null` when blank after trimming. Units are `String(value)`, or `'—'` for `null`, `undefined` or `''`. `prerequisites` is `prerequisiteText(...)`, or `'—'` when empty. `slot` is `row.entry_type === 'Elective slot'`.
  - `groupCountText(group) -> string` in `editor-sections.js`, for `{yearKey, entries, incomplete}`. It returns `` `${entries.length} ${yearKey === 'options' ? 'elective options' : 'subjects'}` ``, plus `` ` · ${incomplete} unfinished` `` when `incomplete > 0`.
  - `firstRowErrorField(errors) -> string|null` in `editor-sections.js`. Among keys matching `/^rows\.(\d+)\./`, it returns the one with the lowest row number (the first such key wins a tie). It returns `null` for no match or for `undefined`.

- [ ] **Step 1: Write the failing tests**

In `tests/js/prerequisites.test.js` (add `prerequisiteText` to the existing import):

```js
test('prerequisite text joins chosen codes and free text the way the saved checklist does', () => {
    const rows = [{row_key: 'a', code: 'MATH 1100'}, {row_key: 'b', code: 'CHEM 1100'}, {row_key: 'c', code: ''}];
    assert.equal(prerequisiteText({prerequisite_subjects: ['a', 'b'], prerequisite_text: ''}, rows), 'MATH 1100, CHEM 1100');
    assert.equal(prerequisiteText({prerequisite_subjects: ['a'], prerequisite_text: '2nd year standing'}, rows), 'MATH 1100; 2nd year standing');
    assert.equal(prerequisiteText({prerequisite_subjects: [], prerequisite_text: 'None'}, rows), 'None');
    assert.equal(prerequisiteText({prerequisite_subjects: [], prerequisite_text: null}, rows), '');
    assert.equal(prerequisiteText({prerequisite_subjects: ['gone', 'c'], prerequisite_text: ''}, rows), '');
    assert.equal(prerequisiteText({}, rows), '');
});
```

In `tests/js/editor-sections.test.js` (add the new names to the existing import; reuse the file's `subject()` helper):

```js
test('table cells show the subject as entered, with dashes for blank units and prerequisites', () => {
    const rows = [subject({row_key: 'pre', code: 'MATH 1100'})];
    assert.deepEqual(subjectCells(subject({prerequisite_subjects: ['pre'], prerequisite_text: '', laboratory_units: '0'}), rows),
        {code: 'COMM 1100', title: 'Communication', lecture_units: '3', laboratory_units: '0', units: '3', prerequisites: 'MATH 1100', slot: false});
    assert.deepEqual(subjectCells(subject({code: '  ', title: '', lecture_units: '', laboratory_units: null, units: undefined,
        prerequisite_subjects: [], prerequisite_text: '', entry_type: 'Elective slot'}), rows),
        {code: null, title: null, lecture_units: '—', laboratory_units: '—', units: '—', prerequisites: '—', slot: true});
});

test('semester headers count subjects and unfinished ones with a middle dot', () => {
    assert.equal(groupCountText({yearKey: 'year:1', entries: [{}, {}], incomplete: 1}), '2 subjects · 1 unfinished');
    assert.equal(groupCountText({yearKey: 'year:1', entries: [{}], incomplete: 0}), '1 subjects');
    assert.equal(groupCountText({yearKey: 'options', entries: [{}, {}], incomplete: 0}), '2 elective options');
});

test('a refused save points at the error on the earliest subject', () => {
    assert.equal(firstRowErrorField({'title': ['x'], 'rows.4.code': ['x'], 'rows.2.units': ['x'], 'rows.2.title': ['y']}), 'rows.2.units');
    assert.equal(firstRowErrorField({'rows.10.code': ['x'], 'rows.9.code': ['x']}), 'rows.9.code');
    assert.equal(firstRowErrorField({'title': ['x']}), null);
    assert.equal(firstRowErrorField(undefined), null);
});
```

- [ ] **Step 2: Run the tests and confirm they fail**

Run: `npm test`
Expected: FAIL, because `prerequisiteText`, `subjectCells`, `groupCountText` and `firstRowErrorField` are not exported.

- [ ] **Step 3: Implement the four helpers**

Add the four exports with the signatures above. In `updateGroupInfo`, set `count.textContent = groupCountText(group)`. That replaces the broken ` ? ` with ` · `.

- [ ] **Step 4: Run the tests and confirm they pass**

Run: `npm test`
Expected: all tests pass, including the three new ones and the new prerequisite test.

- [ ] **Step 5: Stop for review.** Do not commit unless the user asks.

---

### Task 2: Semester tables with Edit opening the pop-up in every mode

**Files:**
- Modify: `public/js/entry/editor-sections.js` (`render`, new `subjectTable`, `filter`)
- Modify: `public/js/entry/entry-page.js:26-42, 180-242, 270-345, 461-503, 569-580, 778-784, 832-870, 904-913, 159-163, 1021-1026`
- Modify: `resources/css/app.css` (next to `.checklist-prerequisite-column`, line ~509)
- Modify: `resources/views/curriculum/shared/entry/manual.blade.php:145,149`, `resources/views/curriculum/chair/entry/import.blade.php:181`
- Modify docs: `docs/design-reference.md:61,132`, `docs/curriculum-module.md:87,339`, docblock of `tests/Feature/EntrySubjectEditorLayoutTest.php`
- Test: `npm test`, `artisan test --compact`, browser checks below

**Interfaces:**
- Consumes: `subjectCells`, `groupCountText`, `firstRowErrorField` (Task 1); `subjectComplete` via `this.isComplete`.
- Produces (DOM contract used inside this task):
  - `tr[data-subject-row][data-index="<rows index>"]`, one per subject.
  - `button[data-edit-subject="<rows index>"]` in the last cell.
  - `div[data-row-holder]` after each semester's table, holding that semester's `[data-row]` editor nodes. It is hidden **by CSS**, not by the `hidden` attribute, because `revealDisclosure` clears `hidden`.

- [ ] **Step 1: Draw the tables in `EditorSections`**

In `render`:
- The year body class becomes `grid items-start gap-4 p-4`, so semesters take one full row each. Drop `lg:col-span-2` from the semester picker and the elective actions.
- In each semester body with entries, append `this.subjectTable(group.entries, rows)`, then a `div[data-row-holder]` containing `fragments.get(row.row_key)` for each entry. Keep the empty-semester message, the add buttons, the footer and the NOTE box as they are.

Add `subjectTable(entries, rows) -> HTMLDivElement`. It returns `div.overflow-x-auto` holding a `table.catalog-table.checklist-table.checklist-table-editor` with:
- A colgroup: code, title (no class), unit ×3, prerequisite, `checklist-edit-column`.
- A thead of `th[scope=col]` with the Global Constraints headers. Unit headers get `checklist-units`.
- One `tr[data-subject-row]` per entry, with cells laid out as in `checklist-table.blade.php`:
  - Code: `text-cobra-green font-semibold`, or `text-muted` "No code".
  - Title: a `whitespace-pre-wrap` span, or muted "No title". Under it, `Elective slot` (`text-muted mt-1 block text-xs`) when `slot`, and `Unfinished` (`text-brand-brown mt-1 block text-xs font-semibold`) when `!this.isComplete(row)`.
  - Three `td.checklist-units`.
  - Prerequisites: a `whitespace-pre-wrap` span.
  - Edit: `td.checklist-edit-cell` with `button[type=button].button-secondary.px-3.py-1[data-edit-subject]`, text `Edit`, and `aria-label` `Edit ${code ?? title ?? 'new subject'}`.

In `filter(term)`, use `[data-subject-row]` instead of `[data-row]` for the visible-row check.

- [ ] **Step 2: Add the CSS and build it**

In `resources/css/app.css`, beside the checklist column rules:
- `.checklist-edit-column { width: 6.5rem; }`
- `[data-row-holder] { display: none; }`, with a comment saying why it is not `hidden`.
- `.checklist-table-editor .checklist-edit-cell, .checklist-table-editor thead th:last-child { position: sticky; right: 0; }`, with background `white` on the cell and `var(--color-table-head)` on the header.

Run: `npm run build`
Expected: the build finishes with no errors.

- [ ] **Step 3: Use the pop-up in every mode (`entry-page.js`)**

- Lines 180-207: create `subjectDialog` in every mode by dropping the `if (revision)` guard.
- `openSubject`: call `stepper?.showFor(node)` before moving `node` into the dialog.
- `closeSubject`: before changing `rows`, save the placement row: `apply ? rows[index] : snapshot[index]`. After `renderRows`:
  - For a new subject, focus `[data-add-row][data-year=…][data-semester=…]` for that placement.
  - Otherwise, focus `[data-edit-subject="${index}"]`.
  - If neither exists, keep the existing fallback.
- `validateAllUnitFields`, `validateAllCourseCodes` and the `locate-course-error` handler: open the pop-up in every mode (`if (!subjectEdit) openSubject(index)`). Remove the `else sections.reveal(index)` branch.
- After `showErrors(root, error)` in the two save handlers (lines ~162 and ~1025, not the extraction one at ~992): if `firstRowErrorField(error.errors)` returns a field, dispatch `locate-course-error` with `{detail: {field}}`.
- `renderRows`: remove the open-row `Set` and the `details.open = …` logic.
- `renderRowSummary` becomes `syncRowFields(node, row)`. Keep only the elective-group and specialization show/hide, and update its four callers. The empty `<summary data-row-summary>` stays; CSS already hides it in the pop-up.
- Click handler:
  - Replace `[data-row-summary]` with `[data-edit-subject]` in the selection-lock guard.
  - Remove the two `subjectSummary` branches.
  - Add: `[data-edit-subject]` → `if (busy) return;`, then `openSubject(Number(edit.dataset.editSubject))`, then `return`.
- Add row: always call `openSubject(rows.length - 1, true)`, and remove the inline-focus `else`.
- `filterEditor`: loop over `[data-subject-row]` and set `node.hidden` on those.
- `changeField` lines 778-784: remove the `if (!subjectEdit)` re-render branch, which can't be reached any more.

- [ ] **Step 4: Update the help text and docs**

- `manual.blade.php:145` (Edit draft): `Press Edit on a subject to change it. Apply your changes, then save the draft proposal.`
- `manual.blade.php:149`: `Open a year and semester to see its subjects. Completed sections collapse when you move elsewhere. To move a subject, press Edit and change its Year level and Semester.`
- `import.blade.php:181`: `Open a year and semester to review its subjects. To correct or move a subject, press Edit.`
- `docs/design-reference.md:61` and `:132`, and `docs/curriculum-module.md:87` and `:339`: replace the "two to a row", "inline subject editor" and "Edit chip" descriptions. Add one dated paragraph (December 7, 2026) saying that all three editors now show each semester as the read-only checklist table with an Edit column, and that Edit opens the pop-up.
- `EntrySubjectEditorLayoutTest` docblock: the pop-up editor sizes its fields to its own width (`@container`), not the screen's. The assertions stay.

- [ ] **Step 5: Run all tests**

Run: `npm test`
Expected: all pass.

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`
Expected: all pass (no PHP tests are added; `EntrySubjectEditorLayoutTest` still passes).

- [ ] **Step 6: Check in the browser** at `http://curriculum1.test`, signed in as a local chair account from `database/seeders/LocalCurriculumUserSeeder.php`. If none exists, ask the user to sign in.

1. **Edit draft, Manual entry and Import:** each semester shows the table with the six headers and an Edit column. Semesters take one row each, and the values match the read-only page for the same curriculum.
2. **Edit:** opens the pop-up. Apply updates the row. "+ Add subject" opens the pop-up for a new subject, and after Apply focus is on "+ Add subject".
3. **Cancel:** on a new subject, no row is left. On an existing subject, its old values show again.
4. **Escape:** closes the pop-up like Cancel, and focus goes back to the same row's Edit button.
5. **Search:** "COMM" hides the rows that don't match, the count reads "N of M subjects shown", and clearing the search restores the sections.
6. **Refused save:** blank the title of two subjects in one semester and save the reviewed proposal. The pop-up opens on the first one, and no form fields appear in the page.
7. **At 390px wide:** the table scrolls sideways, the Edit button stays at the right edge, and long titles wrap. The header reads "… subjects · N unfinished".

- [ ] **Step 7: Stop for review.** Do not commit unless the user asks.
