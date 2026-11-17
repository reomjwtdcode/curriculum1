# OAD Checklist Download Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a downloadable OAD Checklist PDF next to the existing (renamed) Program of Study PDF. OAD (Admin) can enter a BOR Resolution No. and form code per approved curriculum. Only Admin and assigned Chairs can download.

**Architecture:**
- A new `curriculum_oad_details` table (CAIS connection) holds the two OAD values per approved record. The catalog loader attaches them to each curriculum as `oad_details`.
- A pure row builder (`OadChecklistRows`) turns the saved subjects into year/semester tables with the NSTP rule. `OadChecklistPdf` renders them with Dompdf.
- Both PDF services share one helper for record lookup, Dompdf options and filenames.

**Tech Stack:** Laravel 10, Blade, Dompdf, spatie/laravel-permission, PHPUnit with smalot/pdfparser.

**Spec:** `docs/superpowers/specs/2026-11-17-oad-checklist-design.md`

## Global Constraints

- PHP 8.4 via Herd: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan ...`. PSR-12.
- Record-level checks only in `app/Services/Curriculum/Access/AccessScope.php`. Routes keep coarse guards.
- **Do not run any migration on the real database, and never `cache:clear` or `migrate:fresh`.** Tests use in-memory SQLite (`tests/TestCase.php`).
- **Do not commit.** The user commits only when they ask, directly on `main`.
- Dompdf options are the same as today: remote, PHP and JS disabled, `chroot` = `public_path('images')`, DejaVu Sans.
- Copy is fixed by the spec:
  - Buttons: `Download Program of Study (PDF)`, `Download OAD Checklist (PDF)`.
  - Status: `OAD details pending` / `OAD details complete`.
  - Placeholders: `BOR Res. No. ________`, `Effective SY ________`, `Form code pending`.
  - Footer right: `Not valid without seal or with erasure or alteration.`
- Filenames: `{slug}-v{version}-program-of-study.pdf`, `{slug}-v{version}-oad-checklist.pdf`. The slug is `Str::slug(base_program_name ?? program_name)`, cut to 100 characters.
- Test command: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact` (add `--filter=Name` for one test).

## Review Focus

1. **NSTP code variants** (`nstp 1100`, ` NSTP1200`, `NSTP`): all must be bracketed and excluded. A code like `NSTPX` is also excluded (prefix rule as specified). Covered in Task 3.
2. **Text that looks like markup** in the BOR number or form code (`<b>43</b>`) must print literally in the PDF and be escaped on the page. Covered in Tasks 2 and 4.
3. **OLOI direct URL**: OLOI typing `/curricula/{id}/download/oad-checklist` gets 403 even though they can view the record. Covered in Task 1.
4. **A revision approved after OAD filled the old version** starts pending: the new record_id has no row. Covered in Task 2.
5. **Whitespace-only input** (`"   "`) saves as empty (null), so the status stays pending instead of looking complete. Covered in Task 2.

---

### Task 1: Download access, Program of Study rename, shared PDF helper

**Files:**
- Modify: `app/Services/Curriculum/Access/AccessScope.php:140-147` (`canDownload`)
- Create: `app/Services/Curriculum/Export/PdfSupport.php`
- Modify: `app/Services/Curriculum/Export/ChecklistPdf.php` (use `PdfSupport`; new filename)
- Modify: `resources/views/curriculum/shared/catalog/curricula.blade.php:47-49` (button label)
- Modify: `tests/Feature/CurriculumDownloadTest.php` (replace `test_all_roles_download_approved_curricula_and_see_the_action`; update the label in `test_unapproved_records_and_proposals_are_never_downloadable`)

**Interfaces:**
- Produces: `PdfSupport::approvedRecord(string $id): array` returns `['catalog' => array (decorated), 'record' => array]`. It aborts 503 when the catalog is unavailable, 404 when unknown, and runs `Gate::authorize('download-curriculum', [$record])`.
- Produces: `PdfSupport::dompdf(): \Dompdf\Dompdf` (A4, the options above).
- Produces: `PdfSupport::filename(array $record, string $kind): string` → `{slug}-v{version}-{kind}.pdf`.
- Produces: `AccessScope::canDownload()` rule = approved, not a proposal, `canView`, **and** `$user->hasAnyRole([Roles::ADMIN, Roles::CHAIR])`.

