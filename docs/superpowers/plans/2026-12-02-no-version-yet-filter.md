# "No version yet" Versions choice Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add "No version yet (on approval)" to the catalog's Versions dropdown, listing only open proposals.

**Architecture:** A new `scope` value `proposals`, handled next to `latest` and `active` in
`CatalogExplorer::matchingSubjects()`. Subject lines learn `is_proposal` from their curriculum in
`decorateSubjects()`, the same way they learn `is_active`.

**Tech Stack:** Laravel 10, Blade, PHPUnit feature tests.

**Spec:** `docs/superpowers/specs/2026-12-02-no-version-yet-filter-design.md`

## Global Constraints

- Scope value: `proposals`. Option label: `No version yet (on approval)`.
- Footer note: `Curricula without a version yet; each gets one when OLOI approves it.`
- Matches `is_proposal === true` only, whatever the approval status. Legacy records with `version` null and no
  `is_proposal` are not included (their Version column says "Not mapped", not "On approval").
- The option is shown only when the user `canAny(['curricula.view-all', 'curricula.view-assigned', 'curricula.revise-approved'])`
  (the same check the Status dropdown uses for non-Approved statuses).
- Default Versions choice is unchanged (`latest`, or `all` on the Subjects tab and for admins).
- Run tests with `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`.
- No commit unless the developer asks (CLAUDE.md).

## Review Focus

1. Combined with Status = For Approval: only submitted proposals are listed (test 2).
2. A legacy unversioned non-proposal record is not listed (test 1 includes one).
3. Subjects tab with `scope=proposals`: only proposal subject lines (test 3).
4. Approved-only viewer: no option in the dropdown (test 5); `SavedCurricula` already hides proposals from them.
5. An unknown scope value still falls back to the default (existing validator behaviour; unchanged).

---

### Task 1: The Versions choice

**Files:**
- Create: `tests/Feature/NoVersionYetFilterTest.php`
- Modify: `app/Services/Curriculum/Catalog/CatalogExplorer.php` (`decorateSubjects()` ~line 72, `matchingSubjects()` ~line 159)
- Modify: `app/Services/Curriculum/Validation/CatalogQueryValidator.php:79`
- Modify: `resources/views/curriculum/shared/catalog/filters.blade.php:132-136`
- Modify: `resources/views/curriculum/shared/catalog/curricula.blade.php:383` (footer note)
- Modify: `docs/curriculum-module.md:303` and `:423` (filter descriptions)

**Interfaces:**
- Produces: subject lines carry `is_proposal` (bool); `$filters['scope'] === 'proposals'` keeps only lines with it true.

- [ ] **Step 1: Write the failing tests.** Mock `CatalogRepository::load` as `CurriculaTabPaginationTest` does, with
  four BSIT curricula, one subject each: `approved-v1` (approved, version 1), `legacy-unversioned` (draft, version
  null, no `is_proposal`), `proposal-draft` (draft, version null, `is_proposal` true), `proposal-submitted`
  (submitted, version null, `is_proposal` true). The default signed-in chair is assigned to every program.
  1. `test_no_version_yet_lists_only_proposals`: `GET /?scope=proposals` → `filteredCurricula` ids (sorted) ===
     `['proposal-draft', 'proposal-submitted']`; sees the footer note text.
  2. `test_it_combines_with_the_status_filter`: `GET /?scope=proposals&status=submitted` → ids === `['proposal-submitted']`.
  3. `test_the_subjects_tab_shows_only_proposal_subjects`: `GET /?view=catalog&scope=proposals` → every item in
     `subjects` has a `curriculum_id` in the two proposal ids, and there are 2 items.
  4. `test_the_choice_is_offered_to_chairs`: `GET /` → sees `No version yet (on approval)`.
  5. `test_approved_only_viewers_are_not_offered_the_choice`: a user with only `curricula.view-approved` →
     `GET /` does not see the label. (The mocked catalog skips `SavedCurricula`'s access check, so hiding the
     proposals themselves is left to the existing access tests.)
- [ ] **Step 2: Run** `artisan test --compact --filter=NoVersionYetFilterTest`. Expected: tests 1-4 FAIL
  (`proposals` rejected, so the list falls back to `latest`; label missing). Test 5 may already pass.
- [ ] **Step 3: Implement.** In `decorateSubjects()` add
  `$subject['is_proposal'] = (bool) ($curricula->get($subject['curriculum_id'])['is_proposal'] ?? false);`.
  In `matchingSubjects()` skip lines where scope is `proposals` and `! ($subject['is_proposal'] ?? false)`.
  Add `'proposals'` to the validator's `scope` rule. Add the option after "All versions", wrapped in the permission
  check above. Footer: `proposals` → the note from Global Constraints.
- [ ] **Step 4: Run the filter's tests.** Expected: 5 PASS.
- [ ] **Step 5: Update docs.** `docs/curriculum-module.md:303`: version filters include "No version yet (on approval)",
  which lists open proposals and combines with the status filter. `:423`: add one sentence that the module catalog
  also offers "No version yet (on approval)" (not part of the prepared adapter).
- [ ] **Step 6: Run the whole suite.** Expected: everything that passed before still passes.
