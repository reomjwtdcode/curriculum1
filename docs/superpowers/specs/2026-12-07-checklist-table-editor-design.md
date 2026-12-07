# Checklist table in the subject editor — design

Date: 2026-12-07 · Size: small change (browser side only)

## Intent

In the Subjects step, each semester should look like the read-only checklist table
(`resources/views/curriculum/shared/catalog/checklist-table.blade.php`), with one extra **Edit** column.
The editor then sees the checklist the way it will look once saved, and can still change any subject.

Applies to all three editors: Manual entry, Import (PDF review) and Edit draft.

## Approaches

1. **Edit draft only.** Smallest change; its pop-up editor stays as is. Leaves the three editors looking different.
2. **All three, Edit opens the pop-up everywhere.** One look on every page. Manual entry and Import stop opening
   subjects in place. **Picked by the user.**
3. **All three, Edit opens the fields in a full-width strip under the row.** Keeps in-place editing, but more work
   and a table row that changes height while editing.

## Design

- **Table per semester.** Each semester card shows a table with Catalog code, Descriptive title, Lecture units,
  Laboratory units, Total units, Prerequisites, and Edit. Same styling and column widths as the read-only table,
  plus a narrow Edit column. The elective options groups use the same table.
- **Cell values** come from the subject as it is being edited, not from the server:
  - Code, or a muted "No code" when blank. Title, or a muted "No title"; elective slots get the small
    "Elective slot" line under the title, as on the read-only page.
  - Units as entered; blank shows "—".
  - Prerequisites: chosen subjects' codes joined with ", ", then "; " and the free text, the same rule the server
    uses when saving (`ChecklistPrerequisites::resolve`). Blank shows "—".
- **Edit** opens the pop-up editor that Edit draft uses today, now in every mode. Apply and Cancel work as today.
  **Remove this row** stays inside the pop-up.
- **+ Add subject / + Add elective slot** open the pop-up for the new subject. Cancel removes it. After Apply,
  focus returns to **+ Add subject** so the next entry is one click away.
- **Semesters one per row.** The table needs about 1024px, so semesters no longer sit two side by side.
- **Narrow screens.** The table scrolls sideways inside its card (64rem minimum, as on the read-only page).

## Unchanged

Saving, validation rules, stored data and the server. Semester header counts, Total units footer, NOTE box,
+ Add semester, + Add year, search, Collapse all sections, and the read-only page.

## Builder's calls (flagged for review)

- An unfinished subject (the same check that drives "N unfinished" in the header) gets a small brown
  "Unfinished" label under its title, so it shows without opening it.
- The Edit column stays pinned to the right edge while the table scrolls sideways on narrow screens.
- Import's PDF page and "Original extracted values" stay in the pop-up only; no extra column.
- Each subject's form fields stay out of sight until Edit moves them into the pop-up, as Edit draft does now.
- Errors: a browser check (bad code or units) or a refused save opens the pop-up on the first subject with a
  problem, as Edit draft does for browser checks today. The error list's "Locate course" buttons open the pop-up.
  Fields must never open inside the narrow Edit cell.
- Search hides non-matching table rows and opens the sections that still have matches, as it does with cards today.
- While editing the header code: the header reads "10 subjects ? 2 unfinished"; the "?" is a broken "·". Fix it.

## Files likely touched

`public/js/entry/editor-sections.js`, `public/js/entry/entry-page.js`, `resources/css/app.css`,
JS tests in `tests/js/`, and docs that describe the old layout: `docs/design-reference.md` (semesters two to a
row; the course row's Edit chip) and `docs/curriculum-module.md` (inline editor in Manual entry and Import).
