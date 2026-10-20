# Curriculum PDF Import

Latest user clarification: when a PDF has no Lab column, assign all printed total units to lecture and set laboratory units to zero. Raw extracted cells remain unchanged for provenance. This supersedes earlier notes leaving the unprinted lecture field null; existing Lab columns still retain blank/dash values. Re-extract for updated previews; saved curricula are not rewritten automatically.

Removed-PDF reimport fix: duplicate detection now checks database withdrawal state when the database catalog is enabled. A withdrawn matching record is retained and a replacement receives a new deterministic record ID; active matches still block duplicates. Concurrent previews resolve to the same replacement ID, retaining save locking/idempotency. Old PDF/JSON/database history is not overwritten. Verification: 19 focused tests passed, one optional PDF skipped (1,316 assertions), including withdraw/reimport, source retention and active duplicate rejection.

Standalone BSIT elective appendix fix: automatic page selection now includes the adjacent professional-elective table page even without year/semester headings. Major headings above `Professional electives` become elective-group labels, preserving options separately from checklist rows and unit totals. Re-extract the PDF to obtain a corrected preview; already saved curricula are not silently changed. See `MD/12_Checklist_PDF_Formats.md`.

The PDF import form now includes a searchable College filter above Program. All colleges initially exposes all 31 base programs; selecting a college narrows that list. Changing college clears Program/Major and invalidates the previous extraction preview. College is a UI filter only: the server continues to derive college ownership from the validated manifest program, not a submitted college value.

October 19: reviewed saved imports can now be validated for explicit Eloquent publication with `curriculum:publish RECORD_ID`. Writing additionally requires `--write`, enabled publication, confirmed mappings and the pending publication migration. PDF checksum validation and complete source snapshots preserve provenance. Browser Save continues to use private records. See `MD/13_Eloquent_Publication_Walkthrough.md`; no live records were published in this session.

October 16 follow-up: the shared page now versions all public JavaScript modules by content hash through `CurriculumScripts` and an import map. This addresses stale prerequisite code continuing to call `crypto.randomUUID()` after the fallback was installed. A fresh page load fetches changed modules, including nested imports.

October 16 browser compatibility fix: PDF review row initialization no longer requires `crypto.randomUUID()`. A `getRandomValues()` UUID v4 fallback supports HTTP LAN hosts; existing prerequisite row IDs remain stable. Refresh the page to load the updated public JavaScript module.

October 16: standalone BAFIL and Agriculture checklists now extract without a Program of Study heading. Supported table headers and year/semester headings identify their pages. Centered title headers and wrapped codes are handled. A missing Lab column produces zero laboratory units with a review note; raw cells remain unchanged and an unprinted lecture cell stays null. Existing blank/dash cells under a Lab header remain unchanged. See `MD/12_Checklist_PDF_Formats.md` for verification and remaining browser checks.

Frontend update (October 12): Laravel 10 + Blade + Tailwind + native JavaScript; Livewire is removed. See `MD/08_Native_JavaScript_Refactor.md` for current endpoints, requests, validation, and verification. Older verification counts below describe earlier checkpoints.

Select a program, extract and review its Program of Study, and save each new curriculum upload as version 1.

For documents whose layout cannot be extracted reliably, choose **Enter the checklist manually** on the import page or **Manual Entry** in the explorer. This separate, PDF-optional workflow is documented in `MD/06_Manual_Curriculum_Entry.md`. Existing PDF validation, duplicate detection, source retention, and review rules remain in effect.

Program and Major/Track are separate linked searchable selectors in both workflows; `MD/07_Program_Major_Selection.md` documents the 31 base-program choices and their resolution to all 43 original inventory entries. PDF previews are bound to that resolved entry. Changing either selection invalidates the preview; saved records retain local base-program and major metadata without assigning CAIS IDs.

PDF row review shares the searchable multiple-prerequisite selector described in `MD/06_Manual_Curriculum_Entry.md`. Choices come from strictly earlier semesters in the current checklist. Extracted prerequisite values initialize the optional specific-requirements text field verbatim; no subject links are guessed from source wording. Reviewed selections and text are saved separately, and Laravel builds the catalog's prerequisite display value after validating membership and placement. The retained PDF and raw extraction remain the original source. Same-semester/later/missing/self selections are rejected, and row edits/removal leave invalid selections visible for correction.

