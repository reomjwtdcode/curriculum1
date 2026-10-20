# Manual Curriculum Entry

October 20 update: manual entry now includes the searchable College filter used by PDF import. Choosing a college filters base programs, clears the program/major selection, and requires review again while preserving entered subject rows. All colleges restores the full program list. College ownership remains derived server-side from the validated program. Both pages share college options in `CurriculumPageFactory` and the existing `public/js/entry.js` handler.

Storage update: when database publication is enabled, manual saves retain private source JSON and publish to MySQL before reporting success. See `MD/15_Database_Catalog_Cutover.md`; the file-only storage description below is historical.

Frontend update (October 12): Laravel 10 + Blade + Tailwind + native JavaScript; Livewire is removed. See `MD/08_Native_JavaScript_Refactor.md` for current endpoints, requests, validation, and verification. Older verification counts below describe earlier checkpoints.

Enter a Contents Noted document's Program of Study checklist without relying on PDF table extraction.

## Why manual entry

The user authorized manual entry on October 12, 2026, before supplying more PDF formats. This workflow records the same checklist fields used by PDF import, viewing, filtering, history, and comparison. It does not transcribe the surrounding narrative sections of the curriculum document or implement V2+ revision editing.

Manual entries use the existing private catalog record store. This is persistent local JSON storage, not CAIS database publication. The remaining program/major/series/source mappings are documented in `MD/03_CAIS_Database_Map.md` and `MD/04_Module_TODO.md`. No CAIS tables or scheduling references are written.

## Files Used (Source of Truth)

- Entry and access
  - `routes/web.php`: `/curricula/create`, named `curricula.create`, guarded by `can:import-curricula`.
  - `app/Providers/AppServiceProvider.php`: existing local/testing permission; production requires host CAIS authorization.
  - `resources/views/index.blade.php`: includes the manual-entry Blade page and supplies the public JavaScript asset base.
- UI and state
  - `app/Http/Controllers/Curriculum/CurriculumController.php`.
  - `resources/views/curriculum/manual-entry.blade.php`.
  - `resources/views/curriculum/partials/row-template.blade.php`: shared editable row fields.
  - `resources/views/curriculum/partials/program-major-fields.blade.php`: linked program/major selectors.
  - `public/js/entry.js` and `public/js/checklist.js`: row editing and automatic subject unit calculation.
  - `public/js/prerequisites.js` and `resources/views/curriculum/partials/prerequisite-fields.blade.php`: searchable multiple-subject selection and specific prerequisite text.
  - `resources/views/components/searchable-select.blade.php` and `field-error.blade.php`.
  - `resources/views/curriculum/explorer.blade.php` and `resources/views/curriculum/import.blade.php`: entry links.
  - `resources/css/app.css`: shared CLSU color tokens.
- Storage and catalog
  - `app/Services/Curriculum/Import/CurriculumImportStore.php`: authoritative validation, manual save, and catalog append.
  - `app/Services/Curriculum/Validation/ChecklistPrerequisites.php`: prerequisite membership, placement and display-text validation shared with PDF review.
  - `app/Services/Curriculum/Reference/ProgramManifest.php` and `database/imports/clsu-programs.json`.
  - `app/Services/Curriculum/Catalog/CatalogRepository.php`, `CatalogExplorer.php`, and `CatalogComparison.php`.
  - `resources/views/curriculum/checklist-table.blade.php`: manual source labels.
- Verification
  - `tests/Feature/CurriculumManualEntryTest.php`.
  - `tests/Feature/CurriculumImportTest.php`, `CurriculumExplorerTest.php`, and `BsitTestCatalogTest.php`.
  - `tests/Unit/CatalogComparisonTest.php`.

## Conditions (If / Then)

### Details and checklist rows

- If opening manual entry:
  - Then start with one empty checklist course and a server-generated, encrypted session-bound form token.
  - Then offer 31 base-program choices and a dependent Major/Track selector representing all 43 supplied entries; require a listed specialization when applicable. See `MD/07_Program_Major_Selection.md`. Do not infer CAIS IDs or department ownership.
