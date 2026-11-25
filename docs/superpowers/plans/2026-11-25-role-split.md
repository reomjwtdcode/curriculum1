# Role split Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the module's `ADMIN` / `OLOI` roles with Super Admin, OAD Admin, OLOI Approver and OLOI Viewer
(Department Chair unchanged), with downloads decided by a new `curricula.download` permission.

**Architecture:** Roles and permissions stay in `Roles.php` (Spatie roles, seeded by `CurriculumRoleSeeder`). A migration
renames the two stored role rows so existing users follow. Record rules stay in `AccessScope`; every remaining check
on a role *name* outside `AccessScope` becomes a permission check.

**Tech Stack:** Laravel 10, spatie/laravel-permission, Blade, native ES modules, PHPUnit, `node --test`.

**Spec:** `docs/superpowers/specs/2026-11-25-role-split-design.md`

## Global Constraints

- Stored role names, exactly: `Super Admin`, `OAD Admin`, `Department Chair`, `OLOI Approver`, `OLOI Viewer`.
- Constants: `Roles::SUPER_ADMIN`, `Roles::OAD_ADMIN`, `Roles::CHAIR`, `Roles::OLOI_APPROVER`, `Roles::OLOI_VIEWER`
  (`Roles::ADMIN` and `Roles::OLOI` are removed).