Prerequisite-selector verification: 31 focused PHP tests passed (1,141 assertions), ten JavaScript tests passed, and the production build passed. The unchanged real BSIT extraction fixture passed; one optional Psychology PDF test was skipped because its reference-file setting was absent. Browser interaction remains unverified. See `MD/06_Manual_Curriculum_Entry.md` for the covered prerequisite conditions.

## Why private import storage

The integration developer's permission to add attributes/connecting tables and the October 10 CAIS schema findings are recorded in `MD/03_CAIS_Database_Map.md`. The known program, major, subject, and schedule tables provide a basis for database persistence. Private storage remains the current implementation while series identity, major membership, missing source fields, and database publication are implemented; the authorization itself is no longer pending.

On October 11, 2026, the user relayed the project lead's permission to use `tbl_subjects` for module subject records. The target table is settled; the 43 reference programs still need authoritative CAIS ID mappings, and series/major/source-value storage and publication remain to be implemented. The host checklist query remains uninspected and requires compatibility review. This workflow stores complete PDFs and reviewed checklists privately and immediately exposes them through the existing catalog. It does not guess official IDs or modify `tbl_subjects`, `tbl_curriculum`, version mappings, active selections, or scheduling references. Saving an upload is not an approval or activation.

## Files Used (Source of Truth)

- Entry, access, and UI
  - `routes/web.php`: `/curricula/import`, named `curricula.import`, guarded by `can:import-curricula`.
  - `app/Providers/AppServiceProvider.php`: local/testing import ability; host CAIS must define production permission.
  - `app/Http/Controllers/Curriculum/CurriculumController.php`: upload, review state, rate limiting, and save actions.
  - `resources/views/index.blade.php`: shared layout and public JavaScript asset base.
  - `resources/views/curriculum/import.blade.php`.
  - `resources/views/curriculum/partials/row-template.blade.php`.
  - `resources/views/curriculum/partials/prerequisite-fields.blade.php` and `public/js/prerequisites.js`.
  - `resources/views/components/searchable-select.blade.php` and `field-error.blade.php`.
- Extraction and storage
  - `app/Services/Curriculum/Import/ProgramOfStudyExtractor.php`.
  - `smalot/pdfparser`, declared in `composer.json` and pinned in `composer.lock`.
  - `config/curriculum_imports.php` and `.env.example`.
  - `app/Services/Curriculum/Import/CurriculumImportStore.php`.
  - `app/Services/Curriculum/Validation/ChecklistPrerequisites.php`.
  - `app/Services/Curriculum/Reference/ProgramManifest.php`.
  - `database/imports/clsu-programs.json`: all 43 user-supplied program entries.
- Catalog integration
  - `app/Services/Curriculum/Catalog/CatalogRepository.php` and `CatalogExplorer.php`.
  - `resources/views/curriculum/explorer.blade.php`.
  - `resources/views/curriculum/curricula.blade.php` and `checklist-table.blade.php`.
- Cleanup and verification
  - `app/Console/Commands/PruneCurriculumImportDrafts.php`.
  - `app/Console/Kernel.php`.
  - `tests/Feature/CurriculumImportTest.php`.
  - `tests/Feature/BsitTestCatalogTest.php`.

## Conditions (If / Then)

### Upload and extraction

- If a PDF is selected:
  - Then hide the native “Choose File” button and retain the filename in the same input. Clicking or keyboard-activating the input can choose a replacement; selecting a different file still invalidates the preview. If the selection becomes empty, show the button again. Native JavaScript tracks selection and `resources/css/app.css` styles its file-selector button.

- If importing a document:
  - Then require an existing reference program, a curriculum name of at most 180 characters, and a PDF no larger than 2 MB.
  - Then validate the server-detected MIME type and `.pdf` extension. Retain the original filename only as display metadata; use generated storage paths.
  - Then accept an optional effective-year label up to 40 characters, without extracting it from dates or inventing effectivity.
- If optional page numbers are supplied:
  - Then require both first and last page, positive integers, in order, within the actual PDF and the 150-page document limit.
  - Then use PDF page numbers rather than printed page labels.
- If no page range is supplied:
  - Then search for the Program of Study heading and collect its table pages until the next numbered section or a page without tables.
- If a table has recognizable code, title, and unit columns:
  - Then detect column positions again on each page with headers; continuation pages may resize their columns. Preserve whitespace fragments and adjacent subtotal digits.
  - Then capture bracketed subject units such as `[3]` numerically, retain the printed notation in source rows, and warn that inclusion in semester totals needs review. Do not derive printed total units from lecture plus laboratory values.
  - Then map columns by their headers, carry year/semester context across page breaks, join extracted continuation lines, and retain raw cell rows with source pages.
  - Then keep blank cells, dash cells, and absent columns distinct. Join PDF wrapping without normalizing internal spelling, case, or spaces.
  - Then separate elective slots from option lists and flag missing placement/units, unrecognized rows, and printed subtotal discrepancies for review.
