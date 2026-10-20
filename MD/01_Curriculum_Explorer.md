# Curriculum Explorer

Frontend update (October 12): Laravel 10 + Blade + Tailwind + native JavaScript; Livewire is removed. See `MD/08_Native_JavaScript_Refactor.md` for current endpoints, requests, validation, and verification. Older verification counts below describe earlier checkpoints.

Curriculum viewing, filtering, history, and comparison in the Laravel 10 module with Blade, Tailwind, and native JavaScript, with the PDF import workflow documented in `MD/02_Curriculum_PDF_Import.md`.

Since October 12, **Manual Entry** opens `/curricula/create`; `MD/06_Manual_Curriculum_Entry.md` documents manual Program of Study entry. Saved manual records join the same catalog as independent V1 curricula, carry **Manual entry** provenance, and participate in the existing filters, history, and comparison. No PDF pages are fabricated. Both entry routes use the existing import permission. Entry now uses separate program/major selectors (`MD/07_Program_Major_Selection.md`); curriculum cards and details show the base program and major separately, while browsing filters retain the original 43 full inventory entries.

The explorer uses the regular curriculum cards and **Compare curricula** tab for navigation. The dedicated BSIT checklist and fictional-revision shortcut buttons have been removed.

## Why this structure

`CatalogRepository` loads the imported checklist and fictional revision directly. The former forwarding layer and separate `BsitTestCatalog` service were consolidated. `CatalogExplorer` prepares filtering options, groupings, and checklist summaries; `CatalogComparison` compares original values. Blade renders these results. `CatalogPage` caches its decorated catalog per HTTP request; `CurriculumController` returns Blade HTML or a JSON envelope with the escaped catalog fragment and canonical state. Native JavaScript owns browser interaction; see `MD/08_Native_JavaScript_Refactor.md`.

Since October 8, saved PDF imports are appended by `app/Services/Curriculum/Import/CurriculumImportStore.php`. Each upload has its own curriculum series and starts at version 1. Separate uploads remain visible under the latest filter even when they have the same program/effective year; no relationship between their revision histories is inferred. Uploaded rows use catalog-code matching unless an explicit stable identity is available. Repeated elective codes remain ambiguous when compared, rather than being paired speculatively.

## Files Used (Source of Truth)

- Entry and state
  - `routes/web.php`: module entry at `/`.
  - `app/Services/Curriculum/Catalog/CatalogPage.php`: URL state, validation, pagination, and view data; `public/js/explorer.js` handles interaction.
- Services
  - `app/Services/Curriculum/Catalog/CatalogRepository.php`: file loading, source validation, and fictional revision construction.
  - `app/Services/Curriculum/Reference/ProgramManifest.php`: validates and exposes the reference inventory.
  - `app/Services/Curriculum/Catalog/CatalogExplorer.php`: filtering, grouping, display values, and checklist totals.
  - `app/Services/Curriculum/Catalog/CatalogComparison.php`: field comparisons and subject history.
- Views and reusable components
  - `resources/views/curriculum/explorer.blade.php`.
  - `resources/views/curriculum/filters.blade.php`.
  - `resources/views/curriculum/curricula.blade.php`.
  - `resources/views/curriculum/checklist-table.blade.php`.
  - `resources/views/curriculum/catalog.blade.php`.
  - `resources/views/curriculum/history.blade.php`.
  - `resources/views/curriculum/comparison.blade.php`.
  - `app/View/Components/SearchableSelect.php`.
  - `resources/views/components/searchable-select.blade.php`.
  - `resources/views/components/field-error.blade.php`.
- Data
  - `database/imports/clsu-programs.json`.
  - `database/imports/bsit-program-of-study.json`.
  - `database/imports/bsit-fictional-revision.json`.
- Tests and configuration
  - `tests/Feature/CurriculumValidationTest.php`.
  - `tests/Feature/CurriculumExplorerTest.php`.
  - `tests/Feature/BsitTestCatalogTest.php`.
  - `tests/Feature/CaisCatalogTest.php`.
  - `tests/Unit/CatalogComparisonTest.php`.
  - `phpunit.xml`: application source configuration for the installed PHPUnit version.

## Conditions (If / Then)

### Input validation

