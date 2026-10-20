# Revised Curriculum ERD Review

Review of the user's `admissions---Copy (3).svg` and requested latest-ID selection rule, October 12, 2026.

## Files Used (Source of Truth)

- User design: `C:/Users/NitroV/Downloads/admissions---Copy (3).svg`.
  - SHA-256: `c74e91d7f8260ae3338213509ba2f9abf163c061e2e0ced1cc4f1b660011bf3a`.
  - Reviewed table/field labels, connector endpoints, and crow's foot symbols from the SVG XML. No browser-rendered visual verification was performed.
- Supplied SQL: `C:/Users/NitroV/Downloads/admissions (2).sql`.
- Existing applied migration: `database/migrations/cais/2026_10_07_000001_add_curriculum_version_mapping.php`.
- Applied replacement: `database/migrations/cais/2026_10_12_000001_replace_effective_curricula_with_version_status.php`.
- Prepared reader: `app/Services/Curriculum/Catalog/CaisCatalogReader.php` and `config/curriculum.php`.
- Diagram reference/generator: `docs/curriculum-erd.md` and `scripts/docs/render-curriculum-erd.mjs`.
- Integration findings: `MD/03_CAIS_Database_Map.md`.
- Read-only local verification: `cais` schema column listings and aggregate counts on October 12.

## Requested change and implementation state

The user confirmed removing the separate effective-curriculum table, placing status on curriculum versions, and selecting the highest `tbl_curriculum.id` per program among status-1 mappings. Status `0` is inactive; inactive newest records are excluded in favor of the next eligible ID. With no eligible mapping, there is no effective curriculum. The current visual is [the module ERD](../docs/diagrams/curriculum-module-erd.html), with [SVG](../docs/diagrams/curriculum-module-erd.svg).

Local inspection before the change found:

| Table | Observed state |
| --- | --- |
| `tbl_curriculum` | No `status` column; zero rows. |
| `curriculum_versions` | No `status` column; zero rows. |
| `effective_curricula` | Still exists; zero rows. |

The user subsequently confirmed that status on `tbl_curriculum` in their SVG was a mistake. The October 12 follow-up migration now adds unsigned tiny-integer status (default `0`) to `curriculum_versions`, preserves any old explicit selections as status `1`, adds the program/status/curriculum index, and removes `effective_curricula`. It was applied to local `admissions`; the original migration history is retained. No source documents, imported manifests, subjects, schedules, or curriculum/version records were removed. New mappings default to inactive to avoid guessing eligibility.

The prepared reader selects the maximum curriculum ID among eligible mappings for each program, even if that curriculum has no subjects yet. It exposes version status independently from derived `is_active`, keeps inactive/history records available, and reports missing status schema instead of falling back to the old table. Database publication and host scheduling integration remain future work.

## Corrections to the supplied ERD

| Finding | Correction / reason |
| --- | --- |
| Status is drawn on `tbl_curriculum`, not on `curriculum_versions`. | The user confirmed this mistake: put status on versions. `1` means eligible/active; `0` inactive. New rows default to 0, and the highest eligible curriculum ID is effective. |
| `tbl_subjects.curriculum_id` is missing although a subject-to-curriculum line is drawn. | Add the nullable signed `int` reference to `tbl_curriculum.id`. This is already part of the applied migration and is required to identify each subject's curriculum membership. |
| `tbl_course` and `tbl_curriculum` are connected one-to-one. | Remove that direct constraint. The current schema has no `course_id` on `tbl_curriculum`; the program reference is `curriculum_versions.course_id`. A program can have multiple curriculum records/mappings. |
| There is no connector from `tbl_course` to `curriculum_versions`. | Add one program to zero-or-many version mappings, with each mapping referencing one program through `course_id`. This FK already exists. |
| The course-to-subject connector has crow's feet at both ends. | With the existing `tbl_subjects.course_id` field, one subject row has at most one program reference, and one program can have many rows. A true many-to-many shared-subject design needs an explicit membership table and agreed semantics. No such table is shown. |
| Department-to-program is shown many-to-many without a connecting table. | Treat department ownership as unconfirmed. Add a connecting table only if the CAIS contract establishes this relationship. For the existing subject department reference, the candidate join is `tbl_subjects.dept_id → tbl_department.dept_id`. |
| `curriculum_versions.effective_year` is shown as `varchar(255)`. | The applied migration uses `varchar(32)`. A wider target requires a follow-up migration and consistent validation; an ERD change alone does not change the database. |

The college-to-program and college-to-department relationships are structurally consistent with the existing `college_id` references. They remain candidate joins rather than newly declared FKs. The database's lack of enforced references and nullable fields also means the diagram should not imply that every legacy parent already has children or every subject has a mapped curriculum.

## Curriculum records versus revision records

Under the **currently applied design**, each revision for a program has its own `tbl_curriculum` row and subject rows. The unique `(curriculum_id, course_id)` mapping permits only one version mapping for that curriculum/program pair.

If the intended new design instead makes one `tbl_curriculum` row the parent of V1, V2, V3 for the same program, the current unique key and subject membership must change. Linking subjects only to the shared curriculum ID would not identify which version's titles/units they belong to. In that alternative, a version-specific subject link or membership table is needed. Do not redraw a one-to-many version line and assume historical checklist content is automatically preserved.

## Conditions (If / Then)

- If selecting the effective curriculum:
  - Then use the confirmed `tbl_curriculum.id` within the relevant program's status-1 mappings, not the global maximum across all programs. Confirm major scope before applying the rule to specializations.
  - Then document that insertion order determines selection. Importing an older document later may give it the highest ID; effective-year chronology is not inferred from an auto-increment ID.
- If a version has status `0` or an unsupported status value:
  - Then exclude it from effective selection, retaining it in history/All versions. Only `1` is eligible.
- If the newest curriculum is inactive:
  - Then use the next-highest eligible curriculum ID. If none is eligible, show no effective selection.
- If mapping IDs, year labels, or revision numbers order differently:
  - Then still use `tbl_curriculum.id`. The regression suite explicitly uses unequal mapping/curriculum IDs and a future year label on an older ID.
- If replacing the applied selection table:
  - Then use a follow-up migration and preserve any selection records found on other deployments before removal; do not rewrite the already-applied migration history.
  - Then update reader/configuration/tests together and preserve subjects, schedules, registrations, grades, PDFs, and reviewed manifests.
- If adding a legacy department FK:
  - Then reconcile `tbl_subjects.dept_id` (signed int) with `tbl_department.dept_id` (signed bigint) through a deliberate compatibility migration first.

## Sequences (Typical Flow)

1. Create a curriculum and its version mapping using the future reviewed publication workflow; status defaults to 0.
2. Make the mapping eligible through the agreed future permissions/workflow by setting status to 1.
3. Derive the effective curriculum from the largest eligible curriculum ID for that program.
4. Retain older/inactive rows for history and comparison, preserving historical schedule references.

## Verification

On October 12, `php artisan test --filter=CaisCatalogTest` passed 13 tests / 92 assertions. Coverage includes program isolation, curriculum-ID precedence over mapping/year/version order, inactive and unsupported statuses, no eligible records, an eligible curriculum without subjects, migration preservation of an old selection and subject/schedule IDs, missing status schema, and rollback reconstruction.

The migration completed successfully on local MySQL/MariaDB. Local curricula, versions, subjects, schedules, and the old selection table were empty before the change. The single file-backed catalog remains connected to its existing saved imports. Rollback recreates the effective selection per program but cannot represent every other revision's eligibility in the old schema; back up statuses before any deliberate rollback.
