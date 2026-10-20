# Observed Project Errors

Project-specific findings from the October 7, 2026 guideline refactor.

## Files Used (Source of Truth)

- `app/Services/Curriculum/Catalog/CatalogPage.php`.
- `tests/Feature/CurriculumValidationTest.php`.
- `composer.lock`, `vendor/composer/platform_check.php`.
- `package.json`, `vite.config.js`.

## Conditions (If / Then)

### Missing subject totals in the Psychology PDF

- If continuation pages resize the table or split the Total Units header:
  - Then detect each page's headers and anchor the total column on Total rather than the trailing Units word. Keep adjacent digits together across column boundaries.
- If source cells contain bracketed units:
  - Then retain the raw notation, capture the numeric amount, and flag the inclusion question for review. The supplied Psychology checklist has 41 subjects over pages 12–15, including two `[3]` NSTP cells excluded from printed semester subtotals.
- If prerequisite codes resemble numbered headings or include year standing:
  - Then require section and placement headings at the beginning of the line, and support wrapped semester headings. Regression verification uses `PSYCHOLOGY_REFERENCE_PDF` alongside the existing BSIT reference test.

### Smalot PDF table fragments do not follow visual row order

- If a course title or unit cells are extracted immediately before their catalog code:
  - Then treat those populated cells as the start of a delayed-code row and attach the following code fragment to it. Do not merge them into the preceding course.
  - Then verify the result against the complete reviewed fixture, including blank versus dash cells, wrapped titles, prerequisites, elective groups, totals, and warnings. The supplied BSIT PDF contains this layout for NSTP and INTECH rows.

### Historical Livewire validation hooks (retired October 12)

- If validation throws in `updating()`:
  - Then Livewire can handle the exception and still assign the incoming value. An error message alone does not prove the component retained valid state.
  - Then capture prior state and validate after assignment, restoring it before rethrowing a validation failure. Regression tests assert both errors and retained values.

### Cached views after Livewire removal

- If compiled Blade views reference `Livewire\Mechanisms\ExtendBlade` after dependency removal:
  - Then run `php artisan view:clear` to rebuild generated views from current templates. Do not delete source PDFs or catalog records.
- The current HTTP/frontend architecture is documented in `MD/08_Native_JavaScript_Refactor.md`; the previous hook behavior above is historical.

### PHP executable mismatch

- If Artisan is run using `C:/xampp/php/php.exe`:
  - Then the installed dependencies reject its PHP 8.2.12 runtime because they require PHP 8.4 or later.
  - Then use the configured `php` on PATH, which points to Herd Lite in this environment. Do not bypass Composer's platform check.

### Windows asset build restrictions

- If sandboxed Vite reports `spawn EPERM` alongside a native Tailwind dependency load error:
  - Then request the permitted build outside the sandbox before replacing dependencies. That build succeeded with the existing installation in this session.

### Vite entry filename mismatch

Historical context: since the October 14 CAIS refactor, the entry is `public/js/app.js`, loaded directly with `asset()`, and Vite builds CSS only. For current failures, check that public script URL and its imported modules. The Vite filename checks below describe the former startup arrangement.

- If the HTML renders but none of the page's JavaScript controls initialize:
  - Then inspect the entry script URL as well as the PHP response status. On October 12, the layout requested nonexistent `resources/js/script.js` (HTTP 404), while the actual Vite entry was `resources/js/app.js` (HTTP 200).
  - Then align the layout's `@vite` entry with the source file, Vite configuration and production manifest. The correction retained the public modules and their existing asset base URL.
  - Then verify all three page layouts include the correct entry script. The extended rendering regression failed before this correction and passed afterward (23 assertions); direct public-module imports also resolved. A successful HTML response alone had missed the missing script in development mode.

### Public module imports resolve against the Vite origin

- If the entry loads but the page displays its script-loading error banner:
  - Then inspect the origin of the dynamic module requests. A root-relative `import('/js/explorer.js')` in a Vite-served entry resolves against Vite's port, not the HTML page's port. In this session Vite returned 404 while Laravel served the same module with HTTP 200 and `application/javascript`.
  - Then resolve the Laravel-supplied asset base against `window.location.href` before importing public modules. Keep explicit `.js` extensions and retain `public/js/` as the modules' location.
  - Then exercise the actual bootstrap with different page and module origins. The new regression failed before the correction; afterward all eight JavaScript checks, the production build, and the three-page rendering check (23 assertions) passed. All six public modules were also checked through the running Laravel server.

### Extraction fields mixed with prerequisite editor metadata

The prerequisite-selector update initially added UI linkage metadata to `CurriculumImportStore::FIELDS`, which the real PDF regression uses as its extraction-field contract. That regression failed on absent `row_key`. Keep the original extraction fields in `FIELDS`; allow optional linkage fields separately during reviewed-row validation. The unchanged BSIT source fixture then passed again.

## Sequences (Typical Flow)

1. Match the actual error and runtime to the relevant condition.
2. Apply the narrow remedy and rerun the affected check.
3. Record the result in the affected module document; preserve the original supplied examples in `MD/guidelines/11-common-errors-log.md`.