- [ ] **Step 1: Write the failing tests** in `CurriculumDownloadTest`:
  - `test_admin_and_chairs_download_the_program_of_study_and_see_the_action`: for CHAIR and ADMIN, assert:
    - the page shows `download>Download Program of Study (PDF)`;
    - the download returns 200;
    - `Content-Disposition` contains `bachelor-of-science-in-information-technology-v1-program-of-study.pdf`.
    - Keep the existing content assertions from the old test.
  - `test_oloi_views_but_cannot_download`: as OLOI, assert:
    - the page is 200 and `assertDontSee('Download Program of Study (PDF)')`;
    - `GET /curricula/{id}/download` returns 403.
  - In `test_unapproved_records_and_proposals_are_never_downloadable`, replace the `Download checklist (PDF)` text with `Download Program of Study (PDF)`.
- [ ] **Step 2: Run** `... artisan test --compact --filter=CurriculumDownloadTest`. Expected: the two new tests FAIL (old label, OLOI gets 200).
- [ ] **Step 3: Implement.**
  - Add the role condition to `canDownload`.
  - Create `PdfSupport` by moving the lookup and Dompdf setup out of `ChecklistPdf::make()`.
  - `ChecklistPdf` calls `PdfSupport` and uses kind `program-of-study`.
  - Rename the button.
- [ ] **Step 4: Run** the filter again, then the full suite. Expected: PASS. Fix any other test that asserted the old label or filename (search `Download checklist` and `-checklist.pdf` under `tests/`).

### Task 2: OAD details storage, Admin form and status

**Files:**
- Create: `database/migrations/cais/2026_11_17_000002_create_curriculum_oad_details.php`
- Create: `app/Models/Cais/OadDetail.php` (extends `CaisModel`, table `curriculum_oad_details`, fillable `record_id, bor_resolution, form_code, updated_by`)
- Modify: `tests/TestCase.php:158` (require the new migration in `createCaisTables()`)
- Modify: `app/Services/Curriculum/Access/Roles.php` (Admin gets `curricula.manage-oad-details`)
- Modify: `app/Services/Curriculum/Access/AccessScope.php` (add `canManageOadDetails`)
- Modify: `app/Policies/CurriculumPolicy.php` (add `manageOadDetails`)
- Modify: `app/Providers/AppServiceProvider.php` (`Gate::define('manage-oad-details', [CurriculumPolicy::class, 'manageOadDetails'])`)
- Create: `app/Services/Curriculum/Export/OadDetailsService.php`
- Create: `app/Http/Requests/Curriculum/OadDetailsRequest.php`
- Create: `app/Http/Controllers/Curriculum/Admin/OadDetailsController.php`
- Modify: `routes/web.php` (next to the version route, line 41)
- Modify: `app/Services/Curriculum/Catalog/SavedCurricula.php` (attach `oad_details` in `addTo`)
- Create: `resources/views/curriculum/shared/catalog/partials/oad-details.blade.php` (Admin form, styled like `version-controls.blade.php`)
- Create: `resources/views/curriculum/shared/catalog/partials/oad-status.blade.php`
- Modify: `resources/views/curriculum/shared/catalog/curricula.blade.php` (include both partials)
- Test: `tests/Feature/OadDetailsTest.php`

**Interfaces:**
- Table `curriculum_oad_details`:
  - `id`;
  - `record_id` string(80) unique, FK → `curriculum_publications.record_id`, cascade on delete;
  - `bor_resolution` string(100) nullable;
  - `form_code` string(191) nullable;
  - `updated_by` string(64) nullable;
  - timestamps.
- `AccessScope::canManageOadDetails(?User $user, CurriculumRecord|array $record): bool` = the user has `curricula.manage-oad-details` and `canDownload($user, $record)`.
- `OadDetailsService::save(string $id, ?string $bor, ?string $formCode, string $actorId): void`:
  - finds the non-removed `CurriculumPublication` by `record_id` (404 otherwise);
  - runs `Gate::authorize('manage-oad-details', [$publication->record()])`;
  - calls `updateOrCreate` on `OadDetail`.
