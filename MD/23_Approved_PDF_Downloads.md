# Approved curriculum PDF downloads

Approved curricula can be downloaded as two generated A4 PDFs:

1. **Program of Study**: program components, curriculum map and the Program of Study tables (OVPAA / CHED notation).
2. **OAD Checklist**: the Office of Admissions form (e.g. `ACA.OAD.YYY.F.183` for BSIT) used by the Records-in-Charge.

Design: `docs/superpowers/specs/2026-11-17-oad-checklist-design.md`.

## Files Used (Source of Truth)

- Controller and routes
  - `app/Http/Controllers/Curriculum/Shared/CatalogController.php` (`downloadProgramOfStudy()`, `downloadOadChecklist()`)
  - `routes/web.php`:
    - `GET /curricula/{curriculum}/download` (`curricula.download.program-of-study`, Program of Study, 20 requests per minute)
    - `GET /curricula/{curriculum}/download/oad-checklist` (`curricula.download.oad-checklist`, 20 requests per minute)
    - `PUT /curricula/{curriculum}/oad-details` (`curricula.oad-details.update`, Admin only)
  - `app/Http/Controllers/Curriculum/Admin/OadDetailsController.php`, `app/Http/Requests/Curriculum/OadDetailsRequest.php`
- Services and data
  - `app/Services/Curriculum/Export/PdfSupport.php`: shared record lookup, Dompdf options and filenames.
  - `app/Services/Curriculum/Export/ProgramOfStudyPdf.php`: Program of Study.
  - `app/Services/Curriculum/Export/ProgramOfStudyPageFrame.php`: Program of Study letterhead and footer.
  - `app/Services/Curriculum/Export/OadChecklistPdf.php`, `OadChecklistRows.php` (rows, NSTP rule, totals), `OadPageFrame.php` (OAD footer).
  - `app/Services/Curriculum/Publication/OadDetailsService.php`, `app/Models/Cais/OadDetail.php` (table `curriculum_oad_details`).
  - `app/Data/Curriculum/PdfDocument.php`
  - Access: `CurriculumPolicy::download` → `AccessScope::canDownload()` (Gate `download-curriculum`);
    `CurriculumPolicy::manageOadDetails` → `AccessScope::canManageOadDetails()` (Gate `manage-oad-details`).
