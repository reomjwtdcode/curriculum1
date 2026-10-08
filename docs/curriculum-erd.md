# Curriculum ERD (crow's foot notation)

Verified against the local `admissions` database on October 7, 2026. This shows the core applied schema and its declared foreign keys. Only relevant columns are shown. The current catalog screen reads the imported BSIT JSON dataset and, since October 8, saved PDF imports from private module storage while the CAIS checklist query is being confirmed. PDF importing did not alter this database schema; see `MD/02_Curriculum_PDF_Import.md`.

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

The existing `tbl_subjects.course_id` is used by the reader as a program reference but has no declared foreign key in this schema; it is not drawn as an enforced relationship. College, department, schedule, and major tables are outside this focused diagram. The actual CAIS checklist query, and database storage for separate lecture/laboratory units and elective slots/options, remain to be confirmed or extended before a complete production checklist import.

Each uploaded document currently creates an independent curriculum at version 1, using a reference-manifest program key. Multiple independent V1 uploads for the same program/year require an explicit series mapping before publication into the database constraint above. Private import manifests and source PDFs are files, not additional relational tables, so they are not drawn as database entities here.
