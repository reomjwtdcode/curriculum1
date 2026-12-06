# Admin curriculum management

What the admins can do with curricula: see everything, set or reset version numbers, delete curricula, reset approval to Draft, delete remarks, and manage access.

**Since Nov 25, 2026 this is split** (`MD/31_Roles_and_Permissions.md`): the **OAD Admin** resets approval to Draft and
deletes remarks; setting or resetting version numbers, deleting curricula and managing access belong to the **Super
Admin**, who can also do everything the OAD Admin can. Where this page says "Admin", read it with that split.

## Files Used (Source of Truth)

- Roles and access
  - `app/Services/Curriculum/Access/Roles.php` (`Roles::PERMISSIONS`), `database/seeders/CurriculumRoleSeeder.php`
  - `app/Services/Curriculum/Access/AccessScope.php` (`canEdit()` rejects Admin)
- Version numbers
  - `PUT /curricula/{curriculum}/version`: `app/Http/Controllers/Curriculum/SuperAdmin/VersionController.php`, `app/Http/Requests/Curriculum/VersionRequest.php`, `app/Data/Curriculum/VersionChange.php`, `app/Services/Curriculum/Revision/VersionService.php`
  - `resources/views/curriculum/shared/catalog/partials/version-controls.blade.php`
- Deletion
  - `DELETE /curricula/{curriculum}`: `app/Http/Controllers/Curriculum/SuperAdmin/RemovalController.php`, `app/Http/Requests/Curriculum/RemovalRequest.php`, `app/Services/Curriculum/Revision/RemovalService.php`
  - `resources/views/curriculum/shared/catalog/partials/remove-button.blade.php`
- Reset to Draft and remarks
  - `POST /curricula/{curriculum}/review-management`: `app/Http/Controllers/Curriculum/OadAdmin/ReviewManagementController.php`, `app/Http/Requests/Curriculum/ReviewManagementRequest.php`, `app/Data/Curriculum/ReviewChange.php`, `app/Services/Curriculum/Approval/ReviewManagement.php`
  - `resources/views/components/curriculum-remarks.blade.php`
- Tests
  - `tests/Feature/CurriculumPublicationTest.php`, `CurriculumRemovalTest.php`, `CurriculumAccessTest.php`

## Key Concepts

- **Direction (Nov 16, 2026):** Admin sees all curricula and statuses, sets/resets version numbers, deletes curricula, manages remarks/status, and keeps access management. Admin **does not** edit curriculum content, create revisions, or use the draft workspace. Department Chair and OLOI permissions are unchanged; no CAIS role mapping is inferred.
- **Permissions (since Nov 25, 2026, `MD/31_Roles_and_Permissions.md`):** the OAD Admin has `curricula.view-all`, `curricula.manage-review`, `curricula.manage-oad-details` and `curricula.download`; the Super Admin has those plus `curricula.manage-version`, `curricula.remove`, `curricula.manage-access`, `curricula.approve` and `curricula.return`. Before Nov 25 a single Admin role had `view-all`, `manage-version`, `remove`, `manage-review`, `manage-access` and `manage-oad-details` (the last added Nov 17, 2026, for the OAD Checklist; see `MD/23_Approved_PDF_Downloads.md`). Until the seeder runs, pages still open but Admin does not see the OAD details form. After changing roles, run `php artisan db:seed --class=CurriculumRoleSeeder` to update existing roles and clear cached permissions (applied locally on Nov 16, 2026).
- All three actions use a coarse route guard plus the service's own checks, CSRF-protected forms (with native method spoofing), the shared JSON response for `fetch()` callers, and the program lock for database changes.

## Conditions (If / Then)

### Catalog view

- If Admin opens the catalog:
  - Then it starts on All versions with all statuses. Removed records and replaced legacy drafts stay archived. Open proposals are visible but have no official version until approved; incomplete working drafts stay in their owner's workspace.
- The filter panel shows College → Program department → Program, then Status, Effective year, Versions and Sort, with no "More filters" disclosure; mobile keeps the same order. Subject browsing keeps its separate Subject department meaning.

### Students without a major (Super Admin, since Dec 6, 2026)

