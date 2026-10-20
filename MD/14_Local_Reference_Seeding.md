# Local CAIS Reference Seeding

Bootstrap the user's supplied inventory without treating local IDs as host CAIS IDs.

## Files Used (Source of Truth)

- `database/imports/clsu-programs.json`: unchanged original inventory and explicit specialization grouping.
- `config/curriculum_reference.php`: writable connection, required course status and per-base-program type values.
- `app/Services/Curriculum/Reference/LocalReferenceSeeder.php`: validation, exact scoped matching, inserts and mapping export.
- `database/seeders/LocalCaisReferenceSeeder.php`: explicitly invoked Laravel seeder.
- `tests/Feature/LocalReferenceSeederTest.php`: isolated SQLite regression checks.

## Current status

Update after user confirmation: temporary local values are authorized. New programs use `course_type = LOCAL_ONLY` and `course_status = 0`; neither is a confirmed host CAIS convention. The seeder has now run successfully against local `admissions`: **9 colleges, 31 base programs, 18 majors and 43 entry mappings**. A second run retained those counts without duplicates. Curricula, versions, subjects and schedules remain unchanged. The generated map is at `storage/app/imports/local-reference-mappings.json`.

**Follow-up reminder:** ask the user again for actual `course_type` and `course_status` meanings at the next integration review, and always before enabling host publication/deployment. No timed reminder has been scheduled. When confirmed, explicitly migrate the local placeholder fields; rerunning this seeder intentionally preserves existing values.

The paragraph below records the earlier pre-authorization state.

The local connection was restored in the preceding investigation. The inspected admissions reference tables were empty. The user authorized creating local records and adjusting mappings later. The seeder is implemented but has **not been run against admissions**: the required `tbl_course.course_type` and `course_status` values remain unconfirmed. No status/type codes are inferred. The old CAIS frontend dump contains an older, different program list and is not imported as the user's inventory.

## Conditions (If / Then)

- If status or any base-program type is missing, fail before inserting anything.
- If running outside local/testing, reject the operation.
- If an exact college description or college-scoped base-program description already exists, reuse its ID and preserve all its values.
- If multiple matches exist, stop for reconciliation. Do not silently select the first.
- If a major already exists under the mapped course with the exact name, reuse it.
- If adding a college, allocate a local ID above the existing maximum because the legacy column is not auto-increment. Program and major IDs use database auto-increment.
- If rerun after partial completion, reuse completed rows. `tbl_major` is MyISAM, so cross-table rollback cannot be promised. A MySQL advisory lock serializes this seeder; unrelated CAIS writers do not participate in that lock, so run only on the local development target without concurrent reference editing.
- If names change later, review mappings first: matching is by exact names, not fuzzy aliases. This is a bootstrap tool, not a rename/migration tool.

Both name and description columns receive the supplied full name; no official abbreviations are fabricated. Program names are validated against the 100-character legacy limit. `course_variant` and major `status` use existing schema defaults. These defaults are not a claim about host activation semantics.

## Sequence

1. Set the explicit `course_status` and `course_types` policy in `config/curriculum_reference.php`. Types are keyed by `base_program_id` from `ProgramManifest::reference()`.
2. Verify `cais_migrations` points to the intended local admissions copy. The ordinary `cais` connection remains read-only.
3. Run `php artisan db:seed --class=LocalCaisReferenceSeeder`.
4. Inspect `storage/app/imports/local-reference-mappings.json`: nine college keys and all 43 original program-entry keys mapped to generated course/major IDs, labelled `local-only` and scoped to the database name.
5. Review and explicitly transfer approved mappings into publication configuration. The mapping export is not automatically trusted by publication and does not enable database writes or activation.

The seeder is not called by `DatabaseSeeder`, to prevent accidental bootstrap during unrelated seeding. Departments remain in the original manifest; this step inserts the three reference tables needed for program/major mapping only. It does not fabricate department ownership, curricula, subjects or schedules.

## Verification

Three tests passed with 26 assertions: 9 colleges, 31 base programs, all 43 entry mappings, correct major membership, retry-stable IDs, preserved existing status, rejected ambiguous programs and no inserts without required policy. Tests use separate in-memory tables and isolated test mapping output. PSR-12 checks passed. MySQL execution remains pending policy values.

## Remaining integration

After seeding and review, continue the ordered workflow: migration testing on a local copy, writable publication connection, browser save/read/removal integration, then migration of existing reviewed records. Saved JSON/PDFs and host scheduling references remain unchanged.
