# Curriculum ERD (crow's foot notation)

The original CAIS tables are documented separately in `docs/cais-existing-erd.md`. Comparison with the original dump confirms that `tbl_course`, `tbl_curriculum`, and `tbl_subjects` predate this module; only `curriculum_versions`, `effective_curricula`, and `tbl_subjects.curriculum_id` are additions in the diagram below. See `MD/03_CAIS_Database_Map.md` for the full provenance of the relevant tables.

For the October 10 review of the user-confirmed CAIS schema, including `tbl_major`, `tbl_course_file`, `tbl_class_schedule`, program/major membership, and candidate joins that lack declared FKs, see `MD/03_CAIS_Database_Map.md`. The diagram below intentionally shows the enforced curriculum mapping, rather than presenting inferred scheduling joins as constraints. The user's proposed SVG differs from the SQL in several columns; the review records those differences.

Verified against the local `admissions` database on October 7, 2026. This shows the core applied schema and its declared foreign keys. Only relevant columns are shown. The current catalog screen reads the imported BSIT JSON dataset and, since October 8, saved PDF imports from private module storage while the CAIS checklist query is being confirmed. PDF importing did not alter this database schema; see `MD/02_Curriculum_PDF_Import.md`.

## Visual module integration ERD

The project lead's permission to use `tbl_subjects` was relayed on October 11, 2026. This confirms the module's subject-table target shown here; it does not change the applied constraints or confirm the candidate scheduling joins. Database publication remains pending.

[Open the zoomable module ERD](diagrams/curriculum-module-erd.html) or [open/download the SVG](diagrams/curriculum-module-erd.svg).

![CAIS with the curriculum module in crow's foot notation](diagrams/curriculum-module-erd.svg)

The visual highlights the two added tables with gold headers and the added `tbl_subjects.curriculum_id` column with a yellow row. Green headers identify pre-existing CAIS tables. Solid green connectors represent declared FKs; dashed gray connectors represent candidate host joins. These visual line styles communicate constraint certainty, not identifying versus non-identifying relationships.

The first panel shows the applied mapping below. The second adds existing programs, majors, subjects, terms, schedules, registrations, and grades for context, using fields from `docs/cais-existing-erd.md`. A third panel records current private-file persistence and pending publication/scheduling work; it does not invent relational import tables or imply that active selection already changes CAIS offering queries.

Regenerate the SVG and self-contained HTML viewer with:

```sh
node scripts/docs/render-curriculum-erd.mjs
```

`scripts/docs/render-curriculum-erd.mjs` reads the table definitions in these two ERD references and the shared CLSU tokens in `resources/css/app.css`. Update its explicit connector layout if relationships change. No database writes or external services are involved.

## Applied foreign-key mapping

```mermaid
erDiagram
    tbl_course ||..o{ curriculum_versions : has
    tbl_curriculum ||..o{ curriculum_versions : "is mapped by"
    tbl_curriculum o|..o{ tbl_subjects : contains
    curriculum_versions ||..o| effective_curricula : "is selected as active"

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
    }

    effective_curricula {
        bigint course_id PK,FK "Part of composite FK to curriculum_versions"
        bigint curriculum_version_id FK "Part of same composite FK"
    }
```

## Reading the diagram

- `||`: exactly one.
- `o|`: zero or one.
- `o{`: zero or many (the branching end is the crow's foot).
- Dotted lines represent non-identifying relationships; these are declared database foreign keys, not tentative links.
- PK: primary key. FK: foreign key.

One program can have many version mappings. Every mapping belongs to exactly one program and one curriculum record. A curriculum can contain many subject rows; a subject's curriculum link can remain null until mapped. A version can be selected as active at most once, and `effective_curricula.course_id` permits at most one active selection per program.

## Constraints not expressed by individual field labels

- `curriculum_versions`: unique `(curriculum_id, course_id)`.
- `curriculum_versions`: unique `(course_id, effective_year, version_number)`.
- `curriculum_versions`: unique `(course_id, id)` supports the composite reference.
- `effective_curricula.(course_id, curriculum_version_id)` references `curriculum_versions.(course_id, id)`. This prevents selecting another program's version.

In this implementation, a new revision of the same program needs its own `tbl_curriculum` record and subject rows. The old rows retain their IDs for history and scheduling references. `tbl_curriculum` is therefore not a single parent record shared by all revisions of a program.

Existing tables: `tbl_course`, `tbl_curriculum`, and `tbl_subjects`. New tables: `curriculum_versions` and `effective_curricula`. The only added column in an existing table is `tbl_subjects.curriculum_id`.

The existing `tbl_subjects.course_id` is used by the reader as a program reference but has no declared foreign key in this schema; it is not drawn as an enforced relationship. College, department, schedule, and major tables are outside the focused Mermaid mapping. The visual's second panel includes selected scheduling/major context as candidate joins; the full original-table reference remains in `docs/cais-existing-erd.md`. The actual CAIS checklist query, and database storage for separate lecture/laboratory units and elective slots/options, remain to be confirmed or extended before a complete production checklist import.

Each uploaded document currently creates an independent curriculum at version 1, using a reference-manifest program key. Multiple independent V1 uploads for the same program/year require an explicit series mapping before publication into the database constraint above. Private import manifests and source PDFs are files, not additional relational tables, so they are not drawn as database entities here.
