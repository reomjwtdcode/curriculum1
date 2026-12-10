# Curriculum PDF downloads

Three generated A4 PDFs:

1. **Program of Study, For Submission to CHED**: the **Contents Noted checklist** sent to CHED while a curriculum is
   *Waiting for CHED*. It prints the Department Chair's semester comments in its NOTE rows.
2. **Program of Study, Final Version**: the official Program of Study of an approved curriculum (approved by OLOI and
   CHED). The OAD Checklist is based on it.
3. **OAD Checklist**: the Office of Admissions form (e.g. `ACA.OAD.YYY.F.183` for BSIT) used by the Records-in-Charge.

Designs: `docs/superpowers/specs/2026-11-17-oad-checklist-design.md` (OAD Checklist) and
`docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md` (the two Program of Study versions, Nov 24, 2026).

> **Before this code runs on a database**, that database needs the CAIS migration
> `2026_11_24_000002_let_oad_details_belong_to_proposals` (drops the foreign key on `curriculum_oad_details.record_id`
> and adds `ched_noted_on`). Without it, saving a BOR number while Waiting for CHED fails, and so does OLOI's final
> approval (it saves the CHED date):
> `php artisan migrate --database=cais_migrations --path=database/migrations/cais`.

## Files Used (Source of Truth)

