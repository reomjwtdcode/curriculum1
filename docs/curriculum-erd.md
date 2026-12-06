# Curriculum ERD (crow's foot notation)

Latest applied local update: publication storage is now applied; `curriculum_publications.removed_at` is a nullable timestamp and `curriculum_versions.effective_year` is nullable. Withdrawal sets status 0 and retains subject rows. Older visual panels marked pending describe the earlier migration stage; see `MD/15_Database_Catalog_Cutover.md` for current state.

## November 24, 2026 OAD details from Waiting for CHED, and the CHED date (not applied yet)

`database/migrations/cais/2026_11_24_000002_let_oad_details_belong_to_proposals.php` changes `curriculum_oad_details`
(design: `docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md`):

- **Drops the foreign key** `record_id` → `curriculum_publications.record_id`. The unique index on `record_id` stays.
  Admin enters the BOR Resolution No. while a curriculum is Waiting for CHED, when it is still a proposal (a row in
  `curriculum_proposals`). The approved version keeps the proposal's record ID, so the row stays with it.
  `curriculum_semester_comments` has no foreign key for the same reason.
- **Adds `ched_noted_on`** (date, nullable, after `form_code`): the date CHED noted the contents. OLOI enters it on
  final approval; it prints on the Final Version of the Program of Study.
- `down()` deletes the rows of proposals, drops `ched_noted_on` and restores the foreign key. On SQLite (the test
  database), which cannot drop a foreign key, both directions rebuild the table and keep its rows.

| Column | Type | Notes |
|---|---|---|
| `record_id` | varchar(80), unique | **no foreign key**: a proposal's or a publication's record ID |
| `ched_noted_on` | date, nullable | new; printed on the Final Version |

```mermaid
erDiagram
    curriculum_proposals ||--o| curriculum_oad_details : "record_id, unique (no FK)"
    curriculum_publications ||--o| curriculum_oad_details : "record_id, unique (no FK)"
```

Not yet run on the local CAIS database. It must run before the code that uses it (saving a BOR number while Waiting
for CHED, and OLOI's final approval): `php artisan migrate --database=cais_migrations --path=database/migrations/cais`.

## November 24, 2026 wider `record_hash`

`database/migrations/cais/2026_11_24_000001_widen_publication_record_hash.php` changes
`curriculum_publications.record_hash` from varchar(64) to **varchar(200)**, NOT NULL. The local CAIS database was
changed by hand on November 24; the migration makes every other copy match. On a copy that is already varchar(200)
it changes nothing. `Publisher` still writes a 64-character SHA-256 hex hash. `down()` goes back to varchar(64) and
stops if any stored hash is longer than 64 characters. The tests' in-memory SQLite database skips it (SQLite cannot
run `->change()` and ignores varchar lengths). Other environments:
`php artisan migrate --database=cais_migrations --path=database/migrations/cais`.

## November 18, 2026 semester comments (applied to the local CAIS database on November 18, batch 8)

`database/migrations/cais/2026_11_18_000002_create_curriculum_semester_comments.php` adds `curriculum_semester_comments`:
the Department Chair's comment on one semester of a returned curriculum (see `MD/30_Semester_Comments.md`). Kept out
of the hashed `source_record`. No foreign key: the record can be a proposal or a publication.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint, PK | |
| `record_id` | varchar(80) | the proposal or publication |
| `year_level` | unsigned smallint | |
| `semester` | unsigned tinyint | 1, 2, or 3 (Mid Year/Summer) |
| `comment` | text | up to 2,000 characters (checked by the form) |
| `updated_by` | varchar(64), nullable | user ID of the last editor |
| `created_at`, `updated_at` | timestamps | |

Unique (`record_id`, `year_level`, `semester`).

## November 18, 2026 change log (applied to the local CAIS database on November 18, batch 7)

