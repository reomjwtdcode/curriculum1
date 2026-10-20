# CAIS Database Map

Local reference update: following explicit authorization for temporary values, admissions now has 9 colleges, 31 base programs and 18 majors, covering all 43 original entries. New programs use local-only `LOCAL_ONLY` / `0` type/status placeholders. These are not authoritative host IDs or status conventions. Reconfirm with the user at the next integration review before host publication. See `MD/14_Local_Reference_Seeding.md`.

Local reference bootstrap: the user authorized populating college/program/major tables from the original manifest and adjusting mappings later. `LocalCaisReferenceSeeder` now prepares that operation, but required course type/status values must be supplied before writes. See `MD/14_Local_Reference_Seeding.md`. No production IDs or status meanings are inferred.

October 19 development update: a new, **unapplied** publication migration and Eloquent models are documented in `MD/13_Eloquent_Publication_Walkthrough.md`. `curriculum_publications` is a module addition, not a pre-existing CAIS table. It retains record identity, major association and source values; it does not establish scheduling joins. The configured CAIS connection was unavailable during this session's read-only import-plan check, so current populated IDs were not verified.

Schema findings for curriculum, programs, majors, subjects, and scheduling, reviewed on October 10, 2026.

## Files Used (Source of Truth)

- Original schema before the module additions: `C:/Users/NitroV/Downloads/admissions - Copy.sql`.
  - SHA-256: `86bb334c1c29d09a19443842087a858dc6a438cd629f967df4d6069dd3bebf34`.
- Supplied schema: `C:/Users/NitroV/Downloads/admissions (2).sql`.
  - SHA-256: `e48bcbc83be7e6c19be8197832df5e382cf89989006203d992560f07da8e1fc8`.
- Proposed diagram: `C:/Users/NitroV/Downloads/admissions---Copy.svg`.
- Read-only local verification: configured `cais` connection to `admissions`, using `information_schema` and aggregate row counts.
- Applied integration: `database/migrations/cais/2026_10_07_000001_add_curriculum_version_mapping.php`.
- Existing adapters: `app/Services/Curriculum/Catalog/CaisCatalogReader.php`, `app/Console/Commands/PlanProgramImport.php`, and `config/database.php`.
- Reference inventory: `database/imports/clsu-programs.json`.
- Available CAIS client: `C:/xampp/htdocs/CAIS/CAIS/app/subjects-schedule.js`.
- Current persistence: `app/Services/Curriculum/Import/CurriculumImportStore.php` and `MD/02_Curriculum_PDF_Import.md`.

The user identifies this as the actual CAIS schema and confirms the use of subjects, majors, and class schedules. The integration developer permits additional attributes and connecting tables. This review documents the schema; it does not implement database publication or activation.

## Pre-existing CAIS tables versus module additions

Comparing both supplied dumps finds **108 pre-existing tables** and **110 tables after the additions**, with no original tables removed. The following are the pre-existing tables relevant to this review; this is a focused inventory, not all 108 tables.

| Pre-existing table | Role |
| --- | --- |
| `tbl_college` | College reference. |
| `tbl_department` | Departments and their college references. |
| `tbl_course` | Base programs. |
| `tbl_major` | Majors and their program references. |
| `tbl_course_file` | Program/major year-and-semester unit metadata. |
| `tbl_curriculum` | Curriculum code, approval date, and timestamps; this table already existed. |
| `tbl_subjects` | Current subject records used for scheduling. The table existed before this module; its `curriculum_id` column was added later. |
| `tbl_class_schedule` | Scheduled class offerings. |
| `tbl_semester` | Academic terms. |
| `tbl_section` | Section definitions. |
| `tbl_section_subjects` | Section-subject headers. |
| `tbl_section_subjects_list` | Subject membership references for section lists. |
| `tbl_profile` | Student program and major references. |
| `tbl_registration` | Registrations referencing scheduled offerings. |
| `tbl_grades` | Grade records with optional schedule references. |

`tbl_subjects_old` also existed in the original dump, but it is not the user-confirmed subject source and is not used by this module's prepared integration reader.

| Module addition | Change |
| --- | --- |
| `curriculum_versions` | New connecting table between a curriculum record and a program, with effective year and revision number. |
| `effective_curricula` | Added by the October 7 migration and present in the supplied updated dump; removed locally by the October 12 status migration. |
| `tbl_subjects.curriculum_id` | New nullable column, index, and FK to the pre-existing `tbl_curriculum.id`. |
| `curriculum_versions.status` | Added October 12: `1` eligible, `0` inactive (default); highest eligible curriculum ID per program is effective. |