- Route `PUT /curricula/{curriculum}/oad-details`, name `curricula.oad-details.update`, middleware `can:curricula.manage-oad-details`, `throttle:curriculum-save`.
- `OadDetailsRequest` rules:
  - `bor_resolution`: `nullable|string|max:100`;
  - `form_code`: `nullable|string|max:191`.
  - The global `ConvertEmptyStringsToNull` and `TrimStrings` middleware already turn `"   "` into null. Confirm this in the test.
- The controller redirects (or returns `ModuleResponse` for JSON) to `curricula.index?curriculum={id}&scope=all` with flash `curriculum-success` = `OAD details saved.` This is the same pattern as `VersionController`.
- Each catalog curriculum gets `'oad_details' => ['bor_resolution' => ?string, 'form_code' => ?string, 'complete' => bool]`:
  - `complete` is true when both values are non-null;
  - load all `OadDetail` rows once, keyed by `record_id`.
- Page:
  - `oad-status` shows inside `@can('download-curriculum', [$selectedCurriculum])`;
  - text is `OAD details complete`, or `OAD details pending` plus `Missing: BOR Resolution No.` and/or `Missing: form code`.
  - `oad-details` shows inside `@can('manage-oad-details', [$selectedCurriculum])`, after the version controls.

- [ ] **Step 1: Write failing tests** in `OadDetailsTest` (set up an approved record like `CurriculumDownloadTest::setUp`):
  - `test_new_approved_record_shows_pending_status_to_chair_and_admin`: shows `OAD details pending`, `Missing: BOR Resolution No.` and `Missing: form code`.
  - `test_admin_saves_details_and_status_becomes_complete`:
    - PUT `bor_resolution=43-2024` and `form_code=ACA.OAD.YYY.F.183 (Revision No. 0; August 12, 2024)` → redirect;
    - the page shows `OAD details complete`;
    - the `OadDetail` row has `updated_by` = the user id.
  - `test_whitespace_only_values_save_as_empty_and_stay_pending`.
  - `test_markup_in_details_is_escaped_on_the_page`: saving `<b>43</b>` makes the page show `&lt;b&gt;43&lt;/b&gt;`.
  - `test_chair_and_oloi_cannot_save_details`: the PUT returns 403 for both, and neither page shows the form (assert no `curricula.oad-details.update` URL).
  - `test_oloi_does_not_see_the_status`.
  - `test_details_belong_to_one_version`:
    - save details on the record;
    - create a second approved record in the same series (reuse the helper existing revision tests use, e.g. search `revisions.store` in `tests/Feature`);
    - the second record shows pending.
  - `test_proposals_and_unknown_ids_cannot_get_details`: PUT on a proposal id returns 404, and on `manual-ffff…` returns 404.
- [ ] **Step 2: Run** `--filter=OadDetailsTest`. Expected: FAIL (route not defined).
- [ ] **Step 3: Implement** the files listed above.
- [ ] **Step 4: Run** `--filter=OadDetailsTest`, then the full suite. Expected: PASS.

### Task 3: OAD Checklist rows (NSTP rule and totals)

**Files:**
- Create: `app/Services/Curriculum/Export/OadChecklistRows.php`
- Test: `tests/Unit/OadChecklistRowsTest.php`

**Interfaces:**
- `OadChecklistRows::build(array $subjects): array`. `$subjects` are one curriculum's saved rows. It returns:
  - `'years'` => list of `['label' => 'FIRST YEAR', 'semesters' => list of ['label' => 'First Semester', 'rows' => list of row, 'total' => int|float, 'has_missing_units' => bool]]`;
  - `'total_units'` => int|float, and `'has_missing_units'` => bool;
  - `'elective_groups'` => list of `['label' => string, 'rows' => list of row]`.
- A row is `['code' => ?string, 'title' => ?string, 'units' => string, 'prerequisites' => ?string, 'non_credit' => bool]`.
  - `units` is the display text: `'[3]'` for non-credit rows, `'3'` otherwise, `''` when null.
