# Curriculum module

## Agreed scope

This is a Laravel 10 TALL module for integration into CLSU's CAIS. The current scope is curriculum viewing, filtering, subject history, and comparison. Curriculum creation, revision entry, and OLOI approval workflows are future work. Authentication and permissions will come from the host application once its integration contract is known.

An effective year identifies a curriculum's adoption period. Each effective year can have several revisions. The highest version number identifies the latest revision within a program and effective year. The active database curriculum is explicitly selected in `effective_curricula`; it need not be the highest-numbered revision. Database curriculum browsing defaults to Active curriculum, while the subject catalog defaults to all versions. Approval date is not treated as effective year.

The user's complete reference inventory is in `database/imports/clsu-programs.json`: 9 colleges, 39 departments, and 43 program entries including named majors/tracks. Names are retained as supplied. Department-to-program ownership and program-versus-major representation are pending confirmation. No department ownership or legacy numeric IDs have been assigned in the reference manifest.

## Available views

- **Curricula:** college, program, subject department, effective year, latest/all-version filtering, and subjects grouped by year level and semester.
- **Subject catalog:** combined prefix/code/title filters, exact whole-word/phrase matching, optional close-spelling suggestions, department grouping, and pagination. Each row is one occurrence in a curriculum, not a deduplicated subject definition.
- **Subject history:** all occurrences of the selected subject across the entire chosen source, regardless of the current browsing filters. Fields with different raw values are highlighted.
- **Comparison:** two curricula with added, removed, changed, matching, and ambiguous subject groups. Comparisons preserve case, punctuation, and whitespace, including spelling mistakes. Whitespace is displayed using `white-space: pre-wrap`.

Subjects are aligned by a stable identity when supplied, otherwise a normalized catalog code. Duplicate codes within a curriculum are reported as ambiguous. Changed codes are added/removed until a stable mapping is supplied. Similar titles are search suggestions only; they do not establish subject identity. Cross-program variations are shown for review, not automatically declared erroneous.

## Data sources

The current local `.env` selects `CURRICULUM_SOURCE=bsit-test`. This file-backed testing catalog contains the imported BSIT Program of Study checklist and a fictional comparison revision. It is available immediately without a database import or seeding command. Select **BSIT testing** in the source selector, then **View imported BSIT checklist** or **Compare with fictional revision**. The baseline has 50 checklist entries totaling 152 units and 18 elective option occurrences. Test V2 has 10 changed occurrences, one added course, and one removed course; 57 occurrences match. Its checklist totals 153 units. The UI labels all synthetic metadata and content.

The separate `demo` source retains the earlier fictional examples. All nine colleges and all 43 supplied program entries are available in the demonstration reference; sample curricula exist only for BS Information Technology and BS Agriculture. Sample department assignments, subjects, effective years, and revisions are not official CLSU curricula.

The page's source selector switches to actual CAIS data. There is no automatic fallback to demonstration records if CAIS is empty or unavailable. `.env.example` defaults to the database source for integration.

The separate `cais` connection defaults to the `admissions` database and reuses `DB_HOST`, `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD` unless overridden using corresponding `CAIS_DB_*` variables. MySQL sessions on this connection default to read-only transactions. The catalog repository and import planner issue read queries only. A separate `cais_migrations` connection uses the same CAIS database settings with write access for explicit schema migrations; normal browsing does not use it.

The user confirmed `tbl_subjects` as the CAIS subject source on October 7, 2026. `.env`, `.env.example`, and the adapter default now use `CAIS_SUBJECT_TABLE=tbl_subjects`. `tbl_subjects_old` is no longer an accepted adapter source. The supplied/local scheduling table is named `tbl_class_schedule`; its application code is outside this module, so no schedule query or existing schedule reference was rewritten.

Colleges, departments, programs, curricula, and subjects use their original CAIS IDs. Subject `course_id` provides the current program association. Department filtering uses the subject's actual `dept_id`; it does not assume that department owns the degree program. Major/track curriculum associations still need an explicit CAIS mapping before integration.

## Effective-year and version mapping

The additive migration `database/migrations/cais/2026_10_07_000001_add_curriculum_version_mapping.php` was applied to local `admissions` on October 7, 2026. It adds:

| Table/column | Meaning |
| --- | --- |
| `tbl_subjects.curriculum_id` | Nullable signed integer referencing existing `tbl_curriculum.id`; subject IDs and scheduling fields remain intact. |
| `curriculum_versions.id` | Identifier for a program's curriculum revision mapping. |
| `curriculum_versions.curriculum_id` | Existing curriculum record whose subject rows form this revision. |
| `curriculum_versions.course_id` | Existing `tbl_course.course_id`; paired with curriculum ID uniquely. |
| `curriculum_versions.effective_year` | Explicit effective-year label, independent of approval date. |
| `curriculum_versions.version_number` | Revision number within the program and effective year; the tuple is unique. |
| `effective_curricula.course_id` | Primary key: one active selection per program. |
| `effective_curricula.curriculum_version_id` | Selected active version; a composite foreign key ensures it belongs to the same program. |