The migration history table `migrations` already existed; the newer dump adds the module migration entry. Do not classify it as a new curriculum table.

The original-table crow's foot ERDs are in [the ERD reference](../docs/cais-existing-erd.md), with a [zoomable visual](../docs/diagrams/cais-existing-erd.html) and [SVG diagram](../docs/diagrams/cais-existing-erd.svg). Generate the visual artifacts with `node scripts/docs/render-cais-erd.mjs`; fields come from the reference's Mermaid definitions, connector layout from the script, and colors from the shared CSS tokens. The module additions and their enforced FKs remain in `docs/curriculum-erd.md`.

The [module integration visual](../docs/diagrams/curriculum-module-erd.html) and [module SVG](../docs/diagrams/curriculum-module-erd.svg) highlight those additions and show the candidate scheduling context alongside the applied constraints. Regenerate them with `node scripts/docs/render-curriculum-erd.mjs`. They document the existing additive migration; private import files are not represented as database tables, and database publication/active scheduling integration remain pending.

On October 12, 2026, the module ERD was expanded to include the pre-existing `tbl_college` table and the candidate `tbl_course.college_id → tbl_college.college_id` relationship in its core panel. This makes college membership visible through the program reference. The supplied schema declares no FK for that legacy relationship; no direct college-to-curriculum constraint or database migration was added.

## Evidence boundaries

### October 19 scheduling recheck

Re-read the CREATE/ALTER statements in `admissions (2).sql` after the user's coworker described a schedule reference on subjects. **`tbl_subjects.sched_id` exists** (nullable varchar(255)); `tbl_class_schedule.schedid` is the schedule primary key (varchar(100)). Thus `tbl_subjects.sched_id -> tbl_class_schedule.schedid` is another plausible application relationship that the earlier discussion did not adequately highlight. It is not a declared foreign key, and its cardinality or operational purpose cannot be established from the empty schema. Do not assume either direction is the only scheduling link.

The other candidate remains `tbl_class_schedule.subject_code -> tbl_subjects.id` (numeric). The subject table also has `lec_id`; schedule has `lec_schedid`. Their names alone do not establish lecture/laboratory behavior.

Both tables store overlapping values: subject `code` / schedule `cat_no`, subject `description` / schedule `subject_title`, plus `units`, `course_id`, `semester_id`, `atl`, `no_of_slot`, `class_type`, and `lab_type`. This supports investigating copying/snapshotting during schedule creation, but proves neither automatic inheritance nor synchronization. A foreign key itself does not copy these fields.

The available `C:/xampp/htdocs/CAIS` tree still exposes only the frontend `/subjects-schedule` request for this workflow; no PHP backend implementation was found there. No production requests or data mutations were made. Needed evidence is the backend handler that creates/updates schedules and writes `tbl_subjects.sched_id` or `tbl_class_schedule.subject_code`. Preserve both identifiers until that handler is reviewed; do not add constraints or automatic propagation based on column names.

All 13 inspected local tables have the same column names and order as the supplied dump: colleges, departments, programs, majors, course files, curricula, versions, active selections, subjects, schedules, section-subject headers/lists, and semesters. All 13 contain zero rows locally. The dump inserts only migration history, so neither source provides actual program IDs, status conventions, populated joins, or production scheduling behavior.

Foreign keys establish only the relationships explicitly declared in the SQL. Other matching identifiers below describe likely application joins; the backend queries and populated data have not been inspected. The available Expo client calls `/subjects-schedule` and displays separate `subject_code`, `cat_no`, title, units, time, room, section, and faculty fields. It does not contain the backend SQL or active-curriculum selection logic. No production API requests were made.

The user subsequently suggested that `tbl_class_schedule` may drive all CAIS workflows, including potentially checklist viewing. This remains an investigation lead. Rechecking the available client confirms the schedule endpoint, but no Laravel backend controller/query was found in that CAIS client folder. The supplied schedule table has no curriculum/version identifier or prerequisite field. Confirm the existing checklist query and the query that creates an offering (including where `subject_code` comes from) before treating schedule rows as the complete curriculum source or changing the ERD's candidate joins.

On October 11, 2026, the user relayed the project lead's permission to use `tbl_subjects` for the module. This settles the module's subject-table target and allows publication design around its existing curriculum link. It does not establish the host's exact checklist query or prove the candidate `tbl_class_schedule.subject_code → tbl_subjects.id` join. Review those for compatibility alongside schema work. Current uploads remain private files until publication is implemented; this confirmation does not itself migrate data or activate a curriculum.

## Table responsibilities

