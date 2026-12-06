# Curriculum per major: design

Date: 2026-12-06. Approach chosen by the developer: option 1, "pick by major, with a default for undecided students".

## Intent

A student should get the curriculum of their own major, not whichever major of their program was approved last.
Today CAIS picks "the highest usable `tbl_curriculum.id` per program" (rule confirmed Oct 12, 2026), and
`curriculum_versions` stores only the program (`course_id`). Once two majors of one program are approved, every
student of that program gets the newest one.

When students choose their major depends on the program (developer, Dec 6):
- BSEd: in first year. The local data agrees: BSEd, BSBA and BTLEd majors differ from year 1.
- BS Biology: in third year. Its three majors are identical through year 2, semester 1; year 2, semester 2 shares
  5 of 6 subjects.
- BSIT: in third year, but BSIT is one curriculum with both majors inside it (elective groups "MAJOR IN …"), saved
  without a major. The per-program rule already works for it.
- BS Math looks like a late choice too: its two majors differ in one year-1 subject and then match until year 3.

So students in a late-choice program have no major in years 1–2 and still need a curriculum.

## Goals
- A student with a major gets the newest usable curriculum of their program **and major**.
- A program saved without a major (BSIT, and every program without majors) works as today.
- For each program, the Super Admin can name the major whose curriculum students **without a major** follow.
- The CAIS reader marks the newest usable curriculum of **each major** as Active.
- The rule is written down, as code with tests and as SQL, for the CAIS developers who build the student side.

## Non-goals
- Assigning a curriculum to one student (the "assign from ID number" feature in MD/27 "Later").
- Changing CAIS's own tables (`tbl_curriculum`, `tbl_course`, `tbl_major`, `tbl_profile`) or CAIS's student pages.
  They are not in this repository.
- Merging late-choice programs into one curriculum (option 3) or computing shared years (option 2).
- Changing what approval, Reset to Draft or Delete do to `curriculum_versions.status`.

## Anti-goals (a failure even if it "works")
- A student with a declared major silently gets another major's curriculum.
- Students already on an earlier version are moved. "Newest usable" stays the rule for picking. Earlier versions stay
  usable (Dec 6 decision); keeping a student on their entry version remains CAIS's job.
- Majors are guessed from names. Only the `major_id` saved with each curriculum (from the program mappings) counts.

## Constraints
- `curriculum_versions` is this module's table (MD/guidelines/06), so it may gain a column. `tbl_*` tables may not
  change.
- Local `course_id`/`major_id` values come from the local reference seed. Real CAIS IDs are still pending (AGENTS.md).
  The design must use whatever IDs the mappings hold and must not hard-code any.
- Laravel 10, Blade, Tailwind, native ES modules. Record-level checks only in `AccessScope`. PSR-12.
- Running the migration on the local `admissions` database needs the developer's OK first (CLAUDE.md).

## Approaches considered
1. **Pick by major, with a default for undecided students (chosen).** Add the major to the version table, pick per
   program and major, and keep one setting per program naming the major that undecided students follow. Costs one
   setting per program. Relies on the early years matching across majors.
2. **Compute the shared years.** Undecided students see only the subjects every major shares. No setting, but CAIS
   must compute an overlap, and a renamed or moved subject quietly drops out.
3. **One curriculum with majors inside (like BSIT).** The per-program rule keeps working, but it no longer matches
   CHED's one document per major, the curricula need re-importing, and BSEd and BSBA would stay separate, so the
   system would mix two approaches.

## The rule

"Newest usable" means the highest `tbl_curriculum.id` among a group's `curriculum_versions` rows with
`status = 1` (unchanged from Oct 12). For a student in program P with major M (M may be empty):

1. M is set and P has a usable curriculum for M → the newest usable curriculum of (P, M).
2. Otherwise, if P has a usable curriculum saved **without** a major → the newest of those (BSIT, and programs
   without majors).
3. Otherwise, if M is empty and P has an undecided-student major D → the newest usable curriculum of (P, D).
4. Otherwise → no curriculum. A student with a declared major never falls through to another major.

## What gets built

