# Status visibility by role Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** OAD Admin sees only Waiting for CHED and Approved curricula; OLOI Approver and Viewer see everything but
Draft; OAD Admin loses review management.

**Architecture:** A status list per role in `Roles`, applied by `AccessScope::canView` (the view-all branch) so every
record check follows; lists, filters, status cards, OLOI's queue and the change log use the same list.

**Tech Stack:** Laravel 10, Blade, Spatie permissions, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-10-status-visibility-by-role-design.md`

## Global Constraints
- Tests: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`; PSR-12 (`vendor/bin/pint --test`).
- Statuses only through `ApprovalStatus` constants (`tests/Unit/NoHandTypedStatusesTest.php`).
- Record-level checks only in `AccessScope`; permission names only in `Roles` (`tests/Unit/PermissionChecksTest.php`).
- Super Admin and Department Chairs see exactly what they see today.
- Commit only when the developer asks.

## Review Focus
- OAD Admin following a direct link to a hidden curriculum (catalog `?curriculum=`, change log, downloads): not shown / 403.
- OLOI's queue with `?status=draft`: refused with a validation error, no draft rows.
- Compare for OAD Admin: hidden curricula not offered (options come from the filtered catalog).
- OAD Admin at Waiting for CHED: still sees and saves the BOR box.
- An approved curriculum the Admin resets to Draft: OLOI can no longer open it or its change log.

---

### Task 1: The rule (Roles + AccessScope)

**Files:**
- Modify: `app/Services/Curriculum/Access/Roles.php`, `app/Services/Curriculum/Access/AccessScope.php`
- Test: `tests/Feature/StatusVisibilityTest.php` (new)

**Interfaces:**
- Produces: `Roles::VISIBLE_STATUSES` (`array<string role, list<string status>>`: Super Admin → all five; OAD Admin →
  APPROVED, AWAITING_CHED; OLOI Approver and OLOI Viewer → APPROVED, AWAITING_CHED, SUBMITTED, RETURNED).
- Produces: `AccessScope::visibleStatuses(?User $user): array` — union over the user's listed roles, in
  `ApprovalStatus::LABELS` order; every status when the user has none of the listed roles (Chairs); `[]` for null.

- [ ] Test `test_each_office_role_opens_only_its_statuses`: one record per status (approved via `publishApproved`, the
  rest via `submittableDraft` + `changeSavedRecord`); for each role assert `canView` true exactly for its list;
  the default Chair still sees all five.
- [ ] Test `test_hidden_curricula_stay_hidden_behind_direct_links`: OAD Admin on a draft: `/?curriculum=` page does not
  show it, `/change-log` 403; OAD Admin on Waiting for CHED still sees `/oad-details` form; OLOI Viewer on a record
  reset to Draft (`approval_reset_at` set) gets 403 on its change log.
- [ ] Run them: FAIL (office roles see every status today).
- [ ] Implement: in `canViewUsing`, the view-all branch returns true only when the status is in the user's visible
  list, otherwise falls through to the existing owner / view-approved / assigned checks. Compute the list once per
  `canView`, `viewChecker`, `compareChecker` and pass it in.
- [ ] Run them: PASS.

### Task 2: Lists, filters and OLOI's queue

**Files:**
- Modify: `app/Factories/Curriculum/CatalogPageFactory.php`, `resources/views/curriculum/shared/catalog/filters.blade.php`,
  `resources/views/curriculum/shared/catalog/index.blade.php`, `app/Services/Curriculum/Approval/ApprovalListService.php`,
  `resources/views/curriculum/shared/approval/index.blade.php` (and whatever passes its view data)
- Test: `tests/Feature/StatusVisibilityTest.php`

**Interfaces:**
- Consumes: `AccessScope::visibleStatuses()`. Views get it as `$visibleStatuses`.

- [ ] Test `test_catalog_lists_and_filters_only_visible_statuses`: OAD Admin on `/?scope=all` sees the approved and
  Waiting-for-CHED titles, not the others; filter offers no `value="draft"` / `value="submitted"` option; no
  "For Approval" status card. OLOI Viewer: no `value="draft"` option.
- [ ] Test `test_oloi_queue_never_lists_drafts`: OLOI Approver `GET /curricula/approvals?status=draft` has a `status`
  error; `?status=` (all) does not show the draft's title; no `value="draft"` option.
- [ ] Run them: FAIL.
- [ ] Implement: filter options and status cards skip statuses not in `$visibleStatuses`; `ApprovalListService`
  validates `status` against `visibleStatuses($user)` and keeps only rows (and related records) `viewChecker` allows.
- [ ] Run them: PASS.

### Task 3: Change log leaves out hidden versions

**Files:**
- Modify: `app/Services/Curriculum/ChangeLog/ChangeLog.php` (`forSeries(string $seriesId, array $hiddenRecordIds = [])`),
  `app/Services/Curriculum/ChangeLog/ChangeLogSheet.php`
- Test: `tests/Feature/StatusVisibilityTest.php`

- [ ] Test `test_change_log_leaves_out_a_hidden_newer_draft`: approved V1 + a saved draft revision of it
  (`saveCorrection`); OLOI Viewer on V1's change log sees V1's lines, not the revision's "Edits saved"; the Chair
  sees both.
- [ ] Run it: FAIL.
- [ ] Implement: `ChangeLogSheet::for` passes the record IDs of the series' records whose status the user cannot see;
  `forSeries` leaves those entries out. Records not found (removed, deleted) keep their lines.
- [ ] Run it: PASS.

### Task 4: OAD Admin loses review management

**Files:**
- Modify: `app/Services/Curriculum/Access/Roles.php` (PERMISSIONS, DESCRIPTIONS), `tests/Feature/RoleSplitTest.php`
- Test: `tests/Feature/StatusVisibilityTest.php`

- [ ] Test `test_oad_admin_cannot_manage_review`: OAD Admin `POST /curricula/{approved}/review-management` → 403; the
  approved page shows no reset / delete-remark controls. Update `RoleSplitTest` expected OAD permissions.
- [ ] Run it: FAIL.
- [ ] Implement: drop `curricula.manage-review` from OAD Admin; descriptions: OAD Admin "Views curricula approved by
  OLOI (Waiting for CHED and Approved), enters the BOR Resolution No. and form code, and downloads the PDFs.";
  OLOI roles "Views every curriculum except drafts, …"; Super Admin adds "manages review remarks".
- [ ] Run it: PASS.

### Task 5: Full suite, docs, seeder

- [ ] Full suite and pint on changed files; fix tests that relied on office roles seeing drafts or OAD review rights.
- [ ] Docs: `MD/31_Roles_and_Permissions.md`, `MD/28_Approval_Stages.md`, `MD/Codebase_Explained.md`, `MD/27_Cleanup_Plan.md`.
- [ ] Ask the developer before running `php artisan db:seed --class=CurriculumRoleSeeder` locally (and on the server).