`database/migrations/cais/2026_11_18_000001_create_curriculum_change_log.php` adds `curriculum_change_log`: one row
per change to a curriculum, for its whole series (see `MD/29_Change_Log.md`). Rows are only added, never changed.
No foreign keys: a row may point to a proposal or a publication, and the log outlives removal.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint, PK | |
| `series_id` | varchar(80) | the curriculum series; index (`series_id`, `occurred_at`) |
| `record_id` | varchar(80) | the proposal or publication that changed |
| `version` | unsigned int, nullable | the version at that moment; null for a proposal |
| `action` | varchar(40) | `create`, `edit`, `submit`, `approve`, `return`, … (`ChangeLog` constants) |
| `actor_id` | varchar(64), nullable | user ID |
| `actor_name`, `actor_role` | varchar, nullable | saved with the row; null for rows copied from older history |
| `details` | json, nullable | what changed (subjects, fields, reason, …); never remark text |
| `occurred_at` | timestamp | app timezone |

`up()` also copies the history the records already keep and adds one `log-start` row per series. `down()` drops the
table (and with it every logged change). Other environments need it before the code that writes the log:
`php artisan migrate --database=cais_migrations --path=database/migrations/cais`.

## November 17, 2026 OAD details (applied to the local CAIS database on November 17)

`database/migrations/cais/2026_11_17_000002_create_curriculum_oad_details.php` adds `curriculum_oad_details`: the
BOR Resolution No. and form code that OAD (Admin) enters for the OAD Checklist PDF. One row per approved
curriculum version; a version without a row is "OAD details pending". Kept out of the hashed `source_record`.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint, PK | |
| `record_id` | varchar(80), unique | FK → `curriculum_publications.record_id`, cascade on delete |
| `bor_resolution` | varchar(100), nullable | printed in the checklist header; validated as `43` or `43-2024` |
| `form_code` | varchar(191), nullable | printed in the checklist footer |
| `updated_by` | varchar(64), nullable | user ID of the last editor |
| `created_at`, `updated_at` | timestamps | |

```mermaid
erDiagram
    curriculum_publications ||--o| curriculum_oad_details : "record_id FK, unique"
```