| Table and primary key | Observed fields | Curriculum implication |
| --- | --- | --- |
| `tbl_college.college_id` | Name and description | College reference; `tbl_course.college_id` and `tbl_department.college_id` are apparent references without declared FKs. |
| `tbl_department.dept_id` | College, name, description, status | Subject department reference is available; no program-to-department ownership relationship is declared. |
| `tbl_course.course_id` | College, name, description, type, variant, status | Base program reference. Do not equate each of the 43 manifest entries with a separate database program. |
| `tbl_major.major_id` | `course_id`, name, status | Schema supports majors belonging to a base program through an apparent join on `course_id`. Actual track representation requires record mapping. |
| `tbl_course_file.course_file_id` | `course_id`, `major_id`, `sem_num`, `year_level`, `regular_units` | Appears to hold program/major term unit information. It contains no subject IDs, source PDF, curriculum link, or revision field; it cannot alone represent a versioned checklist. |
| `tbl_subjects.id` | Program, college, department, code, description, units, year, semester, prerequisites, scheduling fields, `curriculum_id` | Subject row and curriculum membership. No `major_id`, separate lecture/lab credit units, or elective group/slot identity. |
| `tbl_class_schedule.schedid` | Numeric `subject_code`, program, academic term, `cat_no`, title, units, time, day, room, section, department, lecture schedule link | Scheduled offering. No `major_id`, `curriculum_id`, or curriculum version field. Imports do not supply the operational information required to create offerings. |
| `tbl_semester.semester_id` | Name, number, academic year, status, dates | Actual academic term reference. A checklist's semester placement is not automatically a term ID. |
| `tbl_section_subjects.id` | Academic term, section name | Candidate section-subject list header. |
| `tbl_section_subjects_list.id` | `section_id`, `subject_id` | Candidate membership link. The exact target of `section_id` is ambiguous because both `tbl_section` and `tbl_section_subjects` exist; no FK confirms it. |
| `tbl_profile.profile_id` | `course_id`, nullable `major_id`, year level, section | Schema supports associating a student with a program and major. No curriculum revision or cohort selection field was found here. No student records were read. |
| `tbl_registration.registration_id` | Student identifier, `schedid`, academic term, registration state | Apparent registration-to-offering link. It is not a curriculum subject membership table. |
| `tbl_grades.grade_id` | Subject text, nullable `schedid`, units, academic term | Historical schedule-related records reinforce the need to preserve schedule and subject identifiers. |

## Relationships and their certainty

| Join | Evidence |
| --- | --- |
| `curriculum_versions.course_id → tbl_course.course_id` | Declared FK. |
| `curriculum_versions.curriculum_id → tbl_curriculum.id` | Declared FK. |
| `tbl_subjects.curriculum_id → tbl_curriculum.id` | Declared nullable FK, added by the module migration. |
| `effective_curricula.(course_id, curriculum_version_id) → curriculum_versions.(course_id, id)` | Historical composite FK from the October 7 migration/dump; removed with its table on October 12. |
| `tbl_major.course_id → tbl_course.course_id` | Apparent application relationship; no declared FK. |
| `tbl_profile.major_id → tbl_major.major_id` | Apparent application relationship; no declared FK. |
| `tbl_course_file.(course_id, major_id) → program and major` | Apparent application relationships; no declared FKs. |
| `tbl_subjects.course_id → tbl_course.course_id` | Apparent application relationship; no declared FK. |
| `tbl_class_schedule.subject_code → tbl_subjects.id` | Candidate numeric join, consistent with user-confirmed use of subjects for scheduling. Not established by an FK, populated records, or backend query. `subject_code` is numeric, while the printable subject code is text (`tbl_subjects.code`, apparently copied to schedule `cat_no`). |
| `tbl_class_schedule.semester_id → tbl_semester.semester_id` | Apparent application relationship; no declared FK. |
| `tbl_registration.schedid / tbl_grades.schedid → tbl_class_schedule.schedid` | Apparent application relationships; no declared FKs. |

## Conditions (If / Then)

### Programs and majors

The user confirmed separate entry selectors on October 12; local reference grouping and persistence are documented in `MD/07_Program_Major_Selection.md`. Its base-program and major string keys retain the supplied inventory identities; they are not authoritative CAIS IDs and do not resolve the database membership/selection requirements below.

- If mapping a named specialization such as a Biology major:
  - Then map its manifest key to the appropriate base `course_id` and, where applicable, `major_id`. Do not silently collapse the source inventory or create a separate base program for every specialization.
  - Then validate that the selected major belongs to the selected program using authoritative records.
