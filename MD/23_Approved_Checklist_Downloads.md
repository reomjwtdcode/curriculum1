# Approved checklist PDF downloads

Latest presentation adjustment: the program name and recorded major now appear once above the first table. The program footer, page numbers and closing version/approval/effectivity, overall-total and blank-cell explanation notes are removed at the user's request. Semester Total rows and all source values remain unchanged. Natural page breaks remain necessary for long checklists; only visible pagination numbering is removed. This supersedes the footer and closing-note descriptions below.

## User-supplied table format

The November 9 screenshot references supersede the initial styled PDF layout. Exports now use compact monochrome tables, centered ordinal year/semester bands, Catalogue No., Descriptive Title, grouped No. of Units (Lec/Lab), Total Units and Prerequisite columns. Totals occupy the corresponding unit cells. Elective groups follow the checklist. Yellow source highlights are deliberately omitted. Each page carries the program name (and recorded major) at bottom left and its standalone page number at right; numbering starts at 1, not the source document's 12. Saved version/effectivity and overall totals remain in a small closing note. No source data is changed.

The BSIT regression fixture was rendered and visually checked across three pages with this format. Pagination adapts to each curriculum's actual rows; the screenshot's exact page breaks are not hardcoded.

## Download navigation fix

The PDF anchor declares the native `download` attribute. The existing `initializeNavigationLoading()` handler in `public/js/shared/http.js` excludes these links from its blocking page-navigation overlay. An attachment does not navigate away or trigger a new page load; without this attribute, saving or cancelling the browser download left the page inert behind "Opening page...". The feature test checks the attribute for all three roles. Authorization and server attachment headers are unchanged.

Confirmed November 9, 2026: every existing role can download checklists, but only for approved curricula. Existing record visibility still applies: Chairs retain assigned-program scope; Admin and OLOI retain their broader catalog scope. Approval and activation are separate. Historical approved versions remain downloadable, including while a new revision proposal is pending.

The curriculum detail toolbar displays **Download checklist (PDF)** through the shared `download-curriculum` Gate. `AccessScope::canDownload()` requires approval status `approved`, a non-proposal record, and `canView()`. The authenticated GET route `/curricula/{curriculum}/download` checks the same Gate before rendering and limits requests to 20 per minute. Inaccessible, removed and unknown records return 404; visible unapproved records return 403. Catalog failure returns 503, never a fixture fallback.

`CatalogController::download()` delegates to `Export/ChecklistPdf` and returns a typed `PdfDocument` as an attachment with private, no-store caching. The service uses the catalog's authoritative snapshot and shared checklist grouping, including database-backed publication snapshots when configured. It never serves the original uploaded PDF or writes scheduling data. Dompdf 3.1 renders escaped Blade templates with remote fetching, PHP and JavaScript disabled.

The A4 PDF includes program, major/track where recorded, curriculum label/version, approval status, recorded effectivity, semester courses, elective slots, lecture/laboratory/total units, prerequisites and totals. Elective/specialization choices appear separately and do not inflate totals. Blank and dash values remain distinct; null values are labelled Not recorded. Table headings repeat across pages and footers include page counts. Both manual and imported records use this same generated export.

Program-component and resource-requirement sections are not yet stored by the module. They remain future work for the broader agreed curriculum export; no source sections or institutional requirements are fabricated. Cover, rationale and revision highlights are excluded.

Dependency installation and verification use the existing PHP 8.4 executable: the pre-existing locked Symfony CSS selector requires PHP 8.4, although the default CLI points to PHP 8.3. No unrelated dependencies were upgraded. Relevant regression coverage lives in `tests/Feature/CurriculumDownloadTest.php`; the ignore rules explicitly retain this new test.

Verification: download, access and architecture regressions passed (14 tests, 319 assertions), including multi-page output, escaped source markup, blank/dash preservation and all three role scopes. Blade compilation, Pint and whitespace checks passed. The explicit BSIT regression fixture generated a five-page PDF for visual inspection; all pages had readable tables, repeated headers, preserved cells and page numbers. This fixture was not added to the live catalog. Browser interaction review remains separate from PDF rendering verification.