- CAIS picks the newest usable curriculum per program **and major** (`docs/curriculum-erd.md`, "Picking a
  student's curriculum"). In programs whose students choose a major later (Biology, BS Math), first- and
  second-year students have no major yet.
- If the Super Admin opens **Students without a major** (sidebar; `curricula.manage-version`):
  - Then the page lists each program whose curricula (publications not removed, open proposals) cover two or more
    majors, with a choice of those majors or "None: students without a major get no curriculum", and a line saying
    what such students get today (for example "Zoology, Version 1", or "Nothing usable yet").
  - Then a program with a saved choice stays on the list even after its curricula drop below two majors, and the
    saved major stays selected, marked "(no curriculum now)" when it has no live curriculum, so the choice can
    always be seen and cleared with "None".
- If the Super Admin saves a major:
  - Then it must belong to that program and have a curriculum, or the page says "Choose one of this program's
    majors." and nothing is saved. A program not on the list gives "This program has no curricula for more than one
    major."
  - Then `curriculum_undecided_majors` holds that major for the program, with the Super Admin's user ID. Choosing
    "None" deletes the row.
- Code: `UndecidedMajorController`, `UndecidedMajors`, `EffectiveCurricula` (the rule), route names
  `curricula.undecided-majors` and `curricula.undecided-majors.update`.

### Set or reset a version number

- If Admin sets a number:
  - Then it must be an integer from 1 to 2147483647 and match the expected current number (a stale form is rejected).
- If Admin resets:
  - Then the selected record becomes V1. History is not deleted and nothing is activated.
- If another non-deleted record in the same series already has that number:
  - Then a validation error. Independent series may share numbers.
- If the series has an open proposal:
  - Then renumbering is refused until the proposal finishes review or is deleted (this protects the proposal's base-version check).
- If it succeeds:
  - Then the record's version and `curriculum_versions.version_number` change in one transaction, and `version_history` in the record gains the actor, time and before/after numbers. Approval status, source, curriculum ID, subjects and scheduling references are unchanged. The publication hash stays the original source fingerprint.
- If earlier versions were deleted:
  - Then their numbers are free again: a remaining V3 can be reset to V1, and the next approval follows the reset number. Archived records keep their original numbers.

### Delete a curriculum

- If Admin opens **Delete curriculum**:
  - Then a confirmation offers this version only or the whole series; proposals are labelled.
- If confirmed:
  - Then the records are archived with `removed_at`, their publication mappings are deactivated, and a deleted proposal frees its open-series slot. Deleting the whole series includes open proposals. Selections across different series are rejected.
  - Then subjects, scheduling references and source PDFs are kept.
  - Then the user returns to the same catalog filters, sort and page (only allowlisted filter keys; the server builds the URL, never a caller-supplied redirect). Detail/history/comparison selections are dropped so the deleted record doesn't reopen.
- If the removal fails for an HTML form:
  - Then the catalog shows the error (`curriculum-error`) with the same filters.
- If deletion is disabled (`curriculum.temporary_removal_enabled`):
  - Then 403.
- A deleted proposal cannot be restaged or saved by an editor request still in flight; approval rechecks removal under the same program lock.
- The delete route is outside the entry/import route group because Admin has no entry permission.

### Reset to Draft (confirmed: "remove approval/status" means Reset to Draft)

- If Admin resets an approved, submitted or returned record:
  - Then its content and version number stay; `tbl_curriculum.approved_date` is cleared and the version mapping is deactivated (publications).
  - Then proposals stay unversioned and editable by their permitted preparers. Remarks stay until deleted separately.
  - Then approved PDF downloads stop until it is approved again. Other versions are unaffected.
  - Then `approval_reset_at` marks a previously approved publication, so it stays visible even when a descendant is approved and its number stays reserved for future numbering.

### Delete a remark

- If Admin deletes a remark (its own confirmation checkbox):
  - Then it is removed from the record it came from — including an inherited remark on an earlier version — and disappears wherever that remark is shown. Legacy remarks without a history event are supported.
  - Then the decision status, reviewer and timestamps stay. `review_management_history` records the action, actor, time and remark key, without copying the deleted text.
  - Then the user returns to the same catalog filters and selected curriculum.

## Sequences (Typical Flow)

1. Admin opens a curriculum from the catalog.
2. **Set or reset version number**, **Delete curriculum**, or under *Review and approval* **Reset to Draft** / **Delete remark** — each with a confirmation.
3. The service checks permission, locks the program, rechecks the current state (stale forms are rejected), applies the change, and returns to the same catalog view with a success or error message.
4. Separately (Super Admin): **Students without a major** → pick the major per program → Save → the page shows what
   undecided students now get.