- Views and assets
  - `resources/views/curriculum/shared/catalog/program-of-study-pdf.blade.php` (Program of Study), `catalog/oad-checklist-pdf.blade.php` (OAD Checklist)
  - `catalog/curricula.blade.php` (both download buttons), `catalog/partials/oad-status.blade.php`, `catalog/partials/oad-details.blade.php`
  - `public/images/clsu-pdf-letterhead.jpeg` (from the user's `Header and Footer.docx`, unchanged)
  - `public/images/clsu-seal.png` (seal cropped from the letterhead, for the OAD Checklist)
  - `public/fonts/arimo/` (OAD Checklist font, SIL OFL)
- Tests
  - `tests/Feature/CurriculumDownloadTest.php`, `tests/Feature/OadChecklistPdfTest.php`, `tests/Feature/OadDetailsTest.php`, `tests/Unit/OadChecklistRowsTest.php`

## Who can download (changed Nov 17, 2026)

- **Admin (OAD)** and **Department Chairs** download both PDFs. Chairs only for the programs assigned to them.
- **OLOI views curricula in the system but cannot download either PDF.** The buttons are hidden and the routes answer 403.
  - This replaces the Nov 9, 2026 rule that every role could download.
- Only **approved** curricula (approved by OLOI and CHED) can be downloaded. A curriculum *Waiting for CHED* cannot (`MD/28_Approval_Stages.md`). Older approved versions stay downloadable, including while a new revision proposal is pending.
- Approval and activation are separate; downloading does not depend on activation.

## Conditions (If / Then)

### Access

- If the record is approved, not a proposal, the user can view it, and the user is Admin or a Department Chair:
  - Then the PDF is returned as an attachment with private, no-store caching.
- If the record is visible but not approved (including a version reset to Draft), or the user is OLOI:
  - Then 403.
- If the record is unknown, removed, or not visible to the user:
  - Then 404.
- If the catalog cannot be loaded:
  - Then 503. There is never a fixture fallback.
- If a download link is clicked:
  - Then it carries the `download` attribute, so the "Opening page…" overlay in `public/js/shared/http.js` is not shown.

### Filenames

- Both PDFs use one scheme: `{program-slug}-v{version}-program-of-study.pdf` and `{program-slug}-v{version}-oad-checklist.pdf`.
- The slug comes from the base program name, cut to 100 characters.

## Program of Study

### Content and order

- The PDF uses the saved snapshot only. It never serves the originally uploaded PDF and never writes scheduling data.
- First page: a centered title block:
  - *Office of the Vice President for Academic Affairs* (bold italic);
  - **Program of Study for CHED Notation**;
  - the program and major;
  - *Effective Academic Year* with the saved year when known.
- Then, each section starting on a fresh page:
  1. Program Educational Objectives (numbered 1., 2., …; heading with its saved section number) and the outcome statements under their italic section headings (`MD/24_Program_Outcomes.md`).
  2. The outcome-to-PEO relationship tables with checkmarks. More than six PEOs continue in labelled column groups.
  3. The curriculum map, if saved (`MD/25_Curriculum_Map.md`):
     - up to 24 outcome columns per table for short codes, 12 for long ones;
     - subject rows repeat for extra column groups.
  4. Program of Study, then the elective choices.
- Older records with only a checklist start directly with Program of Study.
- Nothing missing is invented: no CMO comparison tables, resource requirements, cover, rationale, or performance indicators.

### Program of Study table

- Compact monochrome tables with ordinal year/semester bands.
- Columns: Catalogue No., Descriptive Title, No. of Units (Lec/Lab), Total Units, Prerequisite.
- Semester totals sit in the matching unit cells. They **include NSTP**.
- Elective/specialization choices are listed after the checklist and do not inflate totals.
- Blank and dash cells stay distinct; a null value prints as *Not recorded*. Saved strings are not normalized.
- Table headers repeat across pages.
- No yellow source highlights; page breaks follow the actual rows.

### Page frame (from `Header and Footer.docx`, Nov 15, 2026)

- Every page has:
  - the CLSU letterhead image at the top;
  - a right-aligned footer with the program, the major (when recorded) and `Effective AY` with the saved year. A missing year is omitted, never invented.
- No page numbers. No closing notes (version/approval/effectivity, overall totals, blank-cell explanations).
- Margins: 140pt top, 83pt left, 68pt right, at least 78pt bottom (the bottom grows for wrapped footer lines).
- `ProgramOfStudyPageFrame` draws the frame after layout, so continued tables get it too.
- Font: DejaVu Sans (Unicode). 10pt narrative, 9pt matrices, 8pt checklist.

## OAD Checklist

### OAD details (Admin = OAD)

- On an approved curriculum's page, Admin sees **OAD details for the OAD Checklist** with two fields:
  - **BOR Resolution No.**: printed in the header. Numbers only, optionally followed by a dash and a 4-digit
    year: `43` or `43-2024`. Anything else (`abc`, `43-24`, `43/2024`) is rejected with
    "Use numbers only, like 43 or 43-2024."
  - **Form code**: printed in the footer, e.g. `ACA.OAD.YYY.F.183 (Revision No. 0; August 12, 2024)`.
- Details belong to one curriculum version (keyed by record ID). A new approved version starts with none.
- Both fields are optional and can be changed any time.
  - Whitespace-only input saves as empty.
  - Limits: 100 characters for the BOR number, 191 for the form code.
  - The last editor's user ID is recorded.
- Only Admin can save. Chairs and OLOI get 403. Proposals and unknown records get 404.
- The values live in `curriculum_oad_details`, not in the hashed approved snapshot.

### Status on the curriculum page

- Admin and Chairs who can download see:
  - **OAD details complete**: both values saved.
  - **OAD details pending**: one or both missing. It names the missing one(s): `Missing: BOR Resolution No.`, `Missing: form code`.
- OLOI does not see the status (they cannot download).
- If `curriculum_oad_details` has not been migrated yet, the catalog still loads, every record shows pending, and a warning is logged.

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
  - The Program of Study keeps DejaVu Sans.

## Safety

- Dompdf runs with remote fetching, PHP and JavaScript disabled. Blade escapes all saved text (including OAD details); literal markup is printed, not executed.

## Sequences (Typical Flow)

1. OLOI approves a curriculum.
2. Admin (OAD) opens it in the catalog and saves the BOR Resolution No. and form code. The status changes to *OAD details complete*.
3. A Chair (for their program) or Admin clicks **Download Program of Study (PDF)** or **Download OAD Checklist (PDF)**. The buttons show only if `download-curriculum` allows it.
4. The server checks access again, builds the PDF from the snapshot (plus the OAD details for the checklist) and returns it as a file.
