# Approved checklist PDF downloads

Approved curricula can be downloaded as a generated A4 PDF: program components, curriculum map, and Program of Study.

## Files Used (Source of Truth)

- Controller and route
  - `app/Http/Controllers/Curriculum/Shared/CatalogController.php` (`download()`)
  - `routes/web.php` (`GET /curricula/{curriculum}/download`, `curricula.download`, 20 requests per minute)
- Services and data
  - `app/Services/Curriculum/Export/ChecklistPdf.php` (builds the PDF from the saved snapshot)
  - `app/Services/Curriculum/Export/PdfPageFrame.php` (letterhead and footer on every page)
  - `app/Data/Curriculum/PdfDocument.php`
  - Access: `CurriculumPolicy::download` → `AccessScope::canDownload()` (named Gate `download-curriculum`)
- Views and assets
  - `resources/views/curriculum/shared/catalog/pdf.blade.php`, `catalog/curricula.blade.php` (the download button)
  - `public/images/clsu-pdf-letterhead.jpeg` (from the user's `Header and Footer.docx`, unchanged)
- Tests
  - `tests/Feature/CurriculumDownloadTest.php`

## Who can download (confirmed Nov 9, 2026)

- Every role can download, but **only approved curricula**, and only those they can see: Chairs their assigned programs; Admin and OLOI the wider catalog.
- Older approved versions stay downloadable, including while a new revision proposal is pending.
- Approval and activation are separate; downloading does not depend on activation.

## Conditions (If / Then)

### Access

- If the record is approved, not a proposal, and the user can view it:
  - Then the PDF is returned as an attachment with private, no-store caching.
- If the record is visible but not approved (including a version reset to Draft):
  - Then 403.
- If the record is unknown, removed, or not visible to the user:
  - Then 404.
- If the catalog cannot be loaded:
  - Then 503. There is never a fixture fallback.
- If the download link is clicked:
  - Then it carries the `download` attribute, so the "Opening page…" overlay in `public/js/shared/http.js` is not shown.

### Content and order

- The PDF uses the saved snapshot only. It never serves the originally uploaded PDF and never writes scheduling data.
- First page: a centered title block — *Office of the Vice President for Academic Affairs* (bold italic), **Program of Study for CHED Notation**, the program and major, and *Effective Academic Year* with the saved year when known.
- Then, each section starting on a fresh page:
  1. Program Educational Objectives (numbered 1., 2., …; heading with its saved section number) and the outcome statements under their italic section headings (`MD/24_Program_Outcomes.md`).
  2. The outcome-to-PEO relationship tables with checkmarks. More than six PEOs continue in labelled column groups.
  3. The curriculum map, if saved (`MD/25_Curriculum_Map.md`): up to 24 outcome columns per table for short codes, 12 for long ones; subject rows repeat for extra column groups.
  4. Program of Study, then the elective choices.
- Older records with only a checklist start directly with Program of Study.
- Nothing missing is invented: no CMO comparison tables, resource requirements, cover, rationale, or performance indicators.

### Program of Study table

- Compact monochrome tables: ordinal year/semester bands; columns Catalogue No., Descriptive Title, No. of Units (Lec/Lab), Total Units, Prerequisite.
- Semester totals sit in the matching unit cells. Elective/specialization choices are listed after the checklist and do not inflate totals.
- Blank and dash cells stay distinct; a null value prints as *Not recorded*. Saved strings are not normalized. Table headers repeat across pages.
- No yellow source highlights; page breaks follow the actual rows.

### Page frame (from `Header and Footer.docx`, Nov 15, 2026)

- Every page: the CLSU letterhead image at the top and a right-aligned footer with the program, the major (when recorded) and `Effective AY` with the saved year. A missing year is omitted, never invented.
- No page numbers. No closing notes (version/approval/effectivity, overall totals, blank-cell explanations).
- Margins: 140pt top, 83pt left, 68pt right, at least 78pt bottom (the bottom grows for wrapped footer lines). `PdfPageFrame` draws the frame after layout, so continued tables get it too.
- Font: DejaVu Sans (Unicode). 10pt narrative, 9pt matrices, 8pt checklist.

### Safety

- Dompdf runs with remote fetching, PHP and JavaScript disabled. Blade escapes all saved text; literal markup is printed, not executed.

## Sequences (Typical Flow)

1. A user opens an approved curriculum in the catalog.
2. They click **Download checklist (PDF)**; the button shows only if `download-curriculum` allows it.
3. The server checks access again, builds the PDF from the snapshot and returns it as a file.
