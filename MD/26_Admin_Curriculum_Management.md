# Admin curriculum management

## November 16, 2026 direction

Admin views all catalog curricula and statuses, sets/resets version numbers, deletes curricula and retains access management. Admin no longer edits curriculum content, creates revisions, or uses the draft workspace. This supersedes earlier Admin revision instructions. Department Chair and OLOI permissions are unchanged; no CAIS role mapping is inferred.

`Roles::PERMISSIONS` grants Admin `curricula.view-all`, `curricula.manage-version`, `curricula.remove`, `curricula.manage-review` and `curricula.manage-access`. Run `php artisan db:seed --class=CurriculumRoleSeeder` when deploying to update existing roles and clear cached permissions. The seeder retains known legacy permission definitions but removes their Admin grants. `AccessScope::canEdit()` also explicitly rejects Admin. The local role seeder was applied on November 16.

## Catalog and version controls

Admin initially opens All versions with all statuses. Existing filters remain available. Removed records and replaced legacy drafts remain archived under the existing catalog rules. Open proposals are visible but have no official version until approval; incomplete working forms are still in their owner's workspace.

The shared catalog filter panel now presents College → Program department → Program first, followed by Status, Effective year, Versions and Sort. College remains visible at desktop widths instead of relying on the sidebar. All these filters are visible without a More filters disclosure; mobile preserves the same order. Subject browsing retains the separate Subject department meaning.

The curriculum detail contains **Set or reset version number**. Set accepts an integer from 1 through 2147483647; Reset sets the selected record to V1. `PUT /curricula/{curriculum}/version` uses a dedicated permission, validated `VersionRequest`, typed `VersionChange`, thin controller and `VersionService`. Browser forms use CSRF and native POST method spoofing; JSON clients receive the shared ModuleResponse.

The service locks the program and publication, checks the expected current number, rejects collisions with other non-deleted records within the same series, and updates both the snapshot and `curriculum_versions.version_number` transactionally. A series with an open proposal must finish review or delete the proposal before renumbering, preserving proposal base-version checks. Independent series may share numbers. Reset does not delete history or activate a curriculum. Approval status, source provenance, curriculum IDs, subjects and scheduling references are preserved. Changes append actor, time and before/after numbers to `source_record.version_history`. The publication hash remains the original source fingerprint for import retry identity. File catalog records use the existing per-record lock and atomic replacement; that storage mode has independent records rather than revision series.

## Deletion

Deletion returns to the same catalog filter selection, sort and page for both selected-version and whole-series actions. Native forms carry the rendered catalog state in `return_filters`, independently of the deletion scope. The server accepts only scalar allowlisted filter keys and builds the catalog route itself; no caller-supplied redirect URL is used. Detail/history/comparison record selections are omitted so the return page does not reopen deleted records. HTML failures handled by the removal controller also retain the filters, and JSON clients receive the same destination.

**Delete curriculum** opens the existing confirmation disclosure, with selected-version and whole-series actions. Proposals are labelled explicitly. The dedicated authenticated `curricula.remove` route is outside the entry/import group, because Admin no longer has entry permission. Entry/import routes retain their existing Gate boundary.

Deletion archives publications/proposals with `removed_at`, deactivates publication mappings, and releases a deleted proposal's open-series slot. All-version deletion includes open proposals. Cross-series selections are rejected. Stored subjects, scheduling references and source PDFs are retained. The existing `curriculum.temporary_removal_enabled` switch still controls availability. Deleted proposals cannot be restaged or saved by an in-flight editor request. Approval already rechecks removal under the same program lock.

## Verification

Feature coverage includes Admin visibility and edit denial, role-specific version/delete authorization, set/reset persistence, invalid/stale numbers, duplicate numbers, open-proposal conflicts, proposal deletion and whole-series archival, source preservation and unchanged scheduling references. Legacy revision-service regression tests now use explicitly granted test-only capabilities instead of claiming that Admin can revise.

Browser preview could not run because the browser access host was unavailable. No live curricula were renumbered or deleted during implementation.

The focused access/removal/publication suite passed 35 tests with 578 assertions. CSS production build, Blade compilation, Pint and whitespace checks passed. The full PHP suite reported 174 passed, 2 skipped and 1 failure: the existing curriculum-map PDF ordering assertion matches the document header's first `Program of Study` occurrence instead of the later checklist heading. PDF export code was not changed in this task.

## Version reset after deletion

Deleted versions no longer reserve version numbers. Admin can reset a remaining V3 to V1 after deleting earlier V1/V2 records. Archived snapshots, mappings and subject IDs are preserved; only the selected live record is renumbered. Future revision checks and approval numbering ignore deleted publications, so the next approved version follows the reset number. The original archived records retain their original version numbers. Active duplicate numbers still produce a validation error. Regression coverage exercises native form submission, the redirected catalog label, unchanged archives/subjects and the next approval receiving V2.

## Remarks and status management

The user confirmed that removing approval/status means **Reset to Draft**. Admin's curriculum detail has a confirmation disclosure under Review and approval, available for approved, submitted and returned records. It preserves curriculum content and the version number, clears `tbl_curriculum.approved_date` and deactivates the version mapping for publications. Proposals remain unversioned and editable by their existing permitted preparers. Admin gains no content editing or OLOI approval capability. Remarks remain until separately deleted.

Each displayed remark has its own Admin-only Delete remark disclosure and confirmation checkbox. Remarks retain their source record and original history index, so deleting an inherited remark updates the earlier record and removes it wherever that record's remark is displayed. Legacy remarks without a history event are supported. The matching current-remark alias is cleared; decision status, reviewer and timestamps remain. `review_management_history` records the action, actor, time and remark key without copying deleted text.

`POST /curricula/{curriculum}/review-management` is authenticated, permission-protected and throttled. `ReviewManagementRequest` validates the action, confirmation and snapshot token; `ReviewChange` carries typed values to `ReviewManagement`. The service serializes database changes with the existing program lock, rechecks removal/approval consumption and rejects stale forms. File mode uses the existing save lock and atomic replacement. Return URLs retain allowlisted catalog filters and the selected curriculum, including when deleting a remark from its ancestor.

Previously approved publications reset to Draft retain `approval_reset_at`, distinguishing them from never-approved legacy drafts. They remain visible even when a descendant is approved, and their numbered versions remain reserved for future revision/approval numbering. Approved PDF downloads cease immediately until the curriculum is approved again. Resetting one version does not change another version's status.

Verification: the focused publication, remarks and access suite passed 36 tests (617 assertions), covering permission denial, confirmation, stale requests, inherited/legacy remarks, Draft resets, retained versions/subjects, deactivation, download denial and removal guards. No live remarks or approvals were changed during implementation.
