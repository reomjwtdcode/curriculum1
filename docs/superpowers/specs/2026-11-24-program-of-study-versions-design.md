# Program of Study: CHED submission and Final Version — design

Date: 2026-11-24
Status: approved by the user on 2026-11-24

## Why

The university needs two Program of Study outputs, not one:

1. **For Submission to CHED**: sent to CHED while the curriculum waits for CHED. This is the
   **Contents Noted checklist** that `MD/28_Approval_Stages.md` lists as "not yet built". The user confirmed
   this on 2026-11-24.
2. **Final Version**: the official Program of Study after CHED has noted the contents. The OAD Checklist is
   based on it.

The user supplied both templates as Google Docs (shared by link; read them through `/mobilebasic`):

- For Submission to CHED: https://docs.google.com/document/d/1gGYt9dyGtFiitwBrq5F_bx_iOSc8UauU/edit
- Final Version: https://docs.google.com/document/d/1HfLnlZL9GK1WZgFh6LUXeX5v2WdnfDve/edit

The two templates differ by one line. The Final Version adds *"Contents Duly Noted by the Commission on
Higher Education (CHED) on MM-DD-YYYY,"* under the BOR line.

Today the system makes one Program of Study PDF (`MD/23_Approved_PDF_Downloads.md`), for approved curricula
only. It is titled "Program of Study for CHED Notation" and starts with the program components (PEOs,
outcomes, relationship tables, curriculum map). It doesn't follow either template.

## Goals

- Both versions follow the templates exactly (layout below), built from one shared layout.
- **CHED submission version:** downloadable only while the curriculum is *Waiting for CHED*. Each semester's
  NOTE line prints the Department Chair's semester comment (`MD/30_Semester_Comments.md`).
- **Final Version:** replaces today's Program of Study download. It prints the date CHED noted the contents,
  and its NOTE lines stay blank.
- **BOR Resolution No.:** Admin (OAD) enters it in the existing OAD details box, which now also opens while
  the curriculum is Waiting for CHED. The same value then prints on the CHED version, the Final Version and
  the OAD Checklist (one number per curriculum version, entered once).
- **CHED noted date:** OLOI enters it when recording CHED's approval.

## Non-goals

- **Program components** (PEOs, POs, COs, the curriculum map): no longer printed in the Program of Study.
  The user said where they print belongs to "a different part of the development". Their data and their
  display on the curriculum page do not change.
- No change to the OAD Checklist layout or to who downloads it. It only reads the same BOR number as before.
- No stored PDF files. Both versions are generated on each download from saved data.
- Nothing printed that the templates don't show (no cover, closing notes, version or approval lines).

## Anti-goals (a failure even if it works)

- The CHED version downloadable at any status other than Waiting for CHED, or the Final Version before final
  approval.
