# Semester notes on drafts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Department Chairs can write semester notes (printed in the NOTE line of the Program of Study for CHED
submission) while a curriculum is Draft, not only while it is returned.

**Architecture:** Widen `AccessScope::canCommentOnSemesters` to Draft + Returned, copy notes from an older draft to
its new proposal in `RevisionService::save`, and say "note" instead of "comment" on the page, flash messages and
change log labels.

**Tech Stack:** Laravel 10, Blade, PHPUnit feature tests.

**Spec:** `docs/superpowers/specs/2026-11-24-draft-semester-notes-design.md`

## Global Constraints

- Record-level checks live only in `app/Services/Curriculum/Access/AccessScope.php` (CLAUDE.md).
- Code, routes, table and change log action names keep "comment"; only user-facing words change to "note".
- Status strings only through `ApprovalStatus` constants (`tests/Unit/NoHandTypedStatusesTest.php`).
- Test command: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`.
- No commit unless the user asks.

## Review Focus

- A Chair saves a note on a draft, then submits: the note locks (403) and still prints on the CHED version.
- An older draft (a publication, not a proposal) with a note is edited: the new proposal keeps the note, and the
  copy adds no change log line.
- OLOI and a Chair of another program still cannot write a note on a draft.
- OAD details are not copied from an older draft (unchanged rule).
- Older change log lines display as "Semester note …".

---

### Task 1: Allow notes on drafts and carry them to the proposal

**Files:**
- Modify: `app/Services/Curriculum/Access/AccessScope.php:259-265`
- Modify: `app/Services/Curriculum/Revision/RevisionService.php:169-175`
- Test: `tests/Feature/SemesterCommentsTest.php`

**Interfaces:** `canCommentOnSemesters(?User, CurriculumRecord|array): bool` keeps its signature.

- [ ] **Step 1: Change the main test.** In `test_the_chair_comments_while_returned_...` (rename to
  `test_the_chair_writes_notes_on_drafts_and_returned_curricula_and_they_stay_out_of_the_final_pdfs`): on the draft,
  the page shows `Add note`, `comment($id, 1, 1, 'Draft note.')` returns 303, OLOI and the other-program Chair get
  403 on the draft. After submit, `comment(...)` is 403. Rest of the flow unchanged.
- [ ] **Step 2: Add `test_notes_on_an_older_draft_move_to_its_proposal`.** `publishApproved`, `changeSavedRecord`
  to `ApprovalStatus::DRAFT`, comment 303, `saveCorrection` → new proposal id; that proposal has the note; one
  `SEMESTER_COMMENT` change log line.
- [ ] **Step 3: Run `--filter=SemesterCommentsTest`.** Expected: the new assertions fail with 403.
- [ ] **Step 4: Implement.** `canCommentOnSemesters`: `in_array($record->status, [ApprovalStatus::DRAFT,
  ApprovalStatus::RETURNED], true) && canEdit`. `RevisionService::save`: copy semester comments when the source is
  not a proposal and its status is Draft or Returned; OAD details copy stays Returned only.
- [ ] **Step 5: Run `--filter=SemesterCommentsTest`.** Expected: PASS.

### Task 2: Say "note" on the page

**Files:**
- Modify: `resources/views/curriculum/shared/catalog/partials/semester-comment.blade.php`
- Modify: `app/Http/Controllers/Curriculum/Shared/SemesterCommentController.php:24`
- Modify: `app/Services/Curriculum/ChangeLog/ChangeLog.php:65,123`
- Test: `tests/Feature/SemesterCommentsTest.php`, plus any test asserting "Semester comment" labels

- [ ] **Step 1: Update test strings.** `Add note`, `Edit note`, `Department Chair's note`, `Semester note saved.`,
  `Semester note removed.`, change log `Semester note added/changed/removed`.
- [ ] **Step 2: Run tests; expect failures on the wording.**
- [ ] **Step 3: Change the copy.** Partial label `Note on this semester (optional)`; help text: "Printed in this
  semester's NOTE line on the Program of Study for CHED submission. Not printed on the Final Version or the OAD
  Checklist. Save an empty note to remove it." Button `Save note`.
- [ ] **Step 4: Run the full suite.** Expected: all pass.

### Task 3: Docs

- [ ] `MD/30_Semester_Comments.md` (who/when, older curricula, wording), `MD/29_Change_Log.md:41`,
  `MD/Codebase_Explained.md:129`, docblocks that say "returned curriculum" in `SemesterComments.php`,
  `SemesterComment.php`, `SemesterCommentController.php`, `ChangeLog.php:46`, `AccessScope.php:259`, test class
  docblock.