**Data (CAIS connection, one migration)**
- `curriculum_versions.major_id`: nullable `bigInteger`, the same type as `curriculum_publications.major_id`. No
  foreign key, because `tbl_major` is MyISAM and legacy major IDs are not guaranteed unique (see the Oct 19
  migration's comment).
- Add the index `(course_id, major_id, status, curriculum_id)`. The old `(course_id, status, curriculum_id)` index
  stays: the hand-built test schemas lack it, Laravel 10 cannot check whether an index exists before dropping it,
  and keeping it costs nothing.
- Backfill: set each existing row's `major_id` from `curriculum_publications.major_id` with the same `curriculum_id`.
  Rows with no publication (older CAIS data in other copies) keep `major_id` empty, so they count as "saved without
  a major" (step 2), which is how they behave today.
- New table `curriculum_undecided_majors`: `id`, `course_id` (unique), `major_id`, `set_by` (user ID as a string,
  like the change log), timestamps. No row means "students without a major get no curriculum" (step 3 skipped).
- `down()` drops the table, then the new index, then the column.

**Code**
- `Publisher::publish()` writes `major_id` (the plan's `majorId`) into the new `curriculum_versions` row.
- A new service, `App\Services\Curriculum\Catalog\EffectiveCurricula`, holds the rule:
  - `forStudent(int $courseId, ?int $majorId): ?int` returns a curriculum ID, following steps 1–4;
  - one query helper gives "newest usable per (course, major)", used by the reader and the admin page.
- `CaisCatalogReader` marks Active per (course, major) instead of per course. Programs without majors look the same
  as today. This reader is prepared for the CAIS link-up; the catalog users see today reads the module's own records
  and has no Active flag, so nothing on screen changes yet. While the new column is missing, the reader reports
  "apply the major migration", the same way it reports a missing status column.
- The catalog's "Active curriculum" scope description (`curricula.blade.php:384`) says "per program and major".
- Admin page **"Students without a major"**:
  - It lists each program that has module curricula for two or more different majors. "Module curricula" means
    publications that are not removed plus open proposals, because BS Math, BTLEd and BSEd exist only as proposals
    so far. Locally that is BSBA, BS Biology, BS Math, BTLEd and BSEd.
  - Per program: a choice of those majors, or "None: students without a major get no curriculum".
  - It shows what undecided students get today, for example "Biotechnology, Version 1", or "nothing usable yet"
    when the chosen major has no usable curriculum.
  - Saving checks that the major belongs to that program (`tbl_major.course_id`) and has a module curriculum.
  - Access: the existing `curricula.manage-version` permission (Super Admin), with the `curriculum-save` throttle,
    like the version setting. My call: it decides which curriculum CAIS uses, like a version number does.

**Docs**
- `docs/curriculum-erd.md`: the new rule, the column, the table and the SQL the CAIS developers can use for steps 1–4.
- MD/28, MD/26 (the new admin page), MD/31 (who may use it), `MD/Codebase_Explained.md` (Active, the table list) and
  `docs/curriculum-module.md` (Dec 6 entry).
- AGENTS.md: "major-aware database selection remain pending" becomes done, pointing at the ERD doc.

## Tests (each fails before the change)
- `forStudent`, for each case:
  - two majors approved: each major gets its own curriculum;
  - an older and a newer approved version of one major: the newer;
  - a major with nothing usable: no curriculum, even when another major is usable;
  - a program saved without a major: every student gets it, with or without a major;
  - no major and an undecided major set: that major's newest usable curriculum;
  - no major and nothing set: no curriculum.
- Catalog: two approved majors of one program are both Active.
- Publisher: a published major curriculum's version row carries its `major_id`.
- Migration: the backfill copies `major_id` from the publications.
- Admin page:
  - a Super Admin can set and clear the major;
  - OAD Admin and OLOI are refused;
  - a major of another program is refused;
  - a major with no curriculum is refused.

## Left to the builder
- Column and index names beyond those above, the route paths, and where the page is linked from (next to the
  other Super Admin tools is fine).
- Whether the page is a plain form or uses an ES module, following the existing admin pages.

## Data check for the developer (not blocking)
- Biology year 2, semester 2 differs in one subject between majors. If undecided students follow one major, that
  subject may not count for students who later pick another major. Check the PDFs before choosing.
