# Pre-existing CAIS ERD (crow's foot notation)

Original CAIS tables relevant to curriculum integration, verified by comparing `admissions - Copy.sql` with `admissions (2).sql` on October 10, 2026. These diagrams show the original structure before `curriculum_versions`, `effective_curricula`, and `tbl_subjects.curriculum_id` were added. Only relevant columns are shown. See `MD/03_CAIS_Database_Map.md` for table provenance and integration findings.

## Visual diagram

[Open the zoomable ERD](diagrams/cais-existing-erd.html) or [open/download the SVG](diagrams/cais-existing-erd.svg). The viewer works locally without external dependencies and provides zoom, fit-width, and SVG download controls. Tables repeated between panels provide context; there are 15 distinct tables.

![Pre-existing CAIS tables with crow's foot relationships](diagrams/cais-existing-erd.svg)

The Mermaid definitions below supply the table fields for the visual. Regenerate both artifacts after changing the definitions or the layout in `scripts/docs/render-cais-erd.mjs`:

```sh
node scripts/docs/render-cais-erd.mjs
```

The generator reads the shared CLSU color tokens from `resources/css/app.css`. Connector routing is explicitly laid out in the generator and must be updated if relationships change. Every dashed connector represents a candidate join; tables without confirmed joins remain separate.

## Reading the relationships

- `||`: exactly one; `o|`: zero or one; `o{`: zero or many.
- Every line below is labelled **candidate**: the original SQL declares no FKs among these selected tables. Matching columns suggest application joins, but the backend queries and populated records have not confirmed them.
- Parent ends use `o|` because the database allows missing/unmatched references. This does not define a new business rule allowing an orphan record.
- Dotted lines are Mermaid's non-identifying relationship notation; dots alone do not communicate whether a FK is enforced. Use the **candidate** labels and this explanation.
- `PK` labels actual primary keys. Candidate reference columns are deliberately not labelled `FK`.
- Signed integer/bigint mismatches in candidate joins are preserved from the original schema.

## Programs, majors, subjects, and scheduled offerings

```mermaid
erDiagram
    direction LR
    tbl_college o|..o{ tbl_course : "candidate college_id"
    tbl_college o|..o{ tbl_department : "candidate college_id"
    tbl_course o|..o{ tbl_major : "candidate course_id"
    tbl_course o|..o{ tbl_course_file : "candidate course_id"
    tbl_major o|..o{ tbl_course_file : "candidate major_id"
    tbl_course o|..o{ tbl_subjects : "candidate course_id"
    tbl_department o|..o{ tbl_subjects : "candidate dept_id"
    tbl_subjects o|..o{ tbl_class_schedule : "candidate id to subject_code"
    tbl_course o|..o{ tbl_class_schedule : "candidate course_id"
    tbl_semester o|..o{ tbl_class_schedule : "candidate semester_id"

    tbl_college {
        int college_id PK
        varchar college_name
        varchar college_desc
    }
    tbl_department {
        bigint dept_id PK
        int college_id
        varchar dept_name
        varchar dept_desc
        int status
    }
    tbl_course {
        bigint course_id PK
        int college_id
        varchar course_name
        varchar course_desc
        varchar course_type
        tinyint course_variant
        int course_status
    }
    tbl_major {
        bigint major_id PK
        int course_id
        text name
        tinyint status
    }
    tbl_course_file {
        bigint course_file_id PK
        int course_id
        int major_id
        int sem_num
        int year_level
        int regular_units
    }
    tbl_subjects {
        int id PK
        int college_id "Nullable"
        int dept_id "Nullable"
        int course_id "Nullable"
        int semester_id "Nullable"
        varchar code "Printable catalog code"
        text description
        int units
        varchar year "Checklist placement"
        varchar semester "Checklist placement"
        varchar pre_req_subject
        varchar pre_req_unit
    }
    tbl_class_schedule {
        varchar schedid PK
        bigint subject_code "Candidate subject ID, not printable code"
        int course_id
        bigint semester_id
        varchar cat_no "Printable catalog number"
        text subject_title
        float units
        varchar time
        varchar day
        varchar room
        varchar section
        int department_id
        int no_of_slot
        varchar lec_schedid "Nullable lecture offering reference"
        int year_level
    }
    tbl_semester {
        int semester_id PK
        varchar semester_name
        int semester_number
        varchar semester_year
        int semester_status
    }
```

One program can have multiple majors and multiple subject rows under the candidate joins. `tbl_major` and `tbl_course_file` use MyISAM; the other tables above use InnoDB. Neither subjects nor schedules has a `major_id` column. The schema therefore does not express which subject checklist belongs to a particular major.

The schedule stores its own catalog number, title, and units alongside offering details. The schema does not prove whether CAIS copies those fields when creating an offering, synchronizes them later, or filters subjects through an active curriculum. Do not infer those behaviors from the diagram.

## Student program/major and schedule references

```mermaid
erDiagram
    direction LR
    tbl_course o|..o{ tbl_profile : "candidate course_id"
    tbl_major o|..o{ tbl_profile : "candidate major_id"
    tbl_class_schedule o|..o{ tbl_registration : "candidate schedid"
    tbl_class_schedule o|..o{ tbl_grades : "candidate schedid"

    tbl_course {
        bigint course_id PK
        varchar course_desc
    }
    tbl_major {
        bigint major_id PK
        int course_id
        text name
    }
    tbl_profile {
        bigint profile_id PK
        varchar user_id
        bigint course_id
        int major_id "Nullable"
        int year_level
        varchar section
    }
    tbl_class_schedule {
        varchar schedid PK
        bigint subject_code
        bigint semester_id
    }
    tbl_registration {
        bigint registration_id PK
        varchar user_id
        int semester_id
        varchar schedid
        int status
    }
    tbl_grades {
        bigint grade_id PK
        varchar user_id
        bigint semester_id
        varchar subject
        varchar schedid "Nullable"
        varchar units
        varchar grades
    }
```

Student identity joins are outside this focused diagram; it does not declare `tbl_profile.user_id` unique or invent a direct registration/profile FK. Existing schedules may be referenced by registration and grade records, which is why publishing a curriculum revision must preserve historical identifiers.

## Original curriculum and section tables without confirmed joins

These are pre-existing tables too. They are shown without relationship lines where selecting a target would require an unsupported assumption.

```mermaid
erDiagram
    tbl_curriculum {
        int id PK
        varchar code "Nullable"
        date approved_date "Nullable"
        timestamp created_at "Nullable"
        timestamp updated_at
    }
    tbl_section {
        bigint section_id PK
        varchar section_name
        int section_capacity
        int college_id
        text schedule_remarks
    }
    tbl_section_subjects {
        int id PK
        int semester_id
        varchar section_name
    }
    tbl_section_subjects_list {
        int id PK
        int section_id "Target not confirmed"
        int subject_id "Candidate tbl_subjects.id"
    }
```

The original `tbl_curriculum` has no declared link to `tbl_subjects`. That link was added by this module, so it belongs in `docs/curriculum-erd.md`, not the original-table diagram. `tbl_section_subjects_list.section_id` might identify `tbl_section.section_id` or `tbl_section_subjects.id`; the original SQL does not settle this.

## Additions excluded from these diagrams

| Addition | Provenance |
| --- | --- |
| `curriculum_versions` | Created by `2026_10_07_000001_add_curriculum_version_mapping.php`. |
| `effective_curricula` | Created by the same module migration. |
| `tbl_subjects.curriculum_id` and its FK/index | Added to the pre-existing subject table by the same migration. |

The original dump contains 108 tables in total. These diagrams cover the 15 original tables discussed in the database review, not unrelated admissions, fees, authentication, or geographic tables. They describe existing schema and candidate relationships; no migration or data change is performed by creating this document.