- If saving curriculum details:
  - Then require a manifest program and curriculum name of at most 180 characters.
  - Then allow an optional confirmed effective-year label up to 40 characters and source document name/reference up to 255 characters.
  - Then preserve an unknown effective year as null. Do not derive it from document dates.
- If adding rows:
  - Then allow up to 500 rows, with new rows carrying the preceding row's year/semester for convenience.
  - Then support checklist courses, elective slots, and elective options. Require at least one checklist course or slot.
- If saving rows:
  - Then validate again in the storage service, allowing only the known checklist fields.
  - Then require catalog code up to 100 characters, descriptive title up to 1,000, and numeric total units from 0 through 100, including fractions.
  - Then accept lecture/laboratory cells up to 40 characters containing non-negative decimal units, blanks, or dashes; accept prerequisites up to 2,000 and elective groups up to 255.
  - Then require year level 1-10 and semester 1-4 for checklist courses/slots; elective options can omit placement but require a named group. Summer/midyear uses semester 3.
  - Then preserve spelling, case, internal whitespace, blank cells, and dash cells. Total units are calculated from lecture + laboratory units. Recalculate in the storage service after row validation so a supplied total cannot override the component sum.
- If no PDF was uploaded:
  - Then label provenance as **Manual entry**, with `source.kind = manual`, null PDF path/checksum, empty extracted page list, and null extraction.
  - Then require a null/empty `source_page` and save it as null. Do not invent PDF pages, raw extraction, or printed semester totals.

### Review and form behavior

- If choosing prerequisites:
  - Then offer a searchable checkbox list of subjects from this checklist with a strictly earlier `(year_level, semester)` placement, including previous years and summer/midyear. Exclude the current subject, incomplete subjects and elective options; list subjects by code, title and placement.
  - Then allow multiple selected subjects and a separate optional specific-requirements field for standing, instructor consent, alternative-subject conditions or other source text. Subjects selected in the list are required together; record alternatives explicitly in the text field.
  - Then retain selections through unrelated edits using local UUID `row_key` values rather than array positions or CAIS IDs. Keep removed or no-longer-earlier subjects visible as ineligible removable selections, and reject them at save time. Changing prerequisites clears review confirmation.
  - Then save optional `row_key`, `prerequisite_subjects` (UUID list), and `prerequisite_text` alongside the existing fields. Laravel verifies unique row keys, complete structured fields, unique selections, same-checklist membership, no self/same-semester/future references, and the combined 2,000-character limit. It builds the catalog's existing `prerequisites` text from current subject codes plus specific text.
  - Then preserve exact text, including null, blank and dash when no subjects are selected. Existing rows without structured fields retain their original prerequisite values; existing saved records are not rewritten. The metadata belongs to private JSON records and adds no CAIS schema or scheduling mappings.

- If entering or changing rows:
  - Then show Total units as read-only and update it immediately when lecture/laboratory units change. Blank or dash cells contribute zero when the other cell is numeric; require at least one numeric component, including an explicit zero for a zero-unit subject. Clearing both components or entering invalid/over-limit units clears the provisional total and prevents saving.
  - Then calculate semester and overall totals from numeric checklist course/slot units only. Elective choices are listed separately and excluded from these totals.
  - Then show rows with missing codes or validation errors expanded. Missing/non-numeric units do not contribute to the provisional summary and prevent saving.
- If changing program or curriculum details:
  - Then preserve entered rows and clear the review confirmation.
- If editing, adding, or removing a row:
  - Then clear review confirmation; require confirmation before removing a row.
  - Then show an empty state after removing the last row and reject saving an empty checklist.
- If saving:
  - Then require explicit confirmation that the selected program, rows, options, and totals were checked against the Program of Study.
  - Then show inline errors and expand invalid rows, without discarding entered values.
