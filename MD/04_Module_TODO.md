# Curriculum Module TODO

Frontend update (October 12): Laravel 10 + Blade + Tailwind + native JavaScript; Livewire is removed. See `MD/08_Native_JavaScript_Refactor.md` for current endpoints, requests, validation, and verification. Older verification counts below describe earlier checkpoints.

Prioritized work for the Laravel 10 curriculum module with Blade, Tailwind, and native JavaScript integrated into CLSU CAIS. Reviewed October 12, 2026.

This is a development roadmap. Checked items describe existing implementation; they do not imply production readiness or a fresh test run. Unchecked items are remaining work. The current scope is viewing, filtering, history, comparison, reviewed PDF imports, and manual V1 checklist entry.

## Files Used (Source of Truth)

Native frontend refactor completed October 12 (`MD/08_Native_JavaScript_Refactor.md`):

- [x] Replace Livewire components with Laravel controllers, Form Requests, Blade pages, and native JavaScript modules.
- [x] Use `fetch()` with `async`/`await`, session/CSRF protection, field errors, request cancellation, and separate extraction/save rate limits.
- [x] Preserve manual/PDF entry, unit totals, program/major selection, browsing, history, and comparison; remove Livewire, Alpine runtime bindings, and Axios.
- [ ] Verify visual and keyboard workflows in a connected host browser before release.

- Scope and database integration
  - `docs/curriculum-module.md`.
  - `MD/03_CAIS_Database_Map.md`.
  - `docs/curriculum-erd.md` and `docs/cais-existing-erd.md`.
  - `database/migrations/cais/2026_10_07_000001_add_curriculum_version_mapping.php`.
  - `app/Services/Curriculum/CaisCatalogReader.php`.
- Programs and imports
  - `database/imports/clsu-programs.json`.
  - `app/Console/Commands/PlanProgramImport.php`.
  - `MD/02_Curriculum_PDF_Import.md`.
  - `MD/06_Manual_Curriculum_Entry.md`.
  - `app/Services/Curriculum/ProgramOfStudyExtractor.php` and `CurriculumImportStore.php`.
- Browsing, access, and verification
  - `MD/01_Curriculum_Explorer.md`.
  - `app/Services/Curriculum/CatalogPage.php` and `app/Http/Controllers/CurriculumController.php`.
  - `app/Services/Curriculum/CatalogRepository.php` and `CatalogComparison.php`.
  - `app/Providers/AppServiceProvider.php` and `routes/web.php`.
  - `tests/Feature/CaisCatalogTest.php`, `CurriculumImportTest.php`, and `CurriculumExplorerTest.php`.
  - `tests/Unit/CatalogComparisonTest.php`.

## Existing implementation

- [x] Preserve the supplied inventory: 9 colleges, 39 departments, and 43 program entries, including majors/tracks.
- [x] Separate Program and Major/Track selection in manual/PDF entry, validate membership, and persist local grouping metadata while retaining all original inventory keys. See `MD/07_Program_Major_Selection.md`; authoritative CAIS mappings remain pending.
- [x] Provide one catalog with curriculum viewing, filters, searchable program/department dropdowns, and year/semester checklist grouping.
- [x] Provide subject searching, catalog-wide history, and curriculum comparison, including raw spelling, punctuation, case, and whitespace differences.
- [x] Import selectable-text PDFs with Smalot, select a program, detect Program of Study pages, and review/correct rows before saving.
- [x] Capture subject total units, lecture/laboratory cells, prerequisites, elective slots/options, source pages, and extraction warnings for supported layouts.
- [x] Save reviewed imports and full source PDFs privately; start each distinct upload at V1 and prevent exact PDF duplicates for the same program.
- [x] Enter Program of Study checklists manually for any supplied program, review semester/overall totals, and save independent V1 records in the same catalog with manual provenance. See `MD/06_Manual_Curriculum_Entry.md`.
- [x] Prepare a read-only program import planner and CAIS catalog reader.
- [x] Apply the additive version/active-selection schema and subject curriculum link; document original and module ERDs.
- [x] Review the October 12 replacement ERD and revise the target visual to remove the separate effective-curriculum entity; record discrepancies in `MD/05_ERD_Review.md`.
- [x] Confirm latest-ID/status semantics, replace `effective_curricula` through the October 12 follow-up migration, and update the prepared reader with regression tests. Highest `tbl_curriculum.id` per program among status-1 mappings is effective; status 0 is inactive. Applied locally; 13 CAIS tests / 92 assertions passed.