- `OadChecklistRows::isNonCredit(?string $code): bool` → `str_starts_with(strtoupper(ltrim((string) $code)), 'NSTP')`.
- Rules:
  - Checklist rows are those whose `entry_type` is not `Elective option`. Sort them by year, semester, then `position ?? code`, the same as `CatalogExplorer::groupChecklist`.
  - Ordinal year labels: `FIRST` … `FIFTH YEAR`. A missing year is `UNASSIGNED YEAR`.
  - Semester labels: 1 → `First Semester`, 2 → `Second Semester`, 3 → `Mid Year / Summer`, otherwise `Unassigned Semester`.
  - Totals skip non-credit rows. A counted row with null units sets `has_missing_units`.
  - Elective group label: `elective_group`, prefixed with `specialization: ` when a specialization is set. A missing group is `Unassigned elective group`.

- [ ] **Step 1: Write failing tests:**
  - `test_nstp_units_are_bracketed_and_left_out_of_totals`. It uses rows from the reference first-year first semester:
    - six 3-unit courses, `PATHFIT 1` = 2, `NSTP 1100` = 3.
    - The semester total is `20` and the NSTP row's `units` is `'[3]'`.
  - `test_nstp_code_variants_are_non_credit`: `nstp 1100`, `  NSTP1200` and `NSTP` are non-credit; `INTECH 1100` is not.
  - `test_grand_total_skips_nstp_and_elective_options`:
    - year 1, semesters 1 and 2, each holding the same 20-credit set as the first test (NSTP 1100 in semester 1, NSTP 1200 in semester 2);
    - plus one `Elective option` row of 3 units;
    - `total_units` = 40.
  - `test_missing_units_are_flagged_not_invented`: one counted row with `units` null → `has_missing_units` true, and its display is `''`.
  - `test_year_and_semester_labels`: year 2, semester 3 → `SECOND YEAR` / `Mid Year / Summer`.
- [ ] **Step 2: Run** `--filter=OadChecklistRowsTest`. Expected: FAIL (class not found).
- [ ] **Step 3: Implement** `OadChecklistRows`.
- [ ] **Step 4: Run** the filter. Expected: PASS.

### Task 4: OAD Checklist PDF, seal, route and button

**Files:**
- Create: `public/images/clsu-seal.png`.
  - Crop the round seal from `public/images/clsu-pdf-letterhead.jpeg` (left edge, roughly the first 255×255 px; check by viewing the result).
  - Use a one-off PHP GD script kept in the scratchpad, not the repo.
- Create: `app/Services/Curriculum/Export/OadChecklistPdf.php`
- Create: `app/Services/Curriculum/Export/OadPageFrame.php`
- Create: `resources/views/curriculum/shared/catalog/oad-pdf.blade.php`
- Modify: `app/Http/Controllers/Curriculum/Shared/CatalogController.php` (add `downloadOadChecklist`; share the response headers with `download`)
- Modify: `routes/web.php` (after line 46)
- Modify: `resources/views/curriculum/shared/catalog/curricula.blade.php` (second button inside the same `@can`)
- Test: `tests/Feature/OadChecklistPdfTest.php`

**Interfaces:**
- Consumes: `PdfSupport` (Task 1), `oad_details` on the record (Task 2), `OadChecklistRows::build` (Task 3).
- `OadChecklistPdf::make(string $id): PdfDocument`. Filename `PdfSupport::filename($record, 'oad-checklist')`.
- `OadPageFrame::draw(\Dompdf\Dompdf $pdf, ?string $formCode): void`. It writes on every page:
  - bottom left: the form code, or `Form code pending`;
  - bottom right: `Not valid without seal or with erasure or alteration.`;
  - italic 7pt.
- Route `GET /curricula/{curriculum}/download/oad-checklist`, name `curricula.download.oad`, `throttle:20,1`.
- Button `<a class="button-secondary" href="{{ route('curricula.download.oad', …) }}" download>Download OAD Checklist (PDF)</a>`.