Applied Nov 17, 2026 (batch 6, together with Step 7's `2026_11_17_000001`). On a copy where it has not run yet,
the catalog treats every record as pending (the missing-table error is logged as a warning). The diagrams below
have not been regenerated for this change.

## November 16, 2026 filter columns (applied to the local CAIS database on November 16)

`database/migrations/cais/2026_11_16_000001_add_filter_columns_to_curriculum_records.php` adds the same four columns
to **both** `curriculum_publications` and `curriculum_proposals`, and fills them from each row's existing `source_record`:

| Column | Type | Copied from `source_record` | Index |
|---|---|---|---|
| `status` | varchar(20), default `draft` | `approval_status` (missing → `draft`) | `status` |
| `version` | unsigned int, nullable | `version` (drafts have none) | — |
| `series_id` | varchar(80), nullable | `series_id`, else the row's `record_id` | `(course_id, series_id)` |
| `program_key` | varchar(191), nullable | `program_id` (manifest key, not a CAIS ID) | `program_key` |

Rolling back drops only these columns. The diagrams below have not been regenerated for this change.

**Nov 17, 2026 (cleanup Step 7, migration applied to the local CAIS database on Nov 17):** these four columns are now the **only** copy. Migration
`2026_11_17_000001_remove_column_fields_from_source_record` removes `approval_status`, `version`, `series_id` and
`program_id` from `source_record`. It first checks that every row's JSON equals its columns and stops without
changing anything if one does not; `down()` writes the fields back. The model trait `StoresRecordFieldsInColumns`
moves the fields into the columns on every save and adds them back when code reads a row with `record()`.
`status` can never be null.

## October 19 model and migration update

The regenerated visual includes the Eloquent publication extension in its third panel. `curriculum_publications` is **pending migration**, not a verified live table. Its `curriculum_id` is unique: each curriculum has zero or one publication record. `course_id` and `curriculum_id` have declared FKs in the pending migration; `major_id` is application-validated only. `subject_ids` is JSON traceability data, not a foreign key or a relational join.

```mermaid
erDiagram
    tbl_curriculum ||--o| curriculum_publications : "pending curriculum_id FK and unique"
    tbl_course ||--o{ curriculum_publications : "pending course_id FK"
    tbl_major o|..o{ curriculum_publications : "application membership only"
    curriculum_publications {
        bigint id PK
        varchar record_id UK
        varchar record_hash
        int curriculum_id FK,UK
        bigint course_id FK
        bigint major_id "Nullable; no declared FK"
        json source_record "Complete original checklist"
        json subject_ids "Ordered IDs; not a foreign key"
        timestamp created_at
        timestamp updated_at
    }
```

Source: `app/Models/Cais/` and `2026_10_19_000001_add_curriculum_publications.php`. That migration also removes `(course_id, effective_year, version_number)` uniqueness to allow independent V1 uploads. The previously applied constraints described below are historical until this pending migration is applied. No database was changed to generate this ERD. See `MD/13_Eloquent_Publication_Walkthrough.md`.

## Pending October 19 publication extension (not applied)

`2026_10_19_000001_add_curriculum_publications.php` adds the following connecting record and removes `cv_course_year_version_unique` to allow independent V1 uploads. Existing curriculum/program uniqueness remains. The diagrams below this addition describe the previously applied schema; the HTML/SVG visuals have not been regenerated for this pending extension.

```mermaid
erDiagram
    tbl_curriculum ||--o| curriculum_publications : "published from"
    tbl_course ||--o{ curriculum_publications : "program"
    curriculum_publications {
        bigint id PK
        varchar record_id UK
        varchar record_hash
        int curriculum_id FK,UK
        bigint course_id FK
        bigint major_id "Nullable; application-validated membership"
        json source_record "Original reviewed record and provenance"
        json subject_ids "Created subject IDs in source row order"
    }
```

`major_id` has no new database FK; the service validates its membership in `tbl_major`. Source-row metadata is retained in the snapshot, not inferred from scheduling fields. Publication does not implement major-aware activation. See `MD/13_Eloquent_Publication_Walkthrough.md`.

## Previously applied schema

The original CAIS tables are documented separately in `docs/cais-existing-erd.md`. `tbl_college`, `tbl_course`, `tbl_curriculum`, and `tbl_subjects` predate this module. The current module schema retains `curriculum_versions` and `tbl_subjects.curriculum_id`, adds `curriculum_versions.status`, and removes the separate `effective_curricula` entity as confirmed on October 12, 2026.

For the legacy schema review and candidate joins, see `MD/03_CAIS_Database_Map.md`. The review of the user's latest `admissions---Copy (3).svg` is in `MD/05_ERD_Review.md`, including relationship corrections and the mismatch between the requested status location and the SVG.

**Applied schema:** the October 12 follow-up migration `database/migrations/cais/2026_10_12_000001_replace_effective_curricula_with_version_status.php` adds version status and removes the old selection table. It was applied to local `admissions` after confirming that curricula, versions, subjects, schedules, and the old selection table had zero rows. The original October 7 migration remains unchanged. The prepared reader now uses the confirmed rule below. Current PDF imports remain private files; see `MD/02_Curriculum_PDF_Import.md`.

## Visual module integration ERD

The project lead's permission to use `tbl_subjects` was relayed on October 11, 2026. On October 12, the user confirmed: select the highest `tbl_curriculum.id` **per program**, considering only mappings with `curriculum_versions.status = 1`. Status `0` is inactive. The user also confirmed that status belongs on versions, correcting its location in the supplied SVG. New mappings default to `0` so eligibility is explicit; existing selections are migrated to status `1` before their table is removed.

**Dec 6, 2026: per program and major.** The developer chose to pick per program **and major**:
`curriculum_versions.major_id` (migration `2026_12_06_000001_add_major_to_curriculum_versions.php`) records each
curriculum's major, and `curriculum_undecided_majors` names, per program, the major whose curriculum students without
a major follow. See "Picking a student's curriculum" below and
`docs/superpowers/specs/2026-12-06-curriculum-per-major-design.md`.

[Open the zoomable module ERD](diagrams/curriculum-module-erd.html) or [open/download the SVG](diagrams/curriculum-module-erd.svg).

![CAIS with the curriculum module in crow's foot notation](diagrams/curriculum-module-erd.svg)

The visual gives `curriculum_versions` a gold module header. Yellow rows highlight the added `tbl_subjects.curriculum_id` and `curriculum_versions.status`. Green headers identify pre-existing CAIS tables. Solid green connectors represent the three retained declared FKs; dashed gray connectors represent candidate host joins. These visual line styles communicate constraint certainty, not identifying versus non-identifying relationships.

The first panel shows colleges, programs, and the applied curriculum mapping below: `tbl_course.college_id` supplies the candidate reference to `tbl_college.college_id`. It does not invent a direct college-to-curriculum FK. The second adds existing programs, majors, subjects, terms, schedules, registrations, and grades for context, using fields from `docs/cais-existing-erd.md`. A third panel records current private-file persistence and pending publication/scheduling work; it does not invent relational import tables or imply that active selection already changes CAIS offering queries.

Regenerate the SVG and self-contained HTML viewer with:

```sh
node scripts/docs/render-curriculum-erd.mjs
```

`scripts/docs/render-curriculum-erd.mjs` reads the table definitions in these two ERD references and the shared CLSU tokens in `resources/css/app.css`. Update its explicit connector layout if relationships change. No database writes or external services are involved.

## Current ERD

```mermaid
erDiagram
    tbl_college o|..o{ tbl_course : "candidate college_id"
    tbl_course ||..o{ curriculum_versions : has
    tbl_curriculum ||..o{ curriculum_versions : "is mapped by"
    tbl_curriculum o|..o{ tbl_subjects : contains

    tbl_college {
        int college_id PK
        varchar college_name
        varchar college_desc
    }

    tbl_course {
        bigint course_id PK
        int college_id
        varchar course_name
        varchar course_desc
    }

    tbl_curriculum {
        int id PK
        varchar code
        date approved_date
    }

    tbl_subjects {
        int id PK
        int curriculum_id FK "Nullable - added by module"
        int course_id "Existing program reference; no declared FK"
        int dept_id
        varchar code
        text description
        int units
        varchar year
        varchar semester
        varchar pre_req_subject
    }

    curriculum_versions {
        bigint id PK
        int curriculum_id FK
        bigint course_id FK
        varchar effective_year
        int version_number
        tinyint status "Unsigned; 1 eligible, 0 inactive; default 0"
        bigint major_id "Nullable; the publication's major (Dec 6, 2026)"
    }

    curriculum_undecided_majors {
        bigint id PK
        bigint course_id "Unique; one row per program"
        bigint major_id "The major students without a major follow"
        varchar set_by "The Super Admin's user ID"
    }
```

## Reading the diagram

- `||`: exactly one.
- `o|`: zero or one.
- `o{`: zero or many (the branching end is the crow's foot).
- Dotted lines in Mermaid represent non-identifying relationships. The relationship labelled **candidate college_id** has no declared FK; the three retained curriculum mapping relationships are declared database FKs.
- The college-to-program join uses existing `tbl_course.college_id`. Its `o|` parent end accounts for missing/unmatched references allowed by the schema; this is not a new business rule.
- PK: primary key. FK: foreign key.

One program can have many version mappings. Every mapping belongs to exactly one program and one curriculum record. A curriculum can contain many subject rows; a subject's curriculum link can remain null until mapped. The effective curriculum is chosen per program and major (since Dec 6, 2026): the largest curriculum ID among the status-1 mappings of the student's program and major; otherwise one saved without a major; otherwise, for a student with no major yet, the major the Super Admin chose (see "Picking a student's curriculum" below). Multiple versions may be eligible, but only the largest curriculum ID of a group is effective. An inactive newest record is skipped in favor of the next eligible ID. If none is eligible, the student gets no curriculum. Inactive and older records remain available in All versions, history, and comparison.

Selection uses curriculum IDs, not version-mapping IDs, effective-year labels, or revision numbers. It includes mapped curricula with no subjects, so missing subjects on the selected curriculum do not silently reactivate an older populated curriculum. Existing offering queries still need host integration; this change does not rewrite schedules. Since Dec 6, 2026 the selection is per program **and major** (next section); before that, major-specific policy was pending.

## Picking a student's curriculum (for CAIS, Dec 6, 2026)

"Newest usable" is the highest `tbl_curriculum.id` among a group's `curriculum_versions` rows with `status = 1`.
For a student in program P with major M (M may be empty):

1. M is set and P has a usable curriculum for M: the newest of those.
2. Otherwise, P has a usable curriculum saved without a major (programs without majors, or one curriculum with the
   majors inside, like BSIT): the newest of those.
3. Otherwise, M is empty and the Super Admin chose a major for P's undecided students ("Students without a major"
   page): that major's newest usable curriculum.
4. Otherwise: no curriculum. A student with a declared major never gets another major's curriculum.

Bind two values to the two `?`, in this order: the student's `tbl_profile.course_id`, then `tbl_profile.major_id`
(NULL when the student has no major yet). Each value is bound once, so the query runs with Laravel's default MySQL
settings (native prepares; a named placeholder used twice fails there with SQLSTATE[HY093]), for example
`DB::selectOne($sql, [$courseId, $majorId])`. Students already on an earlier version stay on it; this query picks
the curriculum for students who are not yet on one.

```sql
SELECT COALESCE(
    -- 1. The student's own major (no match when the student has no major: NULL = NULL is not true).
    (SELECT MAX(c.id) FROM curriculum_versions v JOIN tbl_curriculum c ON c.id = v.curriculum_id
      WHERE v.course_id = s.course_id AND v.status = 1 AND v.major_id = s.major_id),
    -- 2. A curriculum saved without a major (programs without majors, or one curriculum with majors inside, like BSIT).
    (SELECT MAX(c.id) FROM curriculum_versions v JOIN tbl_curriculum c ON c.id = v.curriculum_id
      WHERE v.course_id = s.course_id AND v.status = 1 AND v.major_id IS NULL),
    -- 3. No major yet: the major the Super Admin chose for undecided students.
    (SELECT MAX(c.id) FROM curriculum_versions v JOIN tbl_curriculum c ON c.id = v.curriculum_id
       JOIN curriculum_undecided_majors u ON u.course_id = v.course_id AND u.major_id = v.major_id
      WHERE v.course_id = s.course_id AND v.status = 1 AND s.major_id IS NULL)
) AS curriculum_id -- NULL: no curriculum (step 4).
FROM (SELECT ? AS course_id, ? AS major_id) s;
```

The module's `App\Services\Curriculum\Catalog\EffectiveCurricula::forStudent()` follows the same rule and is tested
(`tests/Feature/EffectiveCurriculaTest.php`). The SVG diagram above predates these two additions; re-render it with
`scripts/docs/render-curriculum-erd.mjs` when the diagram is next updated.

## Constraints not expressed by individual field labels

- `curriculum_versions`: unique `(curriculum_id, course_id)`.
- `curriculum_versions`: unique `(course_id, effective_year, version_number)`.
- `curriculum_versions`: unique `(course_id, id)` is retained for compatibility with rollback to the previous composite selection FK.
- `curriculum_versions`: index `(course_id, status, curriculum_id)` supports eligible-curriculum selection.
- `curriculum_versions`: index `(course_id, major_id, status, curriculum_id)` supports the per-major selection (Dec 6, 2026).
- `curriculum_undecided_majors`: unique `course_id`. No foreign keys to `tbl_major` (MyISAM; legacy major IDs are not guaranteed unique); the Super Admin page checks that the major belongs to the program and has a curriculum.

In this implementation, a new revision of the same program needs its own `tbl_curriculum` record and subject rows. The old rows retain their IDs for history and scheduling references. `tbl_curriculum` is therefore not a single parent record shared by all revisions of a program.

Existing tables in the core mapping: `tbl_college`, `tbl_course`, `tbl_curriculum`, and `tbl_subjects`. The current design retains one module table, `curriculum_versions`, with status. `tbl_subjects.curriculum_id` remains the added link on the pre-existing subject table. Rollback of the October 12 migration reconstructs each program's effective selection but cannot retain eligibility of every other revision in the old schema; back up status values before a deliberate rollback.

The existing `tbl_subjects.course_id` is used by the reader as a program reference but has no declared foreign key in this schema; it is not drawn as an enforced relationship. Department, schedule, and major tables are outside the focused Mermaid mapping. The visual's second panel includes selected scheduling/major context as candidate joins; the full original-table reference remains in `docs/cais-existing-erd.md`. The actual CAIS checklist query, and database storage for separate lecture/laboratory units and elective slots/options, remain to be confirmed or extended before a complete production checklist import.

Each uploaded document currently creates an independent curriculum at version 1, using a reference-manifest program key. Multiple independent V1 uploads for the same program/year require an explicit series mapping before publication into the database constraint above. Private import manifests and source PDFs are files, not additional relational tables, so they are not drawn as database entities here.