- If curricula differ by major:
  - Then the current program-only version/eligibility mapping needs a major-aware extension. Neither `tbl_subjects` nor `curriculum_versions` currently records major membership.
  - Then distinguish a curriculum for the whole program from a curriculum for a specific major and support subjects shared across majors through an explicit membership design.

### Checklist placement and scheduled terms

- If importing year 2 / second semester from a PDF:
  - Then store checklist placement independently from `semester_id`, which refers to an actual offering term. Do not manufacture a term, section, room, faculty assignment, or class schedule from a checklist.
- If importing lecture/laboratory credit units or elective slots:
  - Then provide explicit storage for these source values. `lec_id`, `lab_type`, `atl`, and `no_of_slot` are not evidence of corresponding PDF fields. In particular, class capacity must not be used as elective-slot identity.
  - Then retain raw cells, blank versus dash distinctions, source PDF references, and prerequisites longer than the legacy 255-character field allows.
- If importing fractional total units:
  - Then address the mismatch between numeric importer values and integer `tbl_subjects.units` before publishing. Do not silently truncate; `tbl_class_schedule.units` being a float does not fix subject storage.

### Versions and activation

- If following the October 12 latest-ID/status design request:
  - Then select the maximum `tbl_curriculum.id` per program among version mappings with `status = 1`. The user confirmed the ID, status meanings, inactive exclusion, and version-table status location. The follow-up migration and prepared reader implement this rule; see `MD/05_ERD_Review.md` and `docs/curriculum-erd.md`.
- If uploading another independent curriculum for the same program and effective year:
  - Then retain the user's V1 rule by adding an explicit series identity before applying revision uniqueness. The current `(course_id, effective_year, version_number)` unique constraint cannot represent this case.
- If effective year is unconfirmed:
  - Then preserve that state explicitly. The import accepts a blank year, while `curriculum_versions.effective_year` currently requires a value; a filename or approval date cannot supply it.
- If activating a curriculum:
  - Then set version eligibility according to the agreed permissions: `1` participates in the highest-curriculum-ID rule, `0` does not. No eligible record means no effective curriculum. This derived selection does not automatically change the existing host scheduling query.
  - Then ensure offering creation selects eligible subject rows through that policy. Keep historical `tbl_subjects.id`, `tbl_class_schedule.subject_code`, `schedid`, and related registration/grade references intact.
- If creating a revision:
  - Then create new revision membership/subject records according to the agreed design. Never reassign scheduled historical rows to the new curriculum or automatically rewrite schedule copies of titles and units.

### Storage engines and keys

- If adding FKs to legacy program, major, department, or schedule relationships:
  - Then reconcile key widths and signedness deliberately. Examples: `tbl_course.course_id` is signed bigint, but subject/major/course-file references are signed int; `tbl_major.major_id` is bigint, but profile/course-file references are int; schedule `subject_code` is bigint, while subject `id` is int.
- If modifying majors or course-file metadata:
  - Then account for their MyISAM engine, which does not enforce FKs or participate in InnoDB transaction rollback. New connecting tables alone do not make a foreign key to MyISAM enforceable. Any engine conversion requires an explicit migration and compatibility review.
- If deciding course type, variant, status, class type, laboratory type, or the meaning of `atl`:
  - Then use verified CAIS conventions. The schema defines types/defaults but does not establish the business meaning of numeric flags or codes.

## Sequences (Typical Flow)

The following is the intended integration sequence, not an implemented database importer:

1. Resolve a reference program to an existing CAIS program and optional major, or use an agreed program creation process.
2. Review a PDF checklist with source values and document provenance retained.
3. Save an independent curriculum series at V1 with subjects, elective membership, and source metadata; leave its version inactive until explicitly made eligible. Eligible records participate in the highest-curriculum-ID rule.
4. Let CAIS offering creation select eligible subjects for the required program/major and academic term using the agreed active-curriculum query.
5. Preserve existing class schedules and related records when publishing later revisions.

The missing backend scheduling query is needed to verify step 4, not to justify the existence of the known tables or prevent preparing additive schema changes. Existing private imports remain the persisted source until database publication is implemented.

## Diagram correction

The original proposed SVG was a design reference, not an exact copy of the supplied SQL. It omitted `tbl_subjects.curriculum_id`, showed an extra `effective_curricula.curriculum_id`, and displayed `effective_year` as varchar(255) instead of varchar(32). The newer `admissions---Copy (3).svg` removes the selection entity and puts status on the curriculum table; the user confirmed this location was a mistake and moved it to versions. Its detailed review is in `MD/05_ERD_Review.md`. `docs/curriculum-erd.md` now shows the revised schema applied by the October 12 follow-up migration, with the confirmed highest-eligible-curriculum-ID rule.