- Chair comments printed on the Final Version or the OAD Checklist.
- A missing BOR number, CHED date or effective year printed as nothing. Each must print the template's blank.
- Any of these details changing the approved snapshot (`source_record`) or its hash.
- OLOI getting the Final Version or OAD Checklist download (OLOI still can't download those).
- Any change to what the OAD Checklist prints today.

## Constraints

- Laravel 10, Blade, Dompdf (already used), PSR-12. Frontend JS: native ES modules in `public/js/`, no
  Alpine/jQuery/Livewire. Tailwind for the page UI.
- Record-level checks go in `app/Services/Curriculum/Access/AccessScope.php` only. Routes keep coarse guards.
- Never run a migration on any database, or `cache:clear`, without asking the user first.
- The working tree has uncommitted user changes, including in `AccessScope.php`, `CatalogRepository.php`,
  the catalog views and `tests/Feature/CurriculumChairScopeTest.php`. Build on top of them and never revert them.
- Downloading the Libre Franklin font files needs the user's OK first (file, source, size).
- Run `artisan test --compact` (Herd PHP 8.4) after changes. Commit only when the user asks.

## Approaches considered

1. **One shared layout, two downloads — chosen by the user.** One PDF service and one Blade view with a
   version switch. The existing download becomes the Final Version, and a new download serves the CHED version.
   The templates are nearly identical, so one layout keeps them from drifting apart. The cost is a few
   version branches in one view.
2. Two separate PDF classes and views. Either form could change on its own later, but the semester tables
   would be written twice for documents that differ by one line.
3. One download whose version follows the status. Fewer buttons, but one access rule would have to mean
   "OLOI may download, only at one status", which is harder to read and test. Rejected.
4. Saving the CHED PDF as a file when OLOI approves. Rejected: Admin enters the BOR number after that
   moment, so the saved file would never have it.

## The two versions

| | For Submission to CHED | Final Version |
|---|---|---|
| Status | Waiting for CHED (proposal or older record) | Approved, not a proposal (as today) |
| Who downloads | OLOI, Admin, the Chair assigned to the program | Admin, the assigned Chair (as today) |
| CHED noted line | not printed | printed |
| NOTE lines | the Chair's comment for that semester, if any | always blank |
| Button | **Download for CHED submission (PDF)** | **Download Program of Study (PDF)** (unchanged) |
| Route | `GET /curricula/{curriculum}/download/ched-submission` | `GET /curricula/{curriculum}/download` (unchanged) |
| Filename | `{program-slug}-program-of-study-for-ched.pdf` | `{program-slug}-v{version}-program-of-study.pdf` (unchanged) |

The CHED filename has no version number because a curriculum Waiting for CHED doesn't have one yet.

## Layout (both versions)

Measured from the templates.

- **Paper:** A4 portrait. Top margin 108pt. The letterhead sits in the header area. Other margins follow the
  template; where it's unclear, keep today's sides (83pt left, 68pt right).
- **Letterhead:** `public/images/clsu-pdf-letterhead.jpeg`, the same image the templates use, on every page.
- **Font:** Libre Franklin everywhere (SIL OFL). Static TTFs (Regular, Bold, Italic) go in
  `public/fonts/libre-franklin/` with its `OFL.txt`, registered with Dompdf the way
  `OadPageFrame::registerFonts()` registers Arimo.
- **Heading block** (first page, centered):
  - `OFFICE OF THE VICE PRESIDENT FOR ACADEMIC AFFAIRS`: 12pt, capitals, not bold.
  - `PROGRAM OF STUDY FOR`: 14pt, capitals, bold.
  - The program name: 14pt, capitals, bold. Then `MAJOR IN {MAJOR}` on its own line when the record has a major.
  - `BOR Res. No. {number}`: 11pt. Missing: `BOR Res. No. __ - __`.
  - Final Version only: *`Contents Duly Noted by the Commission on Higher Education (CHED) on {MM-DD-YYYY},`*,
    10pt italic, keeping the template's trailing comma. Missing date: `__________`.
  - `Effective AY {effective_year}`: 11pt. Missing: `Effective AY __________`.
- **One table per semester** that has checklist subjects, in year and semester order, including
  Mid Year/Summer when present:
  - header rows: `{First…Sixth} Year`, then `First Semester` / `Second Semester` / `Mid Year/Summer`, bold, centered;
  - column headers, bold: Catalogue No. | Descriptive Title | No. of Units (Lec, Lab) | Total Units | Prerequisite;
  - subject rows as saved, 10pt. A null value prints *Not recorded* (today's rule). Saved strings are not normalized;
  - a **Total** row with the semester total (NSTP counted, as today), plus *Some units not recorded* when a unit
    value is missing;
  - a full-width **NOTE:** row at the bottom, as described in the versions table;
  - headers repeat when a table continues on the next page, and a row never splits.
- **ELECTIVE COURSES** (only when there are elective options): one table with the same columns, no Total and no
  NOTE row. Each saved elective group is a label row inside it.
- **Footer on every page:** the Program of Study form code on the left and `Page X of Y` on the right.
  - The form code comes from a new setting, `config('curriculum.program_of_study_form_code')`, with an `.env`
    override. The default is the template's placeholder: `ACA.XXX.YYY.F.00X (Revision No. X; MM DD, YYYY)`.
  - This replaces today's program/major/AY footer.
- Nothing else is printed. The program components, today's "Program of Study" sub-heading and the DejaVu font
  all go.

## What gets built

### 1. Storage (one new CAIS migration)

`curriculum_oad_details`:

- **Drop the foreign key** from `record_id` to `curriculum_publications.record_id`. Keep the unique index.
  A curriculum Waiting for CHED is still a proposal, so the key would block saving its BOR number.
  `curriculum_semester_comments` already works without a key for the same reason.
- **Add `ched_noted_on`** (date, nullable).

`OadDetail`: add `ched_noted_on` to `$fillable` and to `forDisplay()`. `complete` keeps today's meaning
(BOR number and form code both saved), so the OAD status on the page is unchanged.

The approved version keeps the proposal's record ID (`official_record_id = $id` in `ApprovalService`), so a
BOR number saved while the curriculum is Waiting for CHED stays with the approved version with no copying.
Exception: when a returned older record (not a proposal) moves its corrections into a new proposal,
`SemesterComments::copy()` copies its comments. Copy its OAD details row the same way.

Other databases need this migration **before** the code runs there. Document that in MD/23, as MD/30 does.

### 2. Access (`AccessScope`, policy, Gates)

- New `canDownloadChedSubmission(user, record)`: status `awaiting_ched`, `canView`, and the user is OLOI,
  Admin or Chair. Chairs are limited to their programs by `canView`, as `canDownload` does today.
  Exposed as `CurriculumPolicy::downloadChedSubmission` and Gate `download-ched-submission`.
- `canManageOadDetails`: the `curricula.manage-oad-details` permission, `canView`, and the record is
  either downloadable (today's rule) or `awaiting_ched`.
- `canDownload` (Final Version, OAD Checklist) does not change.

### 3. Routes, controller, PDF service

- New route `curricula.download.ched-submission`, in the same group and with the same rate limit as the other
  downloads (20 per minute). `CatalogController::downloadChedSubmission()`.
- `PdfSupport::approvedRecord()` becomes a lookup that takes the Gate to check, so the CHED version can load a
  Waiting-for-CHED record. 503, 404 and 403 behave as today.
- `ProgramOfStudyPdf` builds either version, and no longer needs `CurriculumMap` or `ProgramOutcomes`.
  For the CHED version it reads `SemesterComments::forRecord()`.
- `ProgramOfStudyPageFrame`: the letterhead stays; the footer becomes form code plus `Page X of Y`.

### 4. OAD details box (Admin)

- Shown on Waiting-for-CHED curricula too (it follows `manage-oad-details`).
- `OadDetailsService::save()` finds the record whether it is a publication or a proposal (like
  `SemesterComments::save()` does through `Snapshots`), authorizes `manage-oad-details` on it, and writes
  the change log line on that row.
- On approved versions only, a third field: **Date CHED noted the contents**, so Admin can correct
  OLOI's entry. It uses the same validation as OLOI's field, and changes are logged like the other two.
- Help text: the BOR number prints on both Program of Study versions and the OAD Checklist. The form code
  prints on the OAD Checklist only.

### 5. OLOI's approval form: CHED noted date

- A date field, **Date CHED noted the contents**, in the review form (`approval/partials/actions.blade.php`).
  It's used by **Approved by OLOI and CHED** and **Approved by CHED** (action `approve`).
- `ApprovalRequest`: required when `action` is `approve`; a valid date, not after today. Other actions ignore it.
- `public/js/approval/approval-actions.js`: the same client-side check it already does for remarks.
- `ApprovalService::transition()` saves it to `curriculum_oad_details.ched_noted_on` for that record ID, in
  the same transaction, and adds it to the approve change log line. It never goes into `source_record`.

### 6. Curriculum page

- Waiting for CHED: the **Download for CHED submission (PDF)** button sits where the other downloads are
  (`catalog/curricula.blade.php`), behind `@can('download-ched-submission')`.
- Next to it, when the BOR number is missing: *"BOR Resolution No. not entered yet by OAD. It prints as a
  blank."*
- Approved: the buttons stay as they are.

### 7. Docs and comments to update

- `MD/23_Approved_PDF_Downloads.md`: rewrite the Program of Study section (both versions, layout, who
  downloads, the migration note); update the OAD details section (BOR at Waiting for CHED, the CHED date).
- `MD/28_Approval_Stages.md`: the Contents Noted checklist is built; OLOI enters the CHED date on approval.
- `MD/30_Semester_Comments.md`: comments print in the NOTE lines of the CHED version, and still never on the
  Final Version or the OAD Checklist.
- `MD/Codebase_Explained.md` (Admin's role line, OAD details), `docs/curriculum-module.md`,
  `docs/curriculum-erd.md` (table change).
- Code comments that say comments are never printed: `CatalogPageFactory` (`semesterComments`) and the
  `SemesterComments` docblock.

### 8. Tests

- **Final Version** (extend `CurriculumDownloadTest`): template heading and lines; no program components;
  BOR number and CHED date printed; template blanks when they're missing; NOTE lines blank even when
  comments exist; footer form code and page numbers; filename unchanged.
- **CHED version** (new test file):
  - OLOI, Admin and the assigned Chair download at Waiting for CHED;
  - 403 at Draft, For Approval, For Revision and Approved;
  - a Chair of another program can't see it (404, as today);
  - the comments print in the matching NOTE rows; no CHED noted line; the filename.
- **OAD details** (extend `OadDetailsTest`):
  - Admin saves the BOR number at Waiting for CHED, and it prints on the CHED version, the Final Version and
    the OAD Checklist after approval;
  - Chair and OLOI get 403;
  - Admin can't save at Draft or For Approval;
  - Admin corrects the CHED date on an approved version.
- **Approval** (extend `CurriculumPublicationTest`):
  - `approve` requires a valid, non-future date and saves it;
  - `approve-oloi` and both returns don't need one;
  - the approved snapshot hash doesn't change when OAD details change.
- **JS:** `tests/js/approval-actions.test.js` for the date check.
- The existing OAD Checklist tests pass unchanged.

## Calls I made (the user can override any of them)

1. Admin can also download the CHED version. The user named OLOI and the Chair; Admin downloads every other
   PDF and enters the BOR number at this stage.
2. The CHED date is stored in `curriculum_oad_details`, outside the hashed snapshot, so Admin can correct a
   wrong date without touching the official version.
3. The CHED date is required when recording CHED's approval, and can't be in the future.
4. The Program of Study form code is one setting for every program, set to the template's placeholder until
   the real code exists.
5. A `MAJOR IN {MAJOR}` line under the program name, as on the OAD Checklist.
6. Elective groups print as label rows inside one ELECTIVE COURSES table.
7. Mid Year/Summer semesters print when a curriculum has them (the templates only show two semesters a year).
8. Missing values print the template's blanks: `__ - __` for the BOR number, `__________` for the date and AY.
9. The curriculum page warns when the BOR number is missing at Waiting for CHED.
10. Semester totals keep counting NSTP, as the Program of Study does today.

## Left to the builder

- Class and method shape: a version enum or two methods, Gate and policy names, controller method names.
- Exact CSS, column widths and margins beyond those above, matched against the templates.
- Removing print-only code the components leave unused (for example the `printMap` branch of the curriculum map
  partial), after checking nothing else uses it.
- The wording of change log lines and the date field's help text.