- Permissions per role: exactly the table in the spec ("Goals").
- Super Admin's "everything" is an explicit permission list; no `Gate::before`.
- Never run `cache:clear`; clear only Spatie's cache (`PermissionRegistrar::forgetCachedPermissions()`).
- Never run a migration, the seeder or the new command on the real database without the user's OK.
- PHP 8.4 via Herd: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`. PSR-12.
- No commits unless the user asks (CLAUDE.md overrides the commit steps of the skill).

## Review Focus

1. Code deployed before the migration runs: old-named users have no module role. Expected: the rollout order in MD/31
   says so; the migration itself is safe to run once the code is there (Task 1 test: rename keeps users).
2. Seeder run before the migration (empty `OAD Admin` already exists). Expected: migration merges instead of failing
   on the unique name (Task 1 test `test_rename_merges_into_a_role_the_seeder_already_made`).
3. OLOI Viewer opening a PDF by direct URL (old link, typed URL). Expected: 403 on all four PDF routes (Task 2 test).
4. The only Super Admin demoting themself. Expected: 422 "Ask another Super Admin to change your role." (Task 3 test).
5. A user holding a non-module role (another CAIS module) when Manage access or the command changes their module role.
   Expected: the other role is kept (Task 1 command test; existing AccessManager test keeps covering assign()).

---

### Task 1: Roles, rename migration, seeder, first-Super-Admin command

**Files:**
- Modify: `app/Services/Curriculum/Access/Roles.php`
- Create: `database/migrations/2026_11_25_000001_rename_curriculum_roles.php`
- Create: `app/Console/Commands/MakeCurriculumSuperAdmin.php`
- Modify: `tests/TestCase.php` (add the new migration to the role-fixture list, after the permission tables)
- Test: `tests/Feature/RoleSplitTest.php` (new), `tests/Unit/PermissionChecksTest.php`

**Interfaces:**
- Produces: the five constants; `Roles::PERMISSIONS` (spec table); `Roles::DESCRIPTIONS` (`array<string role, string>`,
  one sentence per role, used by Task 3); `curricula.download` in `allPermissions()`.
- Produces: artisan `curriculum:make-super-admin {email}` (exit 0 and "<name> is now Super Admin."; exit 1 and an error
  for an unknown email). Keeps the user's roles that are not module roles, removes their other module role, clears
  `curriculum_department_key` and their `ProgramAssignment` rows (as `AccessManager::assign()` does for non-chairs).

- [ ] **Step 1: Write failing tests** in `tests/Feature/RoleSplitTest.php`:
  - `test_each_role_has_exactly_its_permissions`: for each of the five roles, `Role::findByName($role)->permissions->pluck('name')->sort()->values()` equals the spec's list.
  - `test_rename_keeps_existing_users`: create roles `ADMIN`, `OLOI` (web guard) and users holding them, delete
    `OAD Admin` / `OLOI Approver` created by setUp's seeder (and their pivot rows), run the migration's `up()`; assert the
    users now `hasRole('OAD Admin')` / `hasRole('OLOI Approver')` and no role named `ADMIN` / `OLOI` remains. Then
    `down()` restores `ADMIN` / `OLOI`.
  - `test_rename_merges_into_a_role_the_seeder_already_made`: with setUp's seeded `OAD Admin` present, create `ADMIN`
    with one user, run `up()`; assert one `OAD Admin` row, the user holds it, `ADMIN` is gone.
  - `test_make_super_admin_command`: user with `OAD Admin` and a foreign role `Library Staff`; run
    `curriculum:make-super-admin user@example.test` → exit 0; roles are exactly `Library Staff` + `Super Admin`.
    Unknown email → exit 1.
  - In `PermissionChecksTest::test_all_permissions_lists_role_permissions_and_extras_once` add `assertContains('curricula.download', $all)`.
- [ ] **Step 2: Run** `artisan test --compact --filter "RoleSplitTest|PermissionChecksTest"`. Expected: FAIL.
- [ ] **Step 3: Implement** `Roles.php`, the migration (DB facade on the default connection, `config('permission.table_names')`
  for table names; merge = move `model_has_roles` / `role_has_permissions` rows to the target id, skipping duplicates,
  then delete the old row; `forgetCachedPermissions()` at the end; `down()` renames back the same way), the command.
- [ ] **Step 4: Replace `Roles::ADMIN` / `Roles::OLOI` and the strings `'ADMIN'` / `'OLOI'`** in app, seeders, views
  and tests: OLOI → `OLOI_APPROVER`; ADMIN → `OAD_ADMIN`, except tests of Manage access, version setting, deletion and
  setting a requested program's department, which use `SUPER_ADMIN`. `LocalCurriculumUserSeeder`: five sample users
  (`super-admin`, `admin` = OAD Admin, `chair`, `oloi` = OLOI Approver, `oloi-viewer`).
- [ ] **Step 5: Run** the full suite. Expected: PASS except tests whose expectations Task 2 changes (OLOI downloads,
  scope labels); note them for Task 2.

### Task 2: Record rules, downloads, change log PDF, permission checks instead of role names

**Files:**
- Modify: `app/Services/Curriculum/Access/AccessScope.php`, `app/Policies/CurriculumPolicy.php`,
  `app/Providers/AppServiceProvider.php`, `app/Services/Curriculum/ChangeLog/ChangeLogSheet.php`,
  `app/Services/Curriculum/Export/ChangeLogPdf.php`, `resources/views/curriculum/shared/change-log/index.blade.php`,
  `app/Factories/Curriculum/CatalogPageFactory.php`, `resources/views/curriculum/shared/catalog/comparison.blade.php`,
  `resources/views/components/curriculum/workspace.blade.php`
- Test: `tests/Feature/RoleSplitTest.php`, plus the existing download / scope-label tests Task 1 flagged

**Interfaces:**
- Consumes: Task 1 constants and permissions.
- Produces: `AccessScope::canDownloadChangeLog(?User, CurriculumRecord|array): bool`; policy ability `downloadChangeLog`;
  Gate `download-change-log`; `ChangeLogSheet::for(string $id, string $ability = 'viewChangeLog'): array` now also
  returns `'canDownload' => bool`.

- [ ] **Step 1: Write failing tests** in `RoleSplitTest`:
  - `test_oloi_viewer_cannot_download_anything`: approved record → 403 on `/download`, `/download/oad-checklist`,
    `/change-log/download`; Waiting-for-CHED record → 403 on `/download/ched-submission`; `/change-log` → 200 without
    "Download change log (PDF)".
  - `test_oloi_approver_downloads_final_version_and_oad_checklist`: 200 on both for an approved record.
  - `test_super_admin_does_everything_but_chair_work`: Super Admin can open `/curricula/approvals`, approve a submitted
    record (`approve-oloi`), save OAD details on an approved record, download all PDFs; `/curricula/create` → 403;
    `AccessScope::canEdit()` false on a draft.
  - Scope labels: `Super Admin · All departments`, `OAD Admin · All departments`, `OLOI Approver · All departments`,
    `OLOI Viewer · All departments` (update `WorkspaceScopeLabelTest::test_admin_and_oloi_see_all_departments`).
  - Update existing tests that assert OLOI cannot download the Final Version / OAD Checklist
    (`CurriculumDownloadTest`, `OadChecklistPdfTest`, `PdfLoadsOneSeriesTest`, `OadDetailsTest` OAD-status lines) to
    the new rule: OLOI Approver can.
- [ ] **Step 2: Run** them. Expected: FAIL.
- [ ] **Step 3: Implement**:
  - `canDownload` / `canDownloadChedSubmission`: `$user?->can('curricula.download')` replaces `hasAnyRole`.
  - `canViewChangeLog`: `canView` and (`view-all`, or Chair with the program assigned).
  - `canDownloadChangeLog`: `canViewChangeLog && can('curricula.download')`.
  - `canEdit`: refuse `hasAnyRole([OAD_ADMIN, SUPER_ADMIN])`.
  - `scopeLabel`: for `view-all` users, the first module role among `[SUPER_ADMIN, OAD_ADMIN, OLOI_APPROVER, OLOI_VIEWER]`
    + " · All departments".
  - `ChangeLogPdf::make` calls `$this->sheet->for($id, 'downloadChangeLog')`; the change log page shows the download
    button only when `$canDownload`.
  - `CatalogPageFactory`: default `scope=all` for `hasAnyRole([OAD_ADMIN, SUPER_ADMIN])`.
  - `comparison.blade.php`: `@can('curricula.view-all')`.
  - Sidebar Program requests: `canAny(['curricula.create', 'curricula.approve', 'curricula.view-all', 'curricula.manage-access'])`.
- [ ] **Step 4: Run** the full suite. Expected: PASS.

### Task 3: Manage access page, self-protection, local role preview

**Files:**
- Modify: `app/Services/Curriculum/Access/AccessManager.php`, `resources/views/curriculum/admin/access/index.blade.php`,
  `public/js/access/access-page.js`, `app/Http/Controllers/Curriculum/Shared/LocalRolePreviewController.php`,
  `resources/views/curriculum/shared/access/role-preview.blade.php`
- Test: `tests/Feature/CurriculumAccessTest.php`, `tests/js/access.test.js`

**Interfaces:**
- Consumes: `Roles::DESCRIPTIONS`.

- [ ] **Step 1: Write failing tests**:
  - `test_only_super_admin_manages_access`: OAD Admin → 403 on `GET /curricula/access` and `PUT /curricula/access/{id}`;
    Super Admin → 200 and can give a user `OLOI Viewer`.
  - `test_super_admin_cannot_change_own_role`: PUT own id with `OAD Admin` → 422, message "Ask another Super Admin to
    change your role."
  - `test_access_page_lists_five_roles_with_descriptions`: page shows each role name and its `Roles::DESCRIPTIONS` text.
  - JS: the role help text comes from the selected option's `data-description`; `OLOI Viewer` hides department fields.
- [ ] **Step 2: Run** them. Expected: FAIL.
- [ ] **Step 3: Implement**: self-protection compares with `Roles::SUPER_ADMIN`; the role `<option>`s carry
  `data-description`; the help line and the Role guide panel render from `Roles::DESCRIPTIONS` (one source; the JS map
  of texts is removed); badge colours: Super Admin and OAD Admin yellow, Chair green, OLOI roles grey. Role preview
  accepts `super-admin`, `admin`, `chair`, `oloi`, `oloi-viewer` and lists them with the new names.
- [ ] **Step 4: Run** `artisan test --compact` and `node --test tests/js`. Expected: PASS.

### Task 4: Docs

**Files:**
- Create: `MD/31_Roles_and_Permissions.md` (the role table, If/Then rules, rollout order, first Super Admin)
- Modify: `MD/23_Approved_PDF_Downloads.md`, `MD/28_Approval_Stages.md`, `MD/Codebase_Explained.md` (roles section),
  `docs/curriculum-module.md`, `PRODUCT.md`, spec status line.

- [ ] **Step 1:** Write/update the docs to describe the new behaviour.
- [ ] **Step 2:** `grep -rn "Roles::ADMIN\|Roles::OLOI\b\|'ADMIN'\|'OLOI'"` over app, resources, public/js, tests,
  database: Expected: no matches.