**Current persistence:** the catalog reads the imported BSIT reference, its labelled fictional comparison revision, and saved private PDF/manual JSON records. The prepared CAIS reader is not connected to the catalog, and saved curricula do not yet publish to CAIS tables or alter schedules.

## Priority 1 — Confirm CAIS integration details

### Confirmed subject table

- [x] Use `tbl_subjects` for the module's curriculum subject records. On October 11, 2026, the user relayed the project lead's permission to use this table. The existing configuration already targets it. This confirms the module's integration target; database publication is still to be implemented.

These answers are needed from the CAIS developer or authoritative backend code/populated reference records. Schema design and PDF improvements can continue while collecting them.

- [ ] Review the existing checklist controller/query for compatibility with the module's `tbl_subjects` records. This review can proceed alongside schema/publication work; selection of the module's subject table is settled.
- [ ] Inspect how a class offering is created. Confirm whether `tbl_class_schedule.subject_code` references `tbl_subjects.id`, where schedule titles/units come from, and how subject choices are filtered.
- [ ] Confirm how the implemented per-program highest-eligible-ID rule integrates with majors, academic terms, and continuing student cohorts. Document future-offering selection and how older curricula remain available when required.
- [ ] Map all 43 manifest entries to authoritative `tbl_course` and optional `tbl_major` IDs. Review tracks explicitly; do not automatically create 43 base-program rows.
- [ ] Confirm college IDs, department/program ownership, shared program arrangements, and required CAIS naming/status/type conventions.
- [ ] Identify the host CAIS route/layout, authenticated user model, and permissions for viewing, importing, and selecting an active curriculum.

**Completion evidence:** documented backend queries and reviewed program/major mappings, with candidate joins confirmed or corrected in both ERD references and generated visuals.

## Priority 2 — Complete the database design

Use the existing tables and additive attributes/connecting tables under the integration developer's authorization. Resolve these gaps before implementing publication.

- [ ] Define curriculum series identity so two independent uploads for the same program/effective year can both remain V1. Adjust the current program/year/version uniqueness accordingly.
- [ ] Define whole-program versus major-specific curriculum membership and active selection, including subjects shared across majors.
- [ ] Support an unknown effective year explicitly and reconcile the import's 40-character label limit with the current database's 32-character field. Do not substitute approval dates or filenames.
- [ ] Store checklist year/semester placement separately from the academic offering term (`semester_id`).
- [ ] Provide storage for lecture/lab credits, fractional total units, long prerequisites, elective slots/options and groups, and source ordering without truncation or invented values.
- [ ] Store source-document references, checksums, raw cells, review metadata, and import-to-CAIS mappings while retaining the complete private PDF and extraction.
- [ ] Review legacy key widths, signedness, indexes, and MyISAM tables before adding constraints; preserve existing subject and schedule identifiers.
- [ ] Implement the agreed additions through migrations, then update the database map and regenerate the module ERD.

**Completion evidence:** migrations on a representative schema copy can represent existing reviewed imports, independent V1 series, majors, unknown years, and source values without losing historical references.

## Priority 3 — Publish imports and programs into CAIS

Depends on the relevant mappings and schema decisions above.

- [ ] Implement program import execution after reviewing the planner's output. Reuse existing college/program/major IDs; create missing records only through the agreed mapping and required-value rules.
- [ ] Introduce the Eloquent models and relationships needed by the agreed database persistence. Use controllers and Form Requests for HTTP coordination and native JavaScript for frontend behavior.
- [ ] Implement validated, transactional curriculum publication with duplicate/concurrent-request protection, source references, and an explicit result for failed writes.
- [ ] Provide a repeatable migration/publication path for existing PDF and manual JSON records. Preserve IDs, reviewed values, manual provenance, original extraction/PDFs where present, and independent V1 identities; do not require re-entry or re-uploading.
- [ ] Connect the verified CAIS reader to the single catalog and reconcile published imports so one curriculum is not shown twice. Show database failures explicitly; do not silently switch to fixtures.
- [ ] Integrate the implemented latest-ID/status selection with the verified host offering-selection query and eligibility permissions. Preserve historical schedules. The separate selection table has been removed locally; see `MD/05_ERD_Review.md`.
- [ ] Keep the fictional BSIT comparison revision visibly labelled in testing and exclude it from official publication and the production catalog.

**Completion evidence:** a reviewed import survives an application restart, appears once in the database-backed catalog, supports filtering/comparison, and leaves historical schedules, registrations, and grades unchanged.

## Priority 4 — Improve imports across program formats

This work can proceed before database publication is connected.

