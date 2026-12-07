# Effective year: type the starting year (design)

Date: 2026-12-07. Size: small change.

## Why

The Effective year dropdown (since Dec 2) lists only 2024-2025 up to two years past the current year. A curriculum
that took effect in any other school year, such as an older one from 2018-2019, cannot be entered: the list has no
such option and the server refuses it. The user wants any school year to be possible, with no lower or upper limit.

## Goals, non-goals, anti-goals

- Goal: any school year can be entered on both entry forms (Manual entry and PDF import), in one typed entry.
- Goal: the second year fills itself in; blank still means "Not confirmed".
- Non-goal: a calendar or year grid. Non-goal: changing the catalog's Effective year filter (it already lists the
  years that are saved). Non-goal: changing saved data.
- Anti-goal: saving a malformed year, such as `2018`, `2018-2021` or `2019-2018`.

## Approaches

1. Calendar-style year grid (12 school years per page, arrows to page). Rejected: a custom widget with keyboard and
   screen-reader work, and a year far back takes several clicks.
2. **Type the starting year; the second year fills itself in. Picked by the user.**
3. Both: a typed box plus a calendar button. Not picked: the most work, and the grid adds little once typing works.

## Decided by the user

- Approach 2.
- No limit on which school years are allowed.

## Design (my calls, open to correction)

What the user sees, on both forms:

```
Effective year (optional)
[ 2018 ] – 2019
Type the first year, e.g. 2024. Leave blank if not confirmed. (existing help sentence stays)
```

- The box takes four digits (`inputmode="numeric"`, `maxlength="4"`). The `– 2019` text updates as they type and
  shows nothing while the box is blank or not yet four digits.
- The saved value keeps its current format, `2018-2019`. A hidden `effectiveYear` field carries that full value,
  so the save code, drafts and revisions send the same field as today. The visible box has no name.
- Reopening a draft or editing a saved curriculum fills the box with the saved first year.
- Server rule (`Validation/EffectiveYear::rules()`, used by every save: manual, import, drafts, revisions and
  publishing): blank, or `YYYY-YYYY` where both are four digits and the second is the first plus one. The list
  (`options()`) and the `$effectiveYearOptions` view data are removed.
- Error message: "Enter the school year's first year as four digits, e.g. 2024." A save error on the year focuses
  the visible box, not the hidden field.
- The field's markup moves into one shared partial used by both forms; the small script lives in a new ES module in
  `public/js/entry/`.

## Left to the builder

- Exact markup and classes, matching the other fields.
- Tests: rewrite `EffectiveYearDropdownTest` for the new rule and field (`2018-2019` and `1998-1999` accepted;
  `2018`, `2018-2021`, `2019-2018`, `18-19` refused on every save path); a JS unit test for the first-year →
  school-year helper.
- Docs: the Effective year paragraph in `docs/curriculum-module.md` and the row in `MD/Codebase_Explained.md`.

## Revision (Dec 7, after the first build): two boxes

The user found the self-filling second year unintuitive and asked for a second box instead, with these rules
(their words: "don't do same year", "make sure the dates don't descend", "only years are inputted"):

- `[ first year ] – [ second year ]`, both typed. Each box keeps digits only, four at most. Placeholders read
  `e.g. 2024` / `e.g. 2025` so an empty box does not look filled. No `maxlength`, so a paste is cleaned before it is
  cut; pasting text with two years (`SY 2018-2019`) fills both boxes.
- Valid: blank, or two four-digit years where the second is later than the first. `2024-2026` is allowed;
  `2024-2024` and `2027-2026` are refused with "The second year must be later than the first, e.g. 2024 and 2025."
  (also shown while typing once both years are complete). A blank box or a short year is refused on save with
  "Enter both years as four digits, e.g. 2024 and 2025." The saved format (`2024-2025`) is unchanged.
- This replaces "the second year fills itself in" and the old error message above.