The existing `tbl_curriculum` table is reused: each revision of a given program requires a distinct curriculum record and its own associated subject rows. Historical subject records must not be overwritten or reassigned to a newer revision. Keep existing subject IDs and schedule references intact; create new curriculum/subject records for new revisions. No historical data can be recovered from a link alone if the original values were already overwritten.

Existing subject rows receive a null curriculum ID. No curriculum IDs, effective years, version numbers, or active selections are guessed or backfilled. The local subjects and schedule tables were both empty before and after the migration; the mapping tables are initially empty too. The BSIT test fixture remains separate and has not been inserted into these official-data tables.

Select **Active curriculum**, **Latest per effective year**, or **All versions** to browse database records. No active row means no active curriculum for that program; the module never implicitly activates the highest version. Unmapped records are visible under All versions. Subject history and comparison can still use older revisions. Activation/editing screens and approval workflow remain future work.

Foreign keys restrict deletion of referenced records. Numeric types match the supplied CAIS schema (signed legacy IDs, unsigned IDs for the new version table). A future import must validate curriculum/program membership before assigning subject rows; `tbl_subjects` still carries its existing `course_id`. Major/track-specific active selections remain pending the CAIS major mapping contract and must not be inferred.

For another configured CAIS database, apply only the integration migration:

```sh
php artisan migrate --database=cais_migrations --path=database/migrations/cais
```

The migration is kept under a dedicated path so this operation does not run Laravel's scaffold user/authentication migrations. Rolling it back removes the new mapping tables and subject link column, so retain those mappings before any deliberate rollback. Normal browsing uses the read-only `cais` connection.

## Program import preparation

### Program of Study source

The user confirmed that the **Program of Study checklist** in a supplied curriculum document is the source to use for curriculum contents. The BSIT example is documented in [BSIT checklist reference](bsit-checklist-reference.md). Preserve the printed titles, prerequisites, lecture/laboratory credit units, and total units; flag apparent inconsistencies for review rather than silently correcting them. Keep elective slots separate from the lists of available elective courses.

The PDF checklist is imported into `database/imports/bsit-program-of-study.json`, with source SHA-256, page numbers, original extracted cells, printed semester totals, and review notes. `database/imports/bsit-fictional-revision.json` defines deterministic testing changes separately; loading the fake revision never modifies the baseline file. `BsitTestCatalog` exposes both via `CatalogRepository` using source `bsit-test`. No CAIS database rows are inserted or changed.

Checklist views display lecture/laboratory/total credit units and retain PDF row order within each semester. Elective options are grouped separately and excluded from checklist counts and unit totals. Comparison and history include both credit-unit fields, entry type, and elective group. Explicit fixture identities preserve the four elective slots and the two group occurrences of Cloud Computing; they also allow a deliberate code change to align across the two testing records. These fixture identities are not CAIS identifiers.

Test V1 and Test V2 are synthetic version labels. The filter label `2024-2025 (test)` uses the document's proposed implementation year for testing only; approved effectivity and official revision remain null in the source manifest. Subject department ownership remains unassigned because the cover identifies only the program department. The test catalog is intentionally separate from the CAIS database adapter.

Run:

```sh
php artisan curriculum:plan-program-import --write
```

This reads the manifest and existing `tbl_college`, `tbl_course`, and `tbl_major` records. It writes a review CSV to `storage/app/imports/clsu-program-import-plan.csv`, containing every one of the 43 source entries, candidate existing IDs, and mapping requirements. It never inserts or updates a CAIS record. Repeated runs preserve database state; the review CSV is regenerated.

Before implementing import execution, confirm:

1. Existing college IDs and naming conventions; preserve the CAIS IDs.
2. Whether named specializations/tracks are separate courses, `tbl_major` records, or another relationship.
3. Department-to-program relationships, including shared programs.
4. Required `tbl_course` values: `course_name` abbreviation, `course_type`, `course_variant`, and `course_status`. Their domain meanings are not specified by the SQL schema.

Program import preparation makes no changes to `DatabaseSeeder` or CAIS program records; the separate curriculum mapping migration is described above. Import planning remains independent from default application seeding.

## Running locally

```sh
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`. Use `npm run dev` during frontend development. The root page is the module entry; CAIS can mount that entry under its own route/layout later.

The initial legacy adapter loads curriculum subjects into an in-memory read model to support complete version comparisons. For a large production catalog, move filtered pagination into SQL and scope comparison reads to selected curricula. CAIS deployment also needs its authentication/authorization middleware and confirmed schema mappings.

## Validation

`php artisan test` covers latest-per-effective-year selection, all-source history, combined filtering and close spellings, exact text differences, added/removed subjects, duplicate codes, Livewire interaction rendering, legacy missing metadata, manifest completeness, and import planning without database changes.

`php artisan test --filter=BsitTestCatalogTest` verifies source preservation, all eight semester subtotals, elective separation, blank/dash handling, deterministic fictional changes, filtering, history, deep links, Livewire views, and loading without a CAIS connection.

CAIS integration tests apply the actual migration to SQLite fixtures, verify preservation of existing subjects/schedule references, exercise explicit active selection versus latest revisions, reject duplicate program/year/version mappings and cross-program active selections, and preserve unmapped records. The migration was also applied successfully to local MySQL/MariaDB.
