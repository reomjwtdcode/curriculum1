# Program of Study: CHED submission and Final Version — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rebuild the Program of Study PDF on the CLSU template, serve it as a Final Version (approved) and a
CHED submission version (Waiting for CHED, with the Chair's semester comments), let Admin enter the BOR number
while the curriculum waits for CHED, and let OLOI record the date CHED noted the contents.

**Architecture:** One PDF service (`ProgramOfStudyPdf`) and one Blade view render both versions, switched by a
`ProgramOfStudyVersion` enum. The BOR number and the CHED date live in `curriculum_oad_details`, keyed by record
ID, which the approved version shares with its proposal. A new Gate guards the CHED download; record checks
stay in `AccessScope`.

**Tech Stack:** Laravel 10, Blade, Dompdf, Tailwind, native ES modules, PHPUnit (SQLite in-memory CAIS),
`node --test`, Smalot PdfParser in tests.

**Spec:** `docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md`

## Global Constraints

- Before editing for each task, explain the change simply to the user and wait for their OK (CLAUDE.md).
- No commits. The user commits when they ask, directly on `main`. This replaces every "Commit" step.
- Never run a migration on any database, or `artisan cache:clear`, without asking the user first.
- The working tree has uncommitted user changes in `AccessScope.php`, `CatalogRepository.php`,
  `CatalogPageFactory.php`, `catalog/filters.blade.php`, `catalog/index.blade.php`,
  `CurriculumChairScopeTest.php`, `MD/19_…`, `docs/curriculum-module.md`. Edit on top of them; never revert them.
- Record-level checks go in `app/Services/Curriculum/Access/AccessScope.php` only.
- PHP tests: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact` (add `--filter=Name`).
  JS tests: `npm test`.
- PSR-12. Frontend JS: native ES modules in `public/js/`, no Alpine/jQuery/Livewire.
- Downloading font files needs the user's OK first: name each file, its source URL and its size.
- Exact strings (copy verbatim):
  - Buttons: `Download for CHED submission (PDF)`, `Download Program of Study (PDF)`.
  - Page hint: `BOR Resolution No. not entered yet by OAD. It prints as a blank.`
  - Date field label: `Date CHED noted the contents`.
  - Form code default: `ACA.XXX.YYY.F.00X (Revision No. X; MM DD, YYYY)`.
  - Heading lines: `OFFICE OF THE VICE PRESIDENT FOR ACADEMIC AFFAIRS`, `PROGRAM OF STUDY FOR`,
    `BOR Res. No. {bor}` / `BOR Res. No. __ - __`,
    `Contents Duly Noted by the Commission on Higher Education (CHED) on {MM-DD-YYYY},` (blank: `__________`),
    `Effective AY {year}` (blank: `Effective AY __________`), `ELECTIVE COURSES`, `NOTE:`.

## Review Focus

1. A semester comment with line breaks or markup (`<b>`) prints literally, escaped, with its line breaks
   kept. Test: Task 5 `test_comment_markup_and_line_breaks_print_literally`.
2. A curriculum with a Mid Year/Summer semester gets its own table and NOTE row (comment key `{year}-3`).
   Test: Task 5 `test_mid_year_comment_prints_in_the_mid_year_table`.
3. A very long form code setting wraps without overlapping `Page X of Y`. Test: Task 4
   `test_long_form_code_wraps_beside_the_page_number`.
4. A very long program name and major wrap in the 14pt heading without being cut off. Test: Task 4
   `test_long_program_and_major_names_print_in_full`.
5. "Approved by OLOI and CHED" straight from For Approval (never Waiting for CHED) also needs the date.
   Test: Task 3 `test_direct_approval_from_for_approval_also_needs_the_date`.

---

### Task 1: Storage — OAD details can belong to a proposal, and hold the CHED date

**Files:**
- Create: `database/migrations/cais/2026_11_24_000002_let_oad_details_belong_to_proposals.php`
- Modify: `tests/TestCase.php` (CAIS migration list, after `2026_11_18_000002…`)
- Modify: `app/Models/Cais/OadDetail.php`
- Test: `tests/Feature/OadDetailsTest.php`

**Interfaces:**
- Produces: column `curriculum_oad_details.ched_noted_on` (date, nullable); no foreign key on `record_id`
  (unique index kept). `OadDetail::$fillable` adds `ched_noted_on`; cast `'ched_noted_on' => 'date:Y-m-d'`.
  `OadDetail::forDisplay(?self): array{bor_resolution: ?string, form_code: ?string, ched_noted_on: ?string, complete: bool}`.
  `ched_noted_on` is `Y-m-d` or null. `complete` keeps its meaning (BOR and form code).

- [ ] **Step 1: Write the failing tests** in `OadDetailsTest`:
  - `test_details_can_belong_to_a_proposal_record`: save a draft with `ImportStore::saveManual(...)` (as in
    `test_proposals_and_unknown_ids_cannot_get_details`), then
    `OadDetail::create(['record_id' => $proposal, 'bor_resolution' => '43-2024'])`. Assert
    `OadDetail::where('record_id', $proposal)->exists()`.
  - `test_display_values_include_the_ched_date`:
    `OadDetail::forDisplay(new OadDetail(['ched_noted_on' => '2026-11-20']))['ched_noted_on'] === '2026-11-20'`,
    and `forDisplay(null)['ched_noted_on'] === null`.
- [ ] **Step 2: Run them.** `--filter=OadDetailsTest`. Expected: FAIL. SQLite rejects the foreign key, and
  the `ched_noted_on` key is missing.
- [ ] **Step 3: Write the migration.**
  - `up()`, MySQL: `Schema::table`, then `dropForeign(['record_id'])` and
    `date('ched_noted_on')->nullable()->after('form_code')`.
  - `up()`, SQLite (`Schema::getConnection()->getDriverName() === 'sqlite'`), which cannot drop a foreign
    key: rename the table to `curriculum_oad_details_old`, create `curriculum_oad_details` with the same
    columns, no foreign key, plus `ched_noted_on`, copy the rows, and drop the old table.
  - `down()`: delete rows whose `record_id` is not in `curriculum_publications`, drop `ched_noted_on`, and
    re-add the foreign key (`cascadeOnDelete`). On SQLite, rebuild the table the same way.
  - Docblock: why the key goes (a Waiting-for-CHED curriculum is a proposal). Other databases need this
    migration before the code runs.
- [ ] **Step 4: Register the migration in `TestCase`** with the `(require …)->up()` line, and update `OadDetail`
  (fillable, cast, `forDisplay`, class docblock: "for one curriculum version, from Waiting for CHED on").
- [ ] **Step 5: Run the tests.** `--filter=OadDetailsTest`. Expected: PASS, including
  `test_catalog_still_loads_before_the_table_is_migrated`.

---

### Task 2: OAD details while Waiting for CHED, and Admin's CHED date correction

**Files:**
- Modify: `app/Services/Curriculum/Access/AccessScope.php` (`canManageOadDetails`)
- Modify: `app/Services/Curriculum/Publication/OadDetailsService.php`
- Modify: `app/Http/Requests/Curriculum/OadDetailsRequest.php`
- Modify: `app/Http/Controllers/Curriculum/Admin/OadDetailsController.php`
- Modify: `app/Services/Curriculum/Revision/RevisionService.php` (beside `semesterComments->copy`)
- Modify: `resources/views/curriculum/shared/catalog/partials/oad-details.blade.php`
- Test: `tests/Feature/OadDetailsTest.php`

**Interfaces:**
- Consumes: Task 1 column and `OadDetail::forDisplay`.
- Produces:
  - `AccessScope::canManageOadDetails(?User, CurriculumRecord|array): bool`. True when the user has
    `curricula.manage-oad-details` and either `canDownload()` or (status `awaiting_ched` and `canView()`).
  - `OadDetailsService::save(string $id, array $values, string $actorId): void`. `$values` holds
    `bor_resolution`, `form_code` and, only when the form sent it, `ched_noted_on`. A missing key leaves that
    value unchanged.
  - `OadDetailsService::copy(string $fromId, string $toId): void`.
  - `OadDetailsRequest::details(): array` (the validated values).
  - Change log field label: `Date CHED noted the contents`.

- [ ] **Step 1: Write the failing tests** in `OadDetailsTest`. A Waiting-for-CHED record is a `saveManual`
  draft plus `changeSavedRecord($id, ['approval_status' => 'awaiting_ched'])`, created as the default
  (assigned) Chair.
  - `test_admin_saves_the_bor_number_while_waiting_for_ched`: as Admin, PUT
    `['bor_resolution' => '43-2024', 'form_code' => '']` redirects, and the row has `bor_resolution`
    `43-2024`. The page shows `/curricula/{id}/oad-details` but not `Date CHED noted the contents`.
  - `test_admin_cannot_save_details_on_drafts_or_for_approval`: statuses `draft` and `submitted` give 403,
    and no row is saved.
  - `test_chair_and_oloi_cannot_save_details_while_waiting_for_ched`: 403 for both.
  - `test_admin_corrects_the_ched_date_on_an_approved_version` (the `setUp` record): PUT
    `ched_noted_on => '2026-11-20'` saves it. The change log page shows `Date CHED noted the contents`.
    The approved page shows the field with that value.
  - `test_ched_date_cannot_be_set_while_waiting_for_ched`: PUT with `ched_noted_on` gives a session error on
    `ched_noted_on`, and the date stays null.
  - `test_saving_details_leaves_the_approved_snapshot_unchanged`: read
    `CurriculumPublication::where('record_id', $this->id)->value('record_hash')` and `source_record`, PUT all
    three fields, and assert both are identical afterwards.
  - `test_ched_date_must_be_a_valid_date_not_after_today`: `2026-13-01` and `now()->addDay()->toDateString()`
    each give an error on `ched_noted_on`.
  - `test_oad_details_move_with_corrections_of_a_returned_older_curriculum`: mirror
    `SemesterCommentsTest::test_comments_on_an_older_returned_curriculum_move_to_its_correction_proposal`,
    with an `OadDetail` row in place of the comment. The new proposal gets the same BOR number.
  - Rename and change `test_proposals_and_unknown_ids_cannot_get_details` to
    `test_drafts_and_unknown_ids_cannot_get_details`: the draft now gives **403**, and the unknown ID still 404.
- [ ] **Step 2: Run them.** `--filter=OadDetailsTest`. Expected: the new tests FAIL.
- [ ] **Step 3: Implement.**
  - `canManageOadDetails` as above.
  - `save()` finds the row with `Snapshots::find($id)` (404 when unknown), locks it, and authorizes
    `manage-oad-details` on `$row->record()`. When `ched_noted_on` is in `$values` and the status isn't
    `approved`, it throws `ValidationException` on `ched_noted_on`:
    `The CHED date can only be set on an approved curriculum.` It logs changed fields on `$row`, as today,
    plus the CHED date field.
  - `copy()` follows `SemesterComments::copy()`.
  - Request: rule `ched_noted_on` => `['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today']`,
    whitespace-to-null for it too, and the message `The CHED date cannot be in the future.`
  - Controller: calls `save($curriculum, $request->details(), …)`.
  - Partial: summary `Details for the Program of Study and OAD Checklist`. Help text: the BOR number prints on
    both Program of Study versions and the OAD Checklist; the form code prints on the OAD Checklist. A third
    input, `type="date"`, `name="ched_noted_on"`, `max` today, label `Date CHED noted the contents`, only when
    `ApprovalStatus::of($record) === ApprovalStatus::APPROVED`. Open the `<details>` on its error too.
- [ ] **Step 4: Run the tests.** `--filter=OadDetailsTest`, then the full suite. Expected: PASS.

---

### Task 3: OLOI records the date CHED noted the contents

**Files:**
- Modify: `app/Http/Requests/Curriculum/ApprovalRequest.php`
- Modify: `app/Http/Controllers/Curriculum/Shared/ApprovalActionController.php`
- Modify: `app/Services/Curriculum/Approval/ApprovalService.php`
- Modify: `app/Services/Curriculum/ChangeLog/ChangeLog.php` (`details()`)
- Modify: `resources/views/curriculum/shared/approval/partials/actions.blade.php`
- Modify: `public/js/approval/approval-actions.js`
- Test: `tests/Feature/CurriculumPublicationTest.php`, `tests/Feature/ChangeLogTest.php`, `tests/js/approval-actions.test.js`
- Modify (existing tests): every curriculum approval post with `'action' => 'approve'` in `ChangeLogTest`,
  `CurriculumAccessTest`, `CurriculumPublicationTest`, `SemesterCommentsTest` (21 posts) gets
  `'ched_noted_on' => '2026-11-20'`. Program-request approvals (the program approval route) don't.

**Interfaces:**
- Consumes: Task 1 column.
- Produces: `ApprovalService::transition(User $actor, string $id, string $action, ?string $remarks, ?string $chedNotedOn = null): void`.
  When the next status is `approved`, it calls
  `OadDetail::updateOrCreate(['record_id' => $id], ['ched_noted_on' => $chedNotedOn, 'updated_by' => actor id])`
  in the same transaction and adds `'ched_noted_on' => $chedNotedOn` to the approve change log details. Never
  in `source_record`. With action `approve` and a null date, it throws `ValidationException` on
  `ched_noted_on`: `Enter the date CHED noted the contents.`

- [ ] **Step 1: Write the failing tests.**
  - `CurriculumPublicationTest::test_ched_approval_needs_the_date_ched_noted_the_contents`: from
    `submittedProposal()`, as OLOI, `approve-oloi`. Then `approve`:
    - with no date: session error `ched_noted_on` and status still `awaiting_ched`;
    - with tomorrow: an error;
    - with `2026-11-20`: approved. `OadDetail::where('record_id', $id)->value('ched_noted_on')` formats to
      `2026-11-20`, and the official record has no `ched_noted_on` key.
  - `test_direct_approval_from_for_approval_also_needs_the_date`: `approve` straight from `submitted`, without
    a date, gives an error; with one, it's approved.
  - `test_approve_oloi_and_returns_do_not_need_the_date`: `approve-oloi`, `return-draft` and `return-ched`
    succeed without it.
  - `test_bor_saved_while_waiting_for_ched_stays_with_the_approved_version`: after `approve-oloi`, Admin PUTs
    `bor_resolution => '43-2024'`. OLOI approves with the date. There is exactly one `OadDetail` row, with both
    values, and `CurriculumPublication::where('record_id', $id)->exists()`.
  - `ChangeLogTest`: the approve line's details include `CHED noted the contents on November 20, 2026.`
  - `tests/js/approval-actions.test.js`:
    - `approve without a CHED date shows the error and does not confirm`: the fixture form has a
      `[name="ched_noted_on"]` field with value `''` and a `[data-approval-ched-error]` node. The error text is
      `Enter the date CHED noted the contents.` and the dialog doesn't open.
    - `program request approve has no date field and still confirms`.
- [ ] **Step 2: Run them.** `--filter=CurriculumPublicationTest`, `--filter=ChangeLogTest` and `npm test`.
  Expected: the new tests FAIL.
- [ ] **Step 3: Implement.**
  - Request rule: `ched_noted_on` => `['nullable', 'required_if:action,approve', 'date_format:Y-m-d', 'before_or_equal:today']`,
    with messages `Enter the date CHED noted the contents.` and `The CHED date cannot be in the future.`
  - The controller passes `$input['ched_noted_on'] ?? null`. Then the service as in Interfaces, and
    `ChangeLog::details()` for the approve line.
  - Blade: in the "Approve" group, a `type="date"` input with id `approval-ched-noted-on`, name
    `ched_noted_on`, `max` today, label `Date CHED noted the contents`, help `Needed when recording CHED's approval.`,
    and an error `<p data-approval-ched-error role="alert">` shown from `$errors->first('ched_noted_on')`.
  - JS: when `action === 'approve'` and the form has `[name="ched_noted_on"]` with an empty value, show the
    error the same way the remarks error works, and return before confirming. Program-request forms have no
    such field, so they skip the check.
- [ ] **Step 4: Add the date to the 21 existing approval posts.**
- [ ] **Step 5: Run the tests.** The full suite and `npm test`. Expected: PASS.

---

### Task 4: The template layout, served as the Final Version

**Files:**
- Create: `public/fonts/libre-franklin/LibreFranklin-Regular.ttf`, `-Bold.ttf`, `-Italic.ttf`, `OFL.txt`
  (static TTFs, not the variable font, from the upstream Libre Franklin project; confirm the exact URLs and
  sizes with the user before downloading)
- Create: `app/Services/Curriculum/Export/ProgramOfStudyVersion.php`
- Modify: `app/Services/Curriculum/Export/PdfSupport.php`, `ProgramOfStudyPdf.php`, `ProgramOfStudyPageFrame.php`,
  `OadChecklistPdf.php` (lookup rename only)
- Modify: `resources/views/curriculum/shared/catalog/program-of-study-pdf.blade.php`, `program-of-study-table.blade.php`
- Modify: `config/curriculum.php`, `.env.example`
- Test: `tests/Feature/CurriculumDownloadTest.php`

**Interfaces:**
- Consumes: `OadDetail::forDisplay` (Task 1) through `$record['oad_details']`.
- Produces:
  - `enum ProgramOfStudyVersion: string { case ChedSubmission = 'ched-submission'; case Final = 'final'; }`
    with `ability(): string` (`download-ched-submission` / `download-curriculum`).
  - `PdfSupport::record(string $id, string $ability): array{catalog: array, record: array}` replaces
    `approvedRecord()`, with the same 503/404/403 behaviour. `OadChecklistPdf` calls it with `download-curriculum`.
  - `PdfSupport::unversionedFilename(array $record, string $kind): string` gives `{slug}-{kind}.pdf`.
  - `ProgramOfStudyPdf::make(string $id, ProgramOfStudyVersion $version = ProgramOfStudyVersion::Final): PdfDocument`.
    Constructor: `PdfSupport`, `CatalogExplorer`, `ProgramOfStudyPageFrame`, `SemesterComments`. Final filename
    unchanged; CHED filename `unversionedFilename($record, 'program-of-study-for-ched')`.
  - View variables: `record`, `curriculumSubjects`, `semesterSummaries`, `electiveOptions`, `electiveOptionCount`,
    `isFinal` (bool), `bor` (?string), `chedNotedOn` (?string, `m-d-Y`), `notes` (`array<string,string>` keyed
    `{year}-{semester}`, filled only for the CHED version, else `[]`).
  - `program-of-study-table.blade.php` takes `$note`: a string prints in the NOTE row, `null` prints an empty
    NOTE row, `false` prints no NOTE row (electives).
  - `ProgramOfStudyPageFrame::registerFonts(Dompdf)`,
    `footerLines(Dompdf, string $formCode): list<string>` (form code wrapped beside the page number), and
    `draw(Dompdf, list<string> $footerLines): void` (letterhead, form code on the left, `Page {n} of {total}`
    on the right).
  - Config `curriculum.program_of_study_form_code` = `env('CURRICULUM_PROGRAM_OF_STUDY_FORM_CODE', 'ACA.XXX.YYY.F.00X (Revision No. X; MM DD, YYYY)')`.

- [ ] **Step 1: Ask the user's OK for the font download.** Name the files, source and sizes, then download them.
- [ ] **Step 2: Write the failing tests** in `CurriculumDownloadTest`.
  - Delete `test_combined_pdf_reuses_outcome_statements_…`, `test_approved_pdf_includes_saved_outcomes_…` and
    `test_pdf_footer_uses_recorded_year_and_major_…`.
  - `test_final_version_follows_the_template_heading`: `effective_year` `2026-2027`, `major_name`
    `Recorded major`, and an `OadDetail` with `43-2024` / `2026-11-20`. Page 1 text contains:
    `OFFICE OF THE VICE PRESIDENT FOR ACADEMIC AFFAIRS`, `PROGRAM OF STUDY FOR`,
    `BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY`, `MAJOR IN RECORDED MAJOR`, `BOR Res. No. 43-2024`,
    `Contents Duly Noted by the Commission on Higher Education (CHED) on 11-20-2026,`, `Effective AY 2026-2027`.
  - `test_final_version_prints_template_blanks_for_missing_values`: `BOR Res. No. __ - __`,
    `(CHED) on __________,` and `Effective AY __________`.
  - `test_final_version_has_no_program_components_and_blank_notes`: the record has the program objectives and
    outcomes from the deleted test, plus a `SemesterComment` (1, 1, `Moved IT 1100 here.`). The text has none of
    `Educational objective 8`, `Work in multidisciplinary teams.`, `Moved IT 1100 here.`; it contains `NOTE:`.
  - `test_footer_prints_the_form_code_and_page_numbers_on_every_page`: 70 rows. Each page `$i` contains the
    config form code and `Page {$i+1} of {count}`.
  - `test_long_form_code_wraps_beside_the_page_number`: config set to a 250-character code. Every word is
    present, and `Page 1 of` is on page 1.
  - `test_long_program_and_major_names_print_in_full`: a 150-character major. Its capitalized full text
    is present.
  - Update `test_admin_and_chairs_download_…`: also assert `ELECTIVE COURSES`; keep `SOFTWARE`, `First Year`,
    `First Semester`, `No. of Units`.
  - Update `test_multi_page_pdf_…`: drop the per-page program-name and `Effective AY` assertions; assert
    `Catalogue` on every page (headers repeat). Keep the partial render assertions.
- [ ] **Step 3: Run them.** `--filter=CurriculumDownloadTest`. Expected: the new and updated tests FAIL.
- [ ] **Step 4: Implement.**
  - The enum and the `PdfSupport` changes, then `ProgramOfStudyPdf` and the page frame, each per Interfaces.
    `registerFonts` follows `OadPageFrame::registerFonts()`, family `Libre Franklin`.
  - Rewrite the view per the spec's "Layout (both versions)". Uppercase the program name and major with
    `mb_strtoupper` in the view, rather than CSS, so the PDF text is capitalized.
  - Keep the `printMap` branch of `partials/curriculum-map-table.blade.php` for the later components work.
- [ ] **Step 5: Run the tests.** `--filter=CurriculumDownloadTest`, `--filter=OadChecklist`, then the full suite.
  Expected: PASS, and the OAD Checklist tests are unchanged.

---

### Task 5: The CHED submission download

**Files:**
- Modify: `app/Services/Curriculum/Access/AccessScope.php`, `app/Policies/CurriculumPolicy.php`,
  `app/Providers/AppServiceProvider.php`
- Modify: `routes/web.php` (download group, and its comment), `app/Http/Controllers/Curriculum/Shared/CatalogController.php`
- Modify: `resources/views/curriculum/shared/catalog/curricula.blade.php` (download buttons, about line 75)
- Create: `tests/Feature/ChedSubmissionDownloadTest.php`

**Interfaces:**
- Consumes: `ProgramOfStudyPdf::make(…, ProgramOfStudyVersion::ChedSubmission)` (Task 4); `$record['oad_details']`.
- Produces:
  - `AccessScope::canDownloadChedSubmission(?User, CurriculumRecord|array): bool`: status `awaiting_ched`,
    `canView()`, and a role in `[Roles::OLOI, Roles::ADMIN, Roles::CHAIR]`.
  - `CurriculumPolicy::downloadChedSubmission(User, CurriculumProposal|CurriculumPublication|array): bool` and
    `Gate::define('download-ched-submission', …)`.
  - Route `GET /curricula/{curriculum}/download/ched-submission`, name `curricula.download.ched-submission`,
    in the `throttle:20,1` group.
  - `CatalogController::downloadChedSubmission(string $curriculum, ProgramOfStudyPdf $pdf): Response`.

- [ ] **Step 1: Write the failing tests** in `ChedSubmissionDownloadTest`. In `setUp`: a `saveManual` draft
  with rows in Year 1 Semester 1 (`IT 1100`) and Semester 2 (`IT 1200`), plus
  `changeSavedRecord($id, ['approval_status' => 'awaiting_ched'])`.
  - `test_oloi_admin_and_assigned_chair_download_while_waiting_for_ched`, for each role:
    - 200, `application/pdf`;
    - filename `bachelor-of-science-in-information-technology-program-of-study-for-ched.pdf`;
    - the page shows `download>Download for CHED submission (PDF)`.
  - `test_not_downloadable_at_any_other_status`: `draft`, `submitted`, `returned`, and `approved` with
    `is_proposal` false each give 403 and no button.
  - `test_chair_of_another_program_cannot_see_it`: `curriculumPrograms()->delete()` gives 404. A guest gets 401
    (JSON), and an unknown ID 404.
  - `test_semester_comments_print_in_their_note_rows`: comments (1,1) `Moved IT 1100 here.` and (1,2)
    `Added IT 1200.`. The text contains `NOTE: Moved IT 1100 here.` before `Second Semester`, then
    `NOTE: Added IT 1200.`. It doesn't contain `Contents Duly Noted`.
  - `test_comment_markup_and_line_breaks_print_literally`: the comment `Line one <b>bold</b>` + `"\n"` +
    `Line two`. The text contains `<b>bold</b>`, and `Line one` and `Line two` on separate lines.
  - `test_mid_year_comment_prints_in_the_mid_year_table`: a row with semester 3 and a comment (1,3)
    `Summer note.`. The text contains `Mid Year/Summer` before `NOTE: Summer note.`.
  - `test_bor_number_prints_and_a_missing_one_shows_the_hint`:
    - with no `OadDetail`: the page shows `BOR Resolution No. not entered yet by OAD. It prints as a blank.`
      and the PDF has `BOR Res. No. __ - __`;
    - after `OadDetail::create(['record_id' => $id, 'bor_resolution' => '43-2024'])`: the PDF has
      `BOR Res. No. 43-2024`, and the page doesn't show the hint.
- [ ] **Step 2: Run them.** `--filter=ChedSubmissionDownloadTest`. Expected: FAIL (404 route).
- [ ] **Step 3: Implement** per Interfaces.
  - In `curricula.blade.php`, under `@can('download-ched-submission', [$selectedCurriculum])`: the button
    (`class="button-secondary"`, `download` attribute) and, when
    `empty($selectedCurriculum['oad_details']['bor_resolution'])`, the hint in a `basis-full`
    `text-sm text-muted` paragraph.
  - `ProgramOfStudyPdf` fills `notes` from `SemesterComments::forRecord($id)` for this version only.
- [ ] **Step 4: Run the tests.** `--filter=ChedSubmissionDownloadTest`, then the full suite. Expected: PASS
  (`CurriculumPublicationTest`'s `assertDontSee('Download Program of Study')` at Waiting for CHED still holds).

---

### Task 6: Docs, code comments, final check

**Files:**
- Modify: `MD/23_Approved_PDF_Downloads.md`, `MD/28_Approval_Stages.md`, `MD/30_Semester_Comments.md`,
  `MD/Codebase_Explained.md`, `docs/curriculum-module.md`, `docs/curriculum-erd.md`
- Modify: `app/Factories/Curriculum/CatalogPageFactory.php` (`semesterComments` comment),
  `app/Services/Curriculum/Approval/SemesterComments.php` (docblock), `OadDetailsService.php` (docblock)

- [ ] **Step 1: Update the docs** as the spec's section 7 lists.
  - MD/23: the Program of Study section describes both versions, the layout, who downloads, the CHED button
    and hint, and the migration-before-code note. The OAD details section covers the BOR number at Waiting for
    CHED and the CHED date (OLOI enters it; Admin corrects it).
  - MD/28: replace "Not yet built" with the built Contents Noted checklist, and add the date to OLOI's approve.
  - MD/30: comments print in the CHED version's NOTE rows; never on the Final Version or the OAD Checklist.
  - ERD: no foreign key; `ched_noted_on`.
- [ ] **Step 2: Update the code comments** that say comments are never printed.
- [ ] **Step 3: Run the full suite and the JS tests.** Expected: all PASS. Report the counts to the user.
- [ ] **Step 4: Tell the user** what changed, that the new migration has not run anywhere, and the run command
  for when they approve it:
  `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan migrate --database=cais_migrations --path=database/migrations/cais`.
  Wait for their OK before running it, and for their request before committing.
