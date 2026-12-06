# Usable after OLOI and CHED approval Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A curriculum becomes usable in CAIS (`curriculum_versions.status = 1`) when OLOI records "Approved by OLOI, and Approved by CHED", and earlier approved versions stay usable.

**Architecture:** One line in `ApprovalService::transition()`'s approved branch sets the status for the approved record's CAIS curriculum, inside the existing transaction. `Publisher::publish()` keeps writing an inactive curriculum. Reset to Draft and Delete already set 0.

**Tech Stack:** Laravel 10, PHPUnit feature tests on the in-memory SQLite CAIS test database.

**Spec:** `docs/superpowers/specs/2026-12-06-usable-after-ched-approval-design.md`

## Global Constraints

- PHP 8.4: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact` (the `php` on PATH is 8.3).
- PSR-12 (Pint). Statuses only through `ApprovalStatus` constants (`tests/Unit/NoHandTypedStatusesTest.php`).
- Usable = `1`, not usable = `0`, on `curriculum_versions.status`. Only status `approved` sets `1`; `awaiting_ched` never does.
- Never change another version's status when one is approved.
- Commit only when the user asks (CLAUDE.md); no commit steps.
- No migrations; the local switch-on is a one-off script run with the user's OK already given.

## Review Focus

- Approving twice (double click, retry): the second is refused and the status stays 1. Covered by the existing second-approve assertion in `test_browser_manual_save_stages_a_proposal_until_oloi_approval`; extend it to check the status after the refusal.
- A failed final approval must not leave a usable curriculum behind: existing `test_unfinished_pdf_proposal_retains_source_and_failed_approval_rolls_back` covers the rollback; add `assertSame(0, CurriculumVersion::where('status', 1)->count())` after the failed approve.
- An older (legacy) publication approved without going through `publish()` must also become usable: Task 1 test 2.

---

### Task 1: Final approval makes the curriculum usable

**Files:**
- Modify: `app/Services/Curriculum/Approval/ApprovalService.php` (approved branch, ~lines 136-159)
- Test: `tests/Feature/CurriculumPublicationTest.php`

**Interfaces:**
- Consumes: `Publisher::publish(array $approvedRecord, bool $retainRemoved = false): int` (returns the CAIS curriculum ID); `CurriculumPublication::$curriculum_id`; `CurriculumVersion` model.
- Produces: no new public API.

- [ ] **Step 1: Write the failing tests** in `CurriculumPublicationTest`, using its helpers `submittedProposal()`, `userWithRole()`, `record()`, `fixture()`:
  - `test_ched_approval_makes_a_proposal_usable_and_waiting_for_ched_does_not()`: `submittedProposal()`; OLOI Approver posts `approve-oloi` → `assertSame(0, CurriculumVersion::count())`; posts `approve` with `ched_noted_on` `2026-11-20` → `assertSame(1, (int) CurriculumVersion::where('curriculum_id', CurriculumPublication::where('record_id', $id)->value('curriculum_id'))->value('status'))`.
  - `test_ched_approval_makes_an_older_publication_usable()`: `$id = $this->record('older-usable', ['approval_status' => 'draft'])`, `app(Publisher::class)->publish($this->fixture($id), retainRemoved: true)` → status 0; Chair submits (`/curricula/{id}/approval`, `submit`); OLOI `approve-oloi` → still 0; `approve` with the date → 1.
  - `test_approving_a_new_version_keeps_the_earlier_version_usable()`: approve the older publication as above (status 1); Chair opens `/curricula/{id}/edit` and posts `/curricula/{id}/revisions` (same body shape as `test_approving_a_legacy_draft_revision_replaces_its_catalog_entry_without_deleting_history`, changed title); submit; OLOI `approve` with the date → `assertSame([1, 1], CurriculumVersion::orderBy('id')->pluck('status')->map(fn ($s) => (int) $s)->all())`.
  - Change the two existing assertions that expect 0 after a final approval to expect 1: `test_explicit_revision_permission_proposals_…` (`value('status')` on `$official->curriculum_id`) and `test_browser_manual_save_stages_a_proposal_until_oloi_approval` (`CurriculumVersion::first()->status`); in the latter also assert the status is still 1 after the refused second approve.
  - In `test_unfinished_pdf_proposal_retains_source_and_failed_approval_rolls_back`, after the failed approve: `assertSame(0, CurriculumVersion::where('status', 1)->count())`.

- [ ] **Step 2: Run them and confirm they fail**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=CurriculumPublicationTest`
Expected: the new and changed status assertions FAIL (status 0); the rollback assertion already passes.

- [ ] **Step 3: Implement.** In `ApprovalService::transition()`, keep `publish()`'s return value as `$curriculumId` in the proposal branch; in the older-publication branch use `$publication->curriculum_id`; when `$next === ApprovalStatus::APPROVED` run `CurriculumVersion::where('curriculum_id', $curriculumId)->update(['status' => 1])`. Replace the comment "Approval does not set the effective/active status. That policy is unconfirmed." with one line: approved by OLOI and CHED = usable; earlier versions keep their status (Dec 6, 2026).

- [ ] **Step 4: Run the class, then the whole suite**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`
Expected: all pass (same 2 skips as before); `vendor/bin/pint --test` on the two changed files passes.

### Task 2: Switch on the approved local curricula and update the docs

**Files:**
- Script (scratchpad, not in the repo): sets `curriculum_versions.status = 1` for every not-removed `curriculum_publications` row with `status = approved`; prints before/after counts.
- Modify: `MD/28_Approval_Stages.md` (when a curriculum becomes usable), `MD/Codebase_Explained.md` (glossary "Active": "Not set by this app yet" → set at final approval), `docs/curriculum-module.md` (dated Dec 6 note superseding "approval does not activate" / "activation requires BOR/CHED"), `MD/27_Cleanup_Plan.md` (Dec 6 local data cleanup record).

- [ ] **Step 1: Dry-run the script** — Expected: 4 publications to switch on (BSA, BSMA, BS Entrep v2, BSIT v2), 0 usable before.
- [ ] **Step 2: Run it** — Expected: 4 usable after; the CAIS reader reports 4 active curricula.
- [ ] **Step 3: Update the four docs** with the rule, the date, and the cleanup counts (23 CAIS curricula / 1,185 subject rows / 13 withdrawn records / 46 change-log lines / 1 test program request / 11 PDFs / 50 JSON backups deleted; 5 earlier BSIT and Food Tech versions held back; backup in `storage/app/backups/2026-12-06-before-cleanup/`).