- [ ] Collect representative Contents Noted PDFs from the different programs and record supported layouts and known failures.
- [ ] Extend Smalot header/column detection for actual failing formats, continued tables, wrapped titles/prerequisites, and elective sections; add real-document regression coverage for each correction.
- [ ] Reconcile extracted subject units with printed semester and overall totals, explaining discrepancies and keeping bracketed/excluded units and elective options distinct.
- [ ] Make review practical for long checklists: keep source-page references, missing fields, warnings, and editable values easy to locate; verify that required corrections cannot be bypassed.
- [x] Provide manual entry when document extraction is unreliable; manual records do not require a PDF or claim extracted provenance.
- [ ] Decide whether OCR or optional source-PDF attachment for manual entries is needed. Neither is currently implemented; retain the complete source and require review if added.

**Completion evidence:** reviewed samples from several programs extract correctly or fail with a clear recovery path, without silently changing source values.

## Priority 5 — Verify the integrated user workflow

- [ ] Verify combined college/program/department/year/version filters and searchable dropdowns against real mapped records, including empty results and unassigned metadata.
- [ ] Verify subject history across programs and effective years, spelling-level differences, repeated catalog codes, changed codes, and elective ambiguity. Similar titles must not silently establish identity.
- [ ] Verify latest revision per curriculum series separately from highest-eligible-curriculum-ID selection with real mapped records; independent V1 curricula must remain visible.
- [ ] Verify counters distinguish reference program entries, mapped CAIS programs/majors, and actual curriculum records.
- [ ] Review checklist, catalog, comparison, and import screens with users; check keyboard operation, focus/errors, responsive tables, and the shared CLSU palette.
- [ ] Move large-catalog filtering/pagination into database queries and limit comparison reads to the selected records when production volumes require it.

## Priority 6 — Prepare the module for CAIS deployment

- [ ] Integrate host authentication and permissions on routes and every state-changing HTTP endpoint; replace the local/testing-only import ability with CAIS authorization.
- [ ] Record who imported, published, or activated a curriculum and when, according to the host audit requirements.
- [ ] Define backups and restore procedures covering database records and retained private sources/manifests; rehearse recovery on a copy.
- [ ] Configure persistent private storage, cache locks, upload limits, and expired-draft scheduling for the actual hosting environment.
- [ ] Run focused tests for changed behavior, then the integration suite/build required for release. Exercise real MySQL/MariaDB constraints, concurrent publication, failed writes, permissions, and historical-reference preservation.
- [ ] Review dependency audit results and resolve release blockers within the agreed Laravel 10/native JavaScript constraints or raise a separate upgrade decision.
- [ ] Mount the module under the agreed CAIS routes/layout using the native JavaScript modules and shared Tailwind tokens; document deployment, migration, and recovery steps with the integration developer.

**Completion evidence:** an agreed staging checklist passes with realistic records and permissions, source files can be restored, and the CAIS developer verifies offering selection and historical records.

## Later scope — Requires a separate feature decision

- [ ] Define recording V2+ revisions and their relationship to an existing series. New independent PDF uploads and manual curricula start at V1.
- [ ] Clarify whether any OLOI approval status must be displayed or integrated. The approval process itself is outside the currently agreed module scope.

## Conditions (If / Then)

- If CAIS uses `tbl_class_schedule` to display checklists:
  - Then verify how that query consumes the module's `tbl_subjects` records and covers subjects not yet scheduled. Keep the confirmed module subject table as `tbl_subjects`.
- If a mapping, effective year, or source cell is unknown:
  - Then preserve that state and identify the decision needed; do not manufacture metadata.
- If publishing or activating a later curriculum:
  - Then preserve existing subject IDs, schedule IDs, registrations, grades, and the original source documents.
- If updating implementation:
  - Then update this checklist and the affected module documents in the same session; check an item only when its completion evidence exists.

## Sequences (Typical Flow)

1. Use the confirmed `tbl_subjects` target, review program/major mappings, and inspect host checklist/offering queries for compatibility.
2. Finalize the additive schema for series, majors, units, electives, and provenance.
3. Implement publication and migrate existing reviewed imports without re-uploading.
4. Connect the single catalog and highest-eligible-ID selection to the verified CAIS workflow.
5. Validate program PDFs and the integrated viewing/filtering/comparison experience.
6. Complete staging verification and deploy with the CAIS developer.

**Recommended next task:** design the remaining additive storage around `tbl_subjects` for independent curriculum series, major membership, units, electives, and provenance, while reviewing `curriculum:plan-program-import` results. Inspect the host checklist/offering queries in parallel so publication and scheduling use compatible mappings.