The view lays out the form from the spec, section 5:
- **Header:** the seal, then `Republic of the Philippines` / `CENTRAL LUZON STATE UNIVERSITY` / `Science City of Muñoz, Nueva Ecija` / `OFFICE OF ADMISSIONS`.
- **Title:** `CHECKLIST - {strtoupper(base_program_name ?? program_name)}`, then `MAJOR IN {strtoupper(major_name)}` when the record has a major.
- **BOR line:** `(BOR Res. No. {bor or ________}; Effective SY {effective_year or ________})`.
- **Body:** year and semester tables with columns Units, Grade (blank underline) and Prerequisite. The semester total sits under Units.
- **Bottom:** `Name: ____`, `Total No. of Units: {total}` (with `Some units not recorded` when flagged), `Prepared by: ____ Records-in-Charge`.
- **Blank lines:** `TOTAL NO. OF SUBJECTS PASSED`, `TOTAL NO. OF UNITS PASSED`, `TOTAL WEIGHTED AVERAGE`, `GRADE POINT AVERAGE`, `Rechecked:`.
- **Electives:** `List of Professional Electives`, one table per group (Catalogue No., Descriptive Title, Units, Pre-requisite).
- **Page:** A4, DejaVu Sans, monochrome. Bottom margin leaves room for the footer.

- [ ] **Step 1: Write failing tests** in `OadChecklistPdfTest` (approved record with NSTP 1100 = 3 and IT 1100 = 3 in Y1S1, plus one elective option):
  - `test_chair_and_admin_download_the_oad_checklist`:
    - 200, PDF, filename `…-v1-oad-checklist.pdf`;
    - the page shows `Download OAD Checklist (PDF)`.
  - `test_oloi_cannot_download_the_oad_checklist`: 403, and the button is absent.
  - `test_unapproved_and_proposal_records_are_refused`: 403 or 404, mirroring the existing download test.
  - `test_pending_details_print_placeholders`: the text contains:
    - `BOR Res. No. ________`;
    - `Effective SY ________` (effective year empty);
    - `Form code pending` on every page;
    - `OFFICE OF ADMISSIONS`;
    - `CHECKLIST - BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY`.
  - `test_saved_details_print_and_markup_stays_literal`:
    - set `oad_details` via `OadDetail::create` with BOR `<b>43</b>-2024`, the form code, and effective year `2024-2025`;
    - the text contains `BOR Res. No. <b>43</b>-2024; Effective SY 2024-2025`;
    - the form code is on every page.
  - `test_nstp_is_bracketed_and_excluded_but_program_of_study_still_counts_it`:
    - the OAD text contains `[3]` and `Total No. of Units: 3`;
    - the Program of Study download for the same record still prints the semester total `6`.
  - `test_long_checklists_repeat_the_footer_on_every_page`: 70 rows (reuse the loop from `CurriculumDownloadTest::test_multi_page_pdf_preserves_source_values_and_escapes_markup`) → more than 1 page, and every page has the footer text.
- [ ] **Step 2: Run** `--filter=OadChecklistPdfTest`. Expected: FAIL (route not defined).
- [ ] **Step 3: Crop the seal**, then implement the service, frame, view, controller method, route and button.
- [ ] **Step 4: Run** the filter, then the full suite. Expected: PASS.
- [ ] **Step 5: Visual check.** Save one OAD Checklist for the BSIT fixture (`tests/Fixtures/BsitReferenceCatalog.php`, or a local preview record) and compare it side by side with the reference PDF:
  - first-year semesters total 20;
  - the seal is not clipped;
  - Grade lines show;
  - the footer is on every page.
  Show the result to the user.

### Task 5: Docs, and asking about the migration

**Files:**
- Modify: `MD/23_Approved_Checklist_Downloads.md`:
  - retitle the existing content as the Program of Study;
  - replace "Who can download" with Admin plus assigned Chairs (OLOI view only, changed 2026-11-17);
  - add an "OAD Checklist" section: OAD details, status, NSTP rule, placeholders, filenames, files used.
- Modify: `docs/curriculum-erd.md` (add `curriculum_oad_details`).
- Modify: `MD/Codebase_Explained.md` wherever it describes downloads (search `download`).

- [ ] **Step 1: Update the docs** listed above.
- [ ] **Step 2: Run** the full suite once more. Expected: PASS, with the same skipped count as before.
- [ ] **Step 3: Stop and ask the user** before running `2026_11_17_000002_create_curriculum_oad_details` on the real CAIS database. Give them the exact command. Do not run it yourself.
