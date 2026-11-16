# Department and program relationships

## Confirmed reference, October 28, 2026

The user supplied a PHP file as a relationship reference, then authorized implementation. That file is not installed or executed. The module records its 44 base-program/department links in `database/imports/clsu-programs.json`: 33 primary links and 11 supporting links, covering 33 base programs and 37 linked departments across nine colleges.

Each college has a `program_departments` list containing stable `program_key`, `department_key`, and `role` values. This replaces the former empty per-entry `department_keys` placeholders. Relationships are validated within their college, with unique pairs, primary/supporting roles, and exactly one primary department per inventory base program. Major-specific entries and the optional no-major entry inherit their base program's links; this does not merge their curricula.

## Names and identities

All 46 original program entries, original names, keys, and majors remain intact. New display-name fields reconcile the supplied labels without re-keying saved records. Social Sciences displays as Social Science; Textile and Fashion Technology displays as Fashion and Textile Technology, retaining both majors. Department display labels use the supplied names. Global Studies is added.

Sports and Physical Education is a new local reference entry. The older Institute for Sports and Leisure Studies remains separate because historical equivalence has not been confirmed. The CLSU Laboratory for Teaching and Learning and CTMRD also remain, without invented links. Engineering Science came from the older inventory and was removed at the user's explicit request. The complete inventory now contains 40 department entries, 37 of which have confirmed program relationships. Engineering Science is no longer a valid access selection; any previously stored selection grants no linked programs and must be replaced by an administrator.

`ProgramManifest` exposes resolved departments and roles with each program. Original base-program names remain available for compatibility: local reference bootstrap matches the original course names, program requests reject both original and corrected names as duplicates, and PDF filename checks accept either spelling while still requiring the selected major. No supplied seeder is used.

## Module behavior

Curriculum details show primary and supporting departments in the overview. The curriculum-list department filter uses these program relationships, including supporting departments. The subject catalog continues to filter and group by actual subject department ownership; labels distinguish **Program department** from **Subject department**. Program affiliation does not assign subject ownership or grant users access. Existing program assignments and server authorization remain authoritative.

Saved source metadata is not rewritten. Current catalog program labels come from the reference; original names and history remain available in saved source records. Approved program requests outside this inventory remain unmapped until their relationships are supplied.

## Database boundary

No database migration or live database write is needed for this reference-backed implementation. The module's existing inventory is file-backed, and authoritative CAIS department IDs are still missing. A CAIS pivot table was discussed as an option; it is not added speculatively. Future database publication of these links requires explicit department/course ID mappings and the host relationship contract. Existing curriculum, subject, scheduling, college, course and major IDs are untouched.

## Verification

## Department Chair access follow-up

The user subsequently confirmed that Chair access must follow the selected department and include **both primary and supporting programs**. This supersedes the earlier unchanged-permissions statement above. Curriculum access now uses College → Department → linked programs/majors. Laravel validates college/department membership and derives assignments server-side; posted program lists cannot expand access. Department-based permission checks resolve current manifest links, including no-major base choices, without giving access to unrelated programs or unmapped approved program requests merely because they share a college.

The additive migration `2026_10_28_000001_add_curriculum_department_to_users.php` stores a nullable `users.curriculum_department_key` in the module authentication database. This is a local manifest key, not a CAIS ID or a foreign key to an invented department table. It is written by the authorized access manager alongside role/program updates in one transaction. It is deliberately not mass assignable. Role changes clear the department selection. Departments without links can be selected but grant no program access.

**One access rule (November 16, 2026, cleanup Step 4).** `AccessScope::assigned()` decides whether a chair is assigned
to a program, and `AccessScope::programKeys()` lists all of them using the same rule. The catalog, the Approval Status
list (`ApprovalListService`) and program-request college scope (`ProgramRequestService::colleges()`) all use it.
For a department chair the rule reads the department's programs **live** from the inventory, so a program added to the
department later appears everywhere at once. The `curriculum_program_assignments` rows written at assignment time
are only a snapshot for the admin access page for department chairs; chairs without a department still use those
rows as their explicit program list. Programs added through program requests belong to a college, not a department,
so department chairs do not get them yet (open question in `MD/27_Cleanup_Plan.md`).

The migration was applied to the local `curriculum_access` SQLite connection. Existing accounts are not assigned a guessed department: their previous program access remains until an administrator selects a department and saves. The page explicitly identifies that transition. New saves replace previous assignments, retain unrelated module roles, and preserve the administrator self-demotion guard. No CAIS academic tables are changed. On another installation, run the migration against its configured curriculum authentication connection before deploying this code.

Verification of this follow-up: the full PHP suite passed 136 tests, with 2 skipped (2,973 assertions); the access-form JavaScript regression passed. Coverage includes both roles, major/base access, cross-college rejection, replacement of previous access, unrelated-program rejection, role switching, and an unmapped department granting zero programs.

## Relationship verification

Regression coverage checks link counts, shared program roles, major identity preservation, retained departments, invalid/cross-college/duplicate links, missing or multiple primary departments, program versus subject filtering, rendered relationships, and filename compatibility. See `ProgramDepartmentTest`, `CurriculumExplorerTest`, and `LocalReferenceSeederTest`.

The full PHP suite passed 136 tests with 2 external-fixture tests skipped (2,961 assertions), using PHP 8.4. PHP formatting, Blade compilation and production CSS build passed. No live seeding or migration was run. Browser visual verification remains outstanding.