- If the PDF is scanned without text, encrypted/unreadable, has an unrecognized table layout, exceeds 150 pages, or yields no checklist rows:
  - Then show an actionable extraction error and create no curriculum record. There is no OCR or AI fallback.
- If more than five extraction attempts are made per IP within a minute:
  - Then rate-limit the action. Disabling UI buttons does not replace this server check.

### Review and validation

- If extraction succeeds:
  - Then show the selected program, source pages, checklist count/unit total, separate elective-option count, and extraction notes.
  - Then allow row corrections, additions, removals, and entry-type/group changes before saving.
  - Then require explicit confirmation that the user checked the program and checklist against the PDF.
- If the program, curriculum name, effective year, page range, or file changes:
  - Then invalidate the preview and require extraction again. Save uses the server-held preview metadata.
- If saving reviewed rows:
  - Then allow only the known checklist fields, with 1-500 rows and at least one checklist course/slot.
  - Then require code (100-character limit), title (1,000), total units (0-100), and a source page from the extracted section.
  - Then require year 1-10 and semester 1-4 for checklist rows. Summer/midyear is represented as semester 3.
  - Then require a named group for elective options. Optional lecture/lab cells allow 40 characters; prerequisites allow 2,000; elective groups allow 255.
  - Then preserve values rather than silently correcting printed arithmetic or spelling discrepancies.
- If a preview expires after two hours or belongs to another session:
  - Then reject saving it and ask for extraction again.

### Versioning, duplicate submissions, and persistence

- If a reviewed upload is saved:
  - Then force version 1 server-side. Neither the PDF filename nor a public field sets the version.
  - Then create a distinct curriculum series and show it in viewing, filtering, history, and comparison.
  - Then retain the complete PDF, SHA-256, original extraction, reviewed rows, source pages, extraction observations, and creation timestamp.
- If the exact PDF bytes have already been saved for the selected program:
  - Then reject another import, even if its filename or curriculum label differs.
- If the same successful save request is replayed:
  - Then return the same curriculum ID without inserting another record.
- If different uploads have the same program/year:
  - Then keep them as independent V1 curricula. Do not auto-increment, replace, or hide one as an older revision of another.
- If saving concurrently:
  - Then lock the deterministic program/document identifier, retain the source PDF, and atomically publish the complete JSON manifest last.
- If a write or extraction service fails unexpectedly:
  - Then show a safe inline error and log the operation with its exception class once, without file contents or raw exception details.

Private local paths:

| Path under `storage/app/curriculum-imports/` | Purpose |
| --- | --- |
| `drafts/{uuid}.pdf` | Temporary source while a preview is reviewed; preview data is in the configured Laravel cache. |
| `sources/{import-id}.pdf` | Full retained source PDF for a saved curriculum. |
| `records/{import-id}.json` | Atomically published metadata, reviewed checklist, and original extraction. |

Back up both `records` and `sources`. The workflow requires a writable persistent local disk and a Laravel cache supporting locks. It is not an S3 or multi-node storage implementation.

### Access and cleanup

- If the application is local/testing:
  - Then the default `import-curricula` ability permits testing the workflow.
- If running in production without a CAIS permission implementation:
  - Then importing is denied. Recheck the ability on the route and each HTTP request; do not enable production imports merely by setting `APP_ENV=local`.
- If an unsaved draft is older than three hours and no longer has a cached preview:
  - Then the hourly cleanup command removes its temporary PDF. Saved sources and manifests are outside the cleanup directory and are retained.

## Sequences (Typical Flow)

1. Click **Import curriculum** in the explorer.
2. Search for the program, choose its major/track if listed, enter a curriculum name, optionally enter confirmed effectivity, and select the Contents Noted PDF.
3. Click **Extract Program of Study**. If detection fails, provide the PDF page range and retry with a supported text PDF, or use manual entry to transcribe the checklist without extraction.
4. Review the extracted rows and totals against the original; correct extraction errors and check elective groups separately.
5. Confirm review and choose **Save curriculum · Version 1**.
6. The explorer opens the saved checklist with a success message. Other programs' curricula and previous uploads remain available.

## Setup and operation

Use a PHP runtime compatible with `composer.json` and install the pinned PHP dependencies:

```powershell
composer install
npm run build
```

Smalot parses selectable PDF text inside the PHP request; no Python runtime or subprocess is required. The web-server account must be able to write private storage and cache. The 2 MB limit matches this development PHP runtime's `upload_max_filesize=2M`; changing the application limit also requires matching PHP, web-server, and request timeouts and proxy upload limits.

`tmp/pdf-tools/` contains temporary Python PDF tooling from earlier document inspection. It is excluded by `.gitignore` and removed from Git tracking; local files are retained. Do not commit these dependencies or include them in application deployment. Committing and pushing this cleanup removes them from the current remote tree; existing Git history is unchanged.

Run Laravel's scheduler for hourly expired-draft cleanup, or invoke:

```powershell
php artisan curriculum:prune-import-drafts
```

## Verification and supported layouts

Verified on October 8, 2026: the complete PHP suite passed 42 tests / 1,158 assertions and the asset build passed. The real BSIT PDF extraction ran successfully, rather than being skipped, on this machine. `composer audit --locked` found no advisory for Smalot; it reported four advisories against the locked Laravel 10 framework. Those remain unresolved under the project's Laravel 10 constraint until an upgrade is separately authorized and planned.

`php artisan test --filter=CurriculumImportTest` covers multi-program persistence, V1 semantics, duplicate/replayed submissions, review and save, invalid inputs, MIME/size validation, forbidden access, session/expiry boundaries, retained source values, and draft cleanup. Its real PDF check uses `BSIT_REFERENCE_PDF` when set, otherwise the supplied local BSIT file if available; it explicitly skips when that document is absent.

The subject-unit correction was verified with both actual PDFs: 13 import tests / 964 assertions passed. Set `PSYCHOLOGY_REFERENCE_PDF` to run the Psychology regression check, which covers all 41 subject totals, pages 12–15, nine printed semester totals, bracketed NSTP units, and summer placement. Existing previews retain their earlier extraction; click **Extract Program of Study** again to apply the fix.

The real-PDF regression check exercises Smalot's layout-aware extraction, continued rows, elective groups, blank and dash cells, source pages, and printed-unit warnings. The BSIT example extracts 50 checklist entries / 152 units plus 18 elective options, matching the reviewed source fixture across all imported fields. Table-based PDFs from other programs are supported by header matching and review; arbitrary layouts and scanned documents are not guaranteed. No browser or screen-reader verification was available in this session.

See `docs/curriculum-module.md`, `docs/curriculum-erd.md`, and `docs/bsit-checklist-reference.md` for the pending CAIS mapping and source-preservation requirements.
# PDF review layout update

The PDF upload field displays naming guidance and a dynamic example based on the selected program and major. `CurriculumFilename` now enforces the rule in `CurriculumImportStore::preview` before hashing, duplicate checks, extraction or draft storage. Filenames must contain the full base program name and, when selected, `major in` plus the major name. Case and space/underscore/hyphen differences are ignored; prefix/suffix labels are allowed with word boundaries. Mismatches return a `pdf` validation error with the expected name. Existing saved records are not renamed or revalidated. Filename matching does not verify PDF contents; review remains required.

Statistics checklist: parenthesized elective annotations printed beneath a course code (for example `(Stat Elec 1)`) stay with that course when all other cells on the annotation line are empty. They must not create incomplete subjects. The original annotation is retained in the code.

Total-row correction: standalone Total/Subtotal labels are excluded from subject rows even when their numeric units are missing or misaligned. Readable totals still feed the existing subtotal checks. Existing saved records and open previews are not rewritten; extract again to apply the parser correction.

Semester code `3` is displayed as **Mid Year/Summer** in preview/revision groups, semester totals, prerequisite choices and saved checklist headings. Stored numeric values remain unchanged for ordering and validation.

Reimport correction: in database catalog mode, only non-withdrawn publications for the same program/PDF block duplicates, including surviving revisions. Retained JSON files without database publications reserve their old IDs but do not block a new import generation. Files remain in `storage/app/curriculum-imports/records/` and PDFs in `storage/app/curriculum-imports/sources/`; they are not automatically restored to the catalog.

Before confirmation, the PDF preview now uses the same compact semester groups and Edit summaries as revision editing. Elective options are grouped separately. Search matches subject code/title without removing rows from the save payload; Close all editors collapses the fields. Instructions are under Help, while extraction warnings remain visible. Review confirmation and explicit Save as version 1 remain required; extraction does not publish a curriculum.