- Controller and routes
  - `app/Http/Controllers/Curriculum/Shared/CatalogController.php` (`downloadProgramOfStudy()`, `downloadChedSubmission()`, `downloadOadChecklist()`)
  - `routes/web.php`:
    - `GET /curricula/{curriculum}/download` (`curricula.download.program-of-study`, Final Version, 20 requests per minute)
    - `GET /curricula/{curriculum}/download/ched-submission` (`curricula.download.ched-submission`, For Submission to CHED, 20 requests per minute)
    - `GET /curricula/{curriculum}/download/oad-checklist` (`curricula.download.oad-checklist`, 20 requests per minute)
    - `PUT /curricula/{curriculum}/oad-details` (`curricula.oad-details.update`, Admin only)
    - `POST /curricula/{curriculum}/approval` (OLOI's decisions; the final approval carries the CHED date)
  - `app/Http/Controllers/Curriculum/OadAdmin/OadDetailsController.php`, `app/Http/Requests/Curriculum/OadDetailsRequest.php`
  - `app/Http/Controllers/Curriculum/Shared/ApprovalActionController.php`, `app/Http/Requests/Curriculum/ApprovalRequest.php`
- Services and data
  - `app/Services/Curriculum/Export/PdfSupport.php`: `record($id, $ability)` (record lookup checked with a Gate), Dompdf options, filenames.
  - `app/Services/Curriculum/Export/ProgramOfStudyVersion.php`: the two versions and the Gate of each.
  - `app/Services/Curriculum/Export/ProgramOfStudyPdf.php`: both Program of Study versions from one layout.
  - `app/Services/Curriculum/Export/ProgramOfStudyPageFrame.php`: Program of Study letterhead, font and footer.
  - `app/Services/Curriculum/Export/OadChecklistPdf.php`, `OadChecklistRows.php` (rows, NSTP rule, totals), `OadPageFrame.php` (OAD footer).
  - `app/Services/Curriculum/Publication/OadDetailsService.php` (`save()`, `copy()`), `app/Models/Cais/OadDetail.php` (table `curriculum_oad_details`).
  - `app/Services/Curriculum/Approval/ApprovalService.php` (saves the CHED date on final approval), `SemesterComments.php` (NOTE rows).
  - `app/Data/Curriculum/PdfDocument.php`
  - Access (all in `AccessScope`):
    - `CurriculumPolicy::download` → `AccessScope::canDownload()` (Gate `download-curriculum`): Final Version and OAD Checklist;
    - `CurriculumPolicy::downloadChedSubmission` → `AccessScope::canDownloadChedSubmission()` (Gate `download-ched-submission`);
    - `CurriculumPolicy::manageOadDetails` → `AccessScope::canManageOadDetails()` (Gate `manage-oad-details`).
- Views and assets
  - `resources/views/curriculum/shared/catalog/program-of-study-pdf.blade.php` and `program-of-study-table.blade.php` (Program of Study), `catalog/oad-checklist-pdf.blade.php` (OAD Checklist)
  - `catalog/curricula.blade.php` (the download buttons and the missing-BOR hint), `catalog/partials/oad-status.blade.php`, `catalog/partials/oad-details.blade.php`
  - `approval/partials/actions.blade.php` (OLOI's "Date CHED noted the contents" field), `public/js/approval/approval-actions.js` (its check)
  - `public/images/clsu-pdf-letterhead.jpeg` (from the user's `Header and Footer.docx`, unchanged; the same letterhead as the templates)
  - `public/images/clsu-seal.png` (seal cropped from the letterhead, for the OAD Checklist)
  - `public/fonts/arimo/` (OAD Checklist font, SIL OFL), `public/fonts/libre-franklin/` (Program of Study font, SIL OFL)
- Settings: `config/curriculum.php` → `program_of_study_form_code` (`.env`: `CURRICULUM_PROGRAM_OF_STUDY_FORM_CODE`).
- Migrations: `database/migrations/cais/2026_11_17_000002_create_curriculum_oad_details.php`, `2026_11_24_000002_let_oad_details_belong_to_proposals.php`.
- Tests
  - `tests/Feature/CurriculumDownloadTest.php` (Final Version), `tests/Feature/ChedSubmissionDownloadTest.php` (For Submission to CHED)
  - `tests/Feature/OadChecklistPdfTest.php`, `tests/Feature/OadDetailsTest.php`, `tests/Unit/OadChecklistRowsTest.php`
  - `tests/Feature/CurriculumPublicationTest.php` (the CHED date on approval), `tests/js/approval-actions.test.js`

## Who can download (changed Nov 25, 2026)

Every download needs the `curricula.download` permission (`MD/31_Roles_and_Permissions.md`): Super Admin, OAD Admin,
OLOI Approver and Department Chairs have it; the **OLOI Viewer** does not and downloads nothing.

| PDF | When | Who |
|---|---|---|
| For Submission to CHED | Waiting for CHED only | Super Admin, OAD Admin, OLOI Approver, the Department Chair of that program |
| Final Version | Approved (not a proposal) | Super Admin, OAD Admin, OLOI Approver, the Department Chair of that program |
| OAD Checklist | Approved (not a proposal) | Super Admin, OAD Admin, OLOI Approver, the Department Chair of that program |
| Change log | Any status the user can see | Super Admin, OAD Admin, OLOI Approver, the Department Chair of that program |

- **OLOI Approver downloads every PDF** since Nov 25, 2026. Before, OLOI downloaded only the version for CHED (the
  rule of Nov 17 and Nov 24, 2026). The OLOI Viewer sees the curricula and the change log page but no download button.
- Older approved versions stay downloadable, including while a new revision proposal is pending.
- Downloading does not depend on activation (`curriculum_versions.status`, set at final approval since Dec 6, 2026).

## Conditions (If / Then)

### Access

- If the record is approved, not a proposal, the user can view it, and the user has `curricula.download`:
  - Then the Final Version and the OAD Checklist are returned as attachments with private, no-store caching.
- If the record is Waiting for CHED, the user can view it, and the user has `curricula.download`:
  - Then the version for CHED is returned the same way.
- If the record is visible but at another status (Draft, For Approval, For Revision, or approved for the CHED version),
  or the user's role may not download that PDF:
  - Then 403.
- If the record is unknown, removed, or not visible to the user (for example a Chair of another program):
  - Then 404.
- If the catalog cannot be loaded:
  - Then 503. There is never a fixture fallback.
- If a download link is clicked:
  - Then it carries the `download` attribute, so the "Opening page…" overlay in `public/js/shared/http.js` is not shown.

### Filenames

- Official versions: `{program-slug}-v{version}-program-of-study.pdf` and `{program-slug}-v{version}-oad-checklist.pdf`.
- For CHED: `{program-slug}-program-of-study-for-ched.pdf`. No version number: a curriculum Waiting for CHED does not
  have one yet.
- The slug comes from the base program name, cut to 100 characters.

## Program of Study (both versions, Nov 24, 2026)

### Templates

The user's Google Docs (shared by link):

- For Submission to CHED: https://docs.google.com/document/d/1gGYt9dyGtFiitwBrq5F_bx_iOSc8UauU/edit
- Final Version: https://docs.google.com/document/d/1HfLnlZL9GK1WZgFh6LUXeX5v2WdnfDve/edit

They differ by one line: the Final Version adds *Contents Duly Noted by the Commission on Higher Education (CHED) on
MM-DD-YYYY,*. Both PDFs follow the templates exactly; nothing the templates do not show is printed.

### Content and order

- The PDF uses the saved record only. It never serves the originally uploaded PDF and never writes scheduling data.
- **Heading** (first page, centered):
  - `OFFICE OF THE VICE PRESIDENT FOR ACADEMIC AFFAIRS` (12pt, not bold);
  - `PROGRAM OF STUDY FOR`, the program name and, when recorded, `MAJOR IN {MAJOR}` (14pt, bold, capitals);
  - `BOR Res. No. {number}` (11pt). Missing: `BOR Res. No. __ - __`;
  - **Final Version only:** *`Contents Duly Noted by the Commission on Higher Education (CHED) on {MM-DD-YYYY},`*
    (10pt italic). Missing date: `__________`;
  - `Effective AY {year}` (11pt). Missing: `Effective AY __________`.
- **One table per semester** that has checklist subjects, in year and semester order (First Year … Sixth Year; First
  Semester, Second Semester, Mid Year/Summer):
  - two band rows (year, semester), then the columns Catalogue No., Descriptive Title, No. of Units (Lec, Lab), Total
    Units, Prerequisite;
  - the subjects as saved. A null value prints *Not recorded*; blank and dash cells stay distinct; saved strings are
    not normalized;
  - a **Total** row with the semester total. It **includes NSTP** (unlike the OAD Checklist). A missing unit adds
    *Some units not recorded*;
  - a full-width **NOTE:** row: the Chair's comment for that semester on the version for CHED; always blank on the
    Final Version;
  - headers repeat when a table continues on the next page; a row never splits.
- **ELECTIVE COURSES** (only when the curriculum has elective options): one table with the same columns and no Total
  or NOTE row. Each saved elective group is a capitalized label row inside it. Elective options do not count toward
  totals.
- **Not printed** (changed Nov 24, 2026): the program components (PEOs, outcomes, relationship tables) and the
  curriculum map. Their data and their display on the curriculum page do not change; where they print is a later part
  of the work. Also no cover, closing notes, version or approval lines.

### Page frame and font

- Every page has the CLSU letterhead at the top and a footer with the **form code** on the left and **Page X of Y** on
  the right.
  - The form code is the setting `curriculum.program_of_study_form_code` (`.env`: `CURRICULUM_PROGRAM_OF_STUDY_FORM_CODE`).
    Default: the template's placeholder `ACA.XXX.YYY.F.00X (Revision No. X; MM DD, YYYY)` (the template marks it as a
    temporary DRAR code).
  - A long code wraps onto extra lines above, beside the page number, and the page's bottom margin grows to fit.
- Margins: 140pt top (below the letterhead), 83pt left, 68pt right, at least 78pt bottom.
- `ProgramOfStudyPageFrame` draws the frame after layout, so continued tables get it too.
- **Font: Libre Franklin** everywhere, as the templates use (12/14/11/10pt as above, tables 10pt).
  - Files: `public/fonts/libre-franklin/` (Regular, Bold, Italic static TTFs, with the SIL Open Font License `OFL.txt`),
    from the designer's project on GitHub (`impallari/Libre-Franklin`, downloaded Nov 24, 2026).
  - `ProgramOfStudyPageFrame::registerFonts()` registers them with Dompdf, as `OadPageFrame` does for Arimo.
- Column widths (16/32/8/8/9/27 %) were measured in Libre Franklin 10pt so codes like `ITELEC 4111` and the header
  "No. of Units" stay on one line.

## OAD details (Admin = OAD)

### The details box (changed Nov 24, 2026)

- Admin sees **Details for the Program of Study and OAD Checklist** in *Admin tools* on a curriculum that is
  **Waiting for CHED** or **approved**:
  - **BOR Resolution No.**: printed on both Program of Study versions and in the OAD Checklist header. Numbers only,
    optionally followed by a dash and a 4-digit year: `43` or `43-2024`. Anything else (`abc`, `43-24`, `43/2024`) is
    rejected with "Use numbers only, like 43 or 43-2024."
  - **Form code**: printed in the OAD Checklist footer, e.g. `ACA.OAD.YYY.F.183 (Revision No. 0; August 12, 2024)`.
  - **Date CHED noted the contents** (approved versions only): OLOI enters it when recording CHED's approval; Admin
    can correct it here. A valid date, not after today in the Philippines ("The CHED date cannot be in the future."). Sending one for a
    curriculum that is not approved is refused ("The CHED date can only be set on an approved curriculum.").
- Admin enters the BOR number while the curriculum is Waiting for CHED, so it prints on the version sent to CHED.
- Details belong to one curriculum version (keyed by record ID). The approved version keeps its proposal's record ID,
  so details saved while Waiting for CHED stay with it. A new revision starts with none.
- When OLOI returned an **older** curriculum (not a proposal) and its corrections are saved as a new proposal, its
  details move to that proposal, like its semester comments.
- All fields are optional and can be changed any time.
  - Whitespace-only input saves as empty.
  - Limits: 100 characters for the BOR number, 191 for the form code.
  - The last editor's user ID is recorded, and every change is a change log line.
- Only the OAD Admin and the Super Admin can save. Chairs and both OLOI roles get 403; so do the admins on a Draft, For
  Approval or For Revision curriculum.
  Unknown records get 404.
- The values live in `curriculum_oad_details`, not in the hashed snapshot; saving them never changes the snapshot or
  its hash.

### The CHED date (OLOI)

- OLOI's review form has **Date CHED noted the contents** in the Approve group. It is required for **Approved by OLOI
  and CHED** and **Approved by CHED** (a valid date, not after today in the Philippines), and ignored by every other
  button.
- The page checks it before the confirmation dialog opens; the server checks it again ("Enter the date CHED noted the
  contents.").
- It is saved in `curriculum_oad_details.ched_noted_on` in the same transaction as the approval, never in the
  snapshot. The approval's change log line adds "CHED noted the contents on {Month D, YYYY}."
- Curricula approved before Nov 24, 2026 have no date: the Final Version prints the blank until Admin enters one.

### Status on the curriculum page

- Everyone who can download the OAD Checklist (Super Admin, OAD Admin, OLOI Approver, the program's Chair) sees:
  - **OAD details complete**: both the BOR number and form code saved.
  - **OAD details pending**: one or both missing. It names the missing one(s): `Missing: BOR Resolution No.`, `Missing: form code`.
- The OLOI Viewer does not see the status (they cannot download the OAD Checklist).
- While Waiting for CHED, everyone who can download the version for CHED sees, when the BOR number is missing:
  *BOR Resolution No. not entered yet by OAD. It prints as a blank.*
- If `curriculum_oad_details` has not been migrated yet, the catalog still loads, every record shows pending, and a warning is logged.

## OAD Checklist

### Content

- **Header (first page):**
  - *Republic of the Philippines* / **CENTRAL LUZON STATE UNIVERSITY** / *Science City of Muñoz, Nueva Ecija*, centered on the page, with the CLSU seal (44pt) just to the left of these three lines, as on the official form;
  - OFFICE OF ADMISSIONS;
  - **CHECKLIST - {PROGRAM IN CAPITALS}**, plus `MAJOR IN {MAJOR}` when the record has a major;
  - `(BOR Res. No. {number}; Effective SY {year})`. A missing value prints as `________`.
- **Body:** ordinal year headings (FIRST YEAR …). Per semester (First Semester, Second Semester, Mid Year / Summer) a table with:
  - columns Catalogue No., Descriptive Title, Units, Grade (blank line) and Prerequisite;
  - the semester total under Units.
- **NSTP rule (OAD Checklist only):** a subject whose code starts with `NSTP` (ignoring case and leading spaces):
  - prints its units in brackets, e.g. `[3]`;
  - is left out of the semester and overall totals.
  - Example: BSIT first-year semesters total 20 and the program totals 146, as on the official form.
- **Totals:** `Total No. of Units` sums the checklist rows (not elective options), without NSTP. Missing units add *Some units not recorded*.
- **Bottom of page 1, always (as on the official form):** `Name: ____` with `Total No. of Units: {total}` under it on the left, and `Prepared by: ____ Records-in-Charge` on the right.
  - `OadPageFrame` draws this block on page 1 only. The page 1 bottom margin (`@page :first`) is taller, so the semester tables stop above it.
  - It is not repeated after the last semester.
- **After the last semester:** blank lines for `TOTAL NO. OF SUBJECTS PASSED`, `TOTAL NO. OF UNITS PASSED`, `TOTAL WEIGHTED AVERAGE`, `GRADE POINT AVERAGE` and `Rechecked:`.
- **Electives:** *List of Professional Electives*, one table per saved elective group (Catalogue No., Descriptive Title, Units, Pre-requisite). Each group is kept on one page.
- **Footer on every page:**
  - the form code on the left (`Form code pending` when missing). A long code wraps onto extra lines above, and the page's bottom margin grows to fit;
  - *Not valid without seal or with erasure or alteration.* on the right.
- A4, monochrome. Rows print exactly as saved.
- **Font: Arimo** (same character widths as Arial, which the official form uses; supports accented letters such as ñ).
  - Files: `public/fonts/arimo/` (Regular, Bold, Italic, with its SIL Open Font License `OFL.txt`), from the Arimo project on GitHub (`googlefonts/Arimo`).
  - `OadPageFrame::registerFonts()` registers them with Dompdf. Dompdf copies them once into `storage/fonts/` (git-ignored), set as `fontDir` in `PdfSupport`.

## Safety

- Dompdf runs with remote fetching, PHP and JavaScript disabled. Blade escapes all saved text (including OAD details and
  semester comments); literal markup is printed, not executed.

## Sequences (Typical Flow)

1. A Chair may write a note per semester in the editor's NOTE boxes while it is a Draft (it prints in that
   semester's NOTE row), then submits; OLOI
   chooses **Approved by OLOI, waiting for CHED**. The curriculum is Waiting for CHED.
2. Admin (OAD) opens it and saves the BOR Resolution No. in *Details for the Program of Study and OAD Checklist*.
   Until then the page shows the missing-BOR hint.
3. OLOI clicks **Download for CHED submission (PDF)** and sends it to CHED outside the system.
4. If CHED returns it, OLOI chooses **Return for corrections in accordance with CHED**; the Chair corrects it in the editor and
   may add or edit a note per semester there, which prints in that semester's NOTE row the next time it goes to CHED.
5. When CHED notes the contents, OLOI chooses **Approved by CHED** and enters the date CHED noted them. The curriculum
   becomes the next official version, keeping its BOR number.
6. Admin saves the OAD Checklist form code (and corrects the CHED date if needed). The status changes to *OAD details complete*.
7. A Chair (for their program) or Admin clicks **Download Program of Study (PDF)** (the Final Version) or
   **Download OAD Checklist (PDF)**. The server checks access again, builds the PDF from the saved record (plus the OAD
   details) and returns it as a file.