- If a filter arrives through a direct URL or AJAX request:
  - Then validate it on the server before using it in filtering or comparison.
  - Then require `tab` to be `curricula`, `catalog`, or `compare`; `scope` must be `latest`, `all`, or `active`.
  - Then require college, program, department, effective-year, and prefix values to match the available options or the empty selection.
  - Then require program and department options to match the selected college; effective-year options also depend on the program.
  - Then require `code` to be a string of at most 100 characters and `keyword` a string of at most 150 characters.
  - Then apply boolean validation to `wholePhrase`, `similarSpellings`, and `differencesOnly`.
  - Then require selected curriculum IDs and history identities to exist in the loaded catalog.
- If a URL value is malformed:
  - Then reset that field to its default and show an error.
  - Then retain literal valid search strings such as `1100` or `true`; boolean URL fields alone accept the string forms `true`, `false`, `1`, and `0`.
- If an interactive update is invalid:
  - Then return 422 with field errors and retain the displayed results. The client can correct the filter or reset it.
- If native JavaScript opens a curriculum, comparison, history, college, or tab:
  - Then validate all resulting query selections independently on the server. Unknown IDs are rejected; empty selections clear the field.
- If an interactive pagination update is supplied:
  - Then require a positive integer. Rendering clamps the page to the available result range.
- If a valid college or program selection changes:
  - Then clear dependent selections and reset pagination.
- If whole-word/phrase search is enabled:
  - Then disable close-spelling matching, including when a conflicting value is submitted directly.
- If an old URL requests active-only browsing while the imported catalog has no activation metadata:
  - Then use the view's default scope: all versions for the subject catalog, latest per effective year for other views.

### Catalog loading and source preservation

- If checklist, revision, or inventory files cannot be read or validated:
  - Then return an explicit unavailable status and show a Try again action.
  - Then log the failed operation and exception class once per catalog load, without source contents, credentials, filesystem paths, or raw exception messages.
  - Then do not silently substitute another dataset.
- If the fictional revision refers to an unknown baseline key or creates invalid/duplicate checklist identities:
  - Then reject the catalog load.
- If values contain spelling differences, case differences, whitespace, blank cells, or dashes:
  - Then preserve them for comparison. Separate display labels distinguish `(blank)`, `Not recorded`, and literal dash values.
- If checklist totals are calculated:
  - Then exclude elective options from subject counts and unit totals; list options separately.
- If two selected curricula are the same:
  - Then request two different selections instead of comparing a record with itself.

### Integration boundaries

- If browsing the current module:
  - Then load the imported BSIT checklist, clearly labelled fictional revision, and saved uploaded curricula through one catalog.
  - Then make no CAIS database writes and do not offer separate database/demo source modes.
- If connecting CAIS later:
  - Then use the project-lead-permitted `tbl_subjects` target, complete publication and pending program/source-value mappings, and verify the host checklist and authentication/authorization contracts described in `docs/curriculum-module.md`.
  - Then preserve historical subject IDs and scheduling references. This refactor introduces no database migration or production access-control claim.

## Sequences (Typical Flow)

1. Open the module; load and validate catalog files, decorate their records, and validate URL selections.
2. Choose a college and use the searchable program/department dropdowns.
3. Filter curricula or switch to the subject catalog; valid filter changes reset pagination.
4. Open a checklist to see semester summaries and separate elective options.
5. Open a subject history or choose two curricula; compare raw values, including spelling and whitespace differences.
6. Correct an invalid selection or reset filters when validation messages appear. If loading fails, use Try again to start a new catalog load.

## Verification

The October 7, 2026 refactor passed `php artisan test`: 30 tests, 330 assertions. Tests cover existing source preservation, filtering, comparison, CAIS mapping constraints, and the new invalid-input and failure paths. `npm run build` completed successfully outside the Windows sandbox after its process restriction blocked Vite. Browser and screen-reader interaction were not manually verified in this session.

Use the configured `php` executable on PATH; the installed vendor dependencies require PHP 8.4 or later, while the XAMPP PHP executable is 8.2.12. No dependency upgrade was performed for this refactor.

Related references: `MD/00_Project_Guidelines.md`, `MD/Common_Errors.md`, `docs/curriculum-module.md`, `docs/bsit-checklist-reference.md`, and `docs/design-reference.md`.
