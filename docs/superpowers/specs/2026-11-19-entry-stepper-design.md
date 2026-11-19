# Curriculum entry stepper — design

## Why

A colleague found the add/edit page shows too much at once: five long sections stacked on one page.
The goal is **less on screen at a time**, not forcing people through in order.

## Scope

Pages: **Manual entry** and **Edit draft** (both `resources/views/curriculum/shared/entry/manual.blade.php`)
and **Import** (`resources/views/curriculum/chair/entry/import.blade.php`).

- **Goal:** one section visible at a time, with a step bar, Back / Next, and Submit on the last step.
- **Non-goals:** no server, route, validation or database changes; no separate URL per step.
- **Anti-goals:** an error hidden on a step the user cannot see; users unable to jump between steps;
  losing the existing save, preview, draft or unsaved-changes behaviour.

## Approaches

| | Approach | Trade-off |
|---|---|---|
| **A (chosen)** | Same page and form; JavaScript shows one section at a time | Reuses all save/validation/draft logic; refresh still loses unsaved work (as today) |
| B | One URL per step, saved between steps | Survives refresh, but rebuilds draft saving, import token, revision checks — large risk for the same look |
| C | Collapse sections into fold-outs | Smallest change, but still one long stacked page |

Picked A in conversation.

## Design

**Step order** (Subjects moves before the Map, because the map is built from the subjects):

| # | Manual / Edit | Import |
|---|---|---|
| 1 | Curriculum details | Program and document (upload + Extract) |
| 2 | Program components | Program components |
| 3 | Subjects | Review subjects |
| 4 | Curriculum map | Curriculum map |
| 5 | Review and submit | Review and submit |

Section headings are renumbered to match (`curriculum-map.blade.php` heading becomes "4.").

**Step bar:** the existing `.entry-steps` strip becomes the step bar. Each step is a button; the current one has
`aria-current="step"`. Steps 2–5 are disabled until step 1 is satisfied — college and program chosen
(existing selection lock) for Manual; the PDF extracted for Import. After that, any step can be opened in any order.

**Bottom bar on every step:** `Save unfinished draft` on the left; `Back` and `Next` on the right.
Step 1 has no Back. Step 5 keeps the review checkbox and replaces Next with the existing submit button
(`Save reviewed proposal` / `Save draft proposal`). Import step 1 keeps `Extract Program of Study`; a successful
extraction moves to step 2. Only one `Save unfinished draft` button handler exists today
(`[data-save-working-draft]`); every step's button uses it.

**Changing steps:** hide the other sections, move focus to the new step's heading, scroll to the top of the step.
Live previews refresh when their step is shown.

**Errors:** when a save is rejected, or the existing client checks (`validateAllUnitFields`,
`validateAllCourseCodes`, `locate-course-error`) reveal a field, the stepper first switches to the step that
contains that field. Server error keys map to steps: `title`, `effectiveYear`, `sourceReference`, `program`,
`major`, `pdf`, page fields → 1; program outcomes/objectives → 2; `rows.*` → 3; `curriculumMap.*` → 4;
`reviewed` → 5. The first step with an error is shown.

**Remembering the step:** Edit/Import unfinished saves reload the page; the current step is kept in
`sessionStorage` (per page path, wrapped in try/catch) and restored on load, falling back to step 1.

**Without JavaScript:** sections stay visible as today; the stepper only hides them once it starts.

## Build notes

- New module `public/js/entry/stepper.js`, started from `entry-page.js`; exposes `show(step)` and `showFor(element)`.
- Sections get `data-step="n"`; step-1 gating reads the existing `selectionLockMessage()` / extraction state.
- CSS in `resources/css/app.css` using existing tokens; targets ≥ 44px; works at phone width.
- Update `docs/curriculum-module.md` and `docs/design-reference.md`.
- Feature test: the entry pages render the step bar and `data-step` sections in the new order.

## Left to the builder

Exact button wording beyond what's above, step-bar visuals at phone width (e.g. numbers only), and transition styling
(none or subtle; respect reduced motion).