- If leaving or refreshing before saving:
  - Then unsaved manual values are lost; the form explains this. There is no autosaved manual draft or source attachment in this version.

### Persistence, retries, and access

- If a valid manual form is saved:
  - Then create a distinct curriculum series at version 1 with a creation timestamp.
  - Then atomically publish `storage/app/curriculum-imports/records/{manual-id}.json` using the same private disk as PDF imports.
  - Then show the saved checklist in the single catalog, with filtering, history, and comparison available immediately.
  - Then leave previous curricula, CAIS records, and schedules untouched. Saving does not approve or activate the curriculum.
- If the same form save is replayed:
  - Then use its verified UUID and session identity to return the original curriculum ID under a cache lock. Do not duplicate or overwrite the original record.
- If a new manual form is opened:
  - Then create a new independent V1 identity even if its program/year/rows match another record. Content-based duplicate detection is only defined for uploaded PDFs, not manual entries.
- If the permission is absent:
  - Then deny the route and every HTTP request. The existing `import-curricula` ability permits local/testing only until CAIS authorization is integrated.
- If saving fails unexpectedly:
  - Then retain the form's entered values for retry, show a safe inline message, and log the exception class without source content or raw paths.

## Sequences (Typical Flow)

1. In the explorer, choose **Manual Entry**; the PDF import page also links to manual entry.
2. Search for the program, select its major/track if listed, name the curriculum, and optionally enter confirmed effectivity and a source reference.
3. Copy each Program of Study subject, placement and units into a row. Choose prerequisite subjects from earlier semesters and enter any specific prerequisite conditions. Add elective slots and their option lists using the appropriate entry types.
4. Compare the displayed semester and overall unit totals with the document. Correct rows before confirming review.
5. Choose **Save curriculum · Version 1**. The explorer opens the saved checklist with manual provenance.
6. Use the normal filters, subject history, and **Compare curricula** workflow to inspect the record alongside other curricula.

## Verification

The focused command below covers manual entry, existing PDF imports, explorer behavior, the BSIT reference, and comparison. Tests fake private storage; actual saved imports are preserved.

```powershell
php artisan test --compact tests/Feature/CurriculumManualEntryTest.php tests/Feature/CurriculumImportTest.php tests/Feature/CurriculumExplorerTest.php tests/Feature/BsitTestCatalogTest.php tests/Unit/CatalogComparisonTest.php
npm run build
```

Browser interaction/visual verification requires a connected browser; none was available during this session. HTTP rendering/persistence is covered by feature tests; native state and request helpers have JavaScript tests. Current refactor verification is recorded in `MD/08_Native_JavaScript_Refactor.md`. Additional PDF layout support remains separate work in `MD/02_Curriculum_PDF_Import.md`.

October 12 verification: **38 tests passed / 1,137 assertions; one optional Psychology PDF test skipped because `PSYCHOLOGY_REFERENCE_PDF` was not set**. The real BSIT reference extraction test passed. `npm run build` passed; the initial sandboxed build hit a process-spawn permission error, and the approved retry succeeded.

Subsequent automatic subject-total update: **21 focused PHP tests passed (323 assertions), and all nine JavaScript tests passed**. Checks cover fractional sums, one missing component, explicit zero, clearing, invalid components, over-limit sums, server recalculation of submitted totals, read-only manual markup, elective counting, and existing PDF source-total preservation. Existing saved records are not rewritten. Browser interaction remains unverified.

Subsequent prerequisite-selector update: **31 focused PHP tests passed (1,141 assertions), all ten JavaScript tests passed, and the production build passed**. One optional Psychology PDF test was skipped because its reference-file setting was absent. Tests cover earlier placement across years and summer, multiple selections, stable keys after edits/removal, same/future/self/missing/duplicate references, incomplete structures, specific text and blank/null/dash preservation, combined length limits, catalog display, and PDF raw-extraction retention. The real BSIT extraction regression passed. The public prerequisite module returned HTTP 200 with `application/javascript`. Browser interaction remains unverified.
