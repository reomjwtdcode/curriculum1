# CAIS Technical Standard Refactor

The user supplied `CAIS Technical Standard.md` on October 14, 2026 and requested a codebase refactor. An unchanged copy is retained at `MD/guidelines/CAIS_Technical_Standard.md`.

## What changed

| Standard | Implementation |
| --- | --- |
| Laravel 10 / native JavaScript | Existing versions retained; no Livewire, Alpine or jQuery introduced. |
| Thin controllers / factory methods | `CurriculumPageFactory::catalog()`, `manual()` and `pdf()` construct typed page data. The controller selects the HTTP response. This is a concrete page factory, without an unnecessary inheritance hierarchy. |
| Business logic in services | `CurriculumEntryService` coordinates extraction/saving; `ManualDraftIdentity` creates and verifies session-bound form identities. The existing store retains validation, locking, idempotency and persistence. |
| DTOs | `ChecklistSubmission`, `PdfExtraction` and `CurriculumPageData` carry explicit readonly properties between layers. Source row arrays remain unchanged inside these objects. DTO construction does not replace validation. |
| API Resources | `CurriculumResponse` preserves `{success, message, data, errors}` for successful AJAX requests and exceptions. No extra `data` wrapper. Existing save/retry HTTP statuses remain compatible. |
| Authorization | All six entry/import routes remain inside one `can:import-curricula` group. Duplicate controller/Form Request permission checks were removed. HTTP validation stays in Form Requests; private draft ownership stays in services. |
| Error handling | `CurriculumOperationFailed` carries a safe field/message; Laravel reports it once with the original exception class only. The exception handler formats the Resource response and retains HTTP headers, including `Retry-After`. |
| External, lazy JavaScript | `public/js/app.js` imports only `explorer.js` or `entry.js` using the trusted page marker. Blade loads it with `asset()`. Vite now builds CSS only; all public module imports have `.js` extensions. |
| PSR-12 | `pint.json` selects PSR-12. Application, routes, config, migrations and PHP tests were formatted. Formatting the migration declarations does not change their schema operations. |
| Uploads / queries / mass assignment | Existing MIME, extension, size, private UUID/hash filename, bound query, and explicit `User::$fillable` protections retained. Source filenames are display metadata, never storage paths. |
| Tests | HTTP, domain, extraction and JavaScript regression checks preserve current behavior, plus new Resource, malformed identity and lazy-loader checks. |

## Files Used (Source of Truth)

- `app/Http/Controllers/CurriculumController.php`: HTTP coordination.
- `app/Factories/CurriculumPageFactory.php`: page construction.
- `app/Data/Curriculum/`: the three DTOs.
- `app/Http/Requests/CurriculumEntryRequest.php`, `CurriculumImportRequest.php`, `CurriculumMajorsRequest.php`: request validation and DTO creation.
- `app/Services/Curriculum/CurriculumEntryService.php`, `ManualDraftIdentity.php`, `CurriculumImportStore.php`: workflow, identity and persistence.
- `app/Http/Resources/CurriculumResponse.php`, `app/Exceptions/Handler.php`, `CurriculumOperationFailed.php`: JSON responses and safe failures.
- `routes/web.php`, `app/Providers/AppServiceProvider.php`: authorization and rate limits.
- `public/js/app.js`, `resources/views/index.blade.php`, `vite.config.js`: startup and asset loading.
- `pint.json`: PHP formatting configuration.

## Sequence: manual save

```mermaid
flowchart TD
    Browser[entry.js sends the checklist] --> Route[Route Gate, CSRF and rate limit]
    Route --> Request[CurriculumEntryRequest validates input]
    Request --> DTO[ChecklistSubmission DTO]
    DTO --> Controller[CurriculumController]
    Controller --> Service[CurriculumEntryService]
    Service --> Identity[ManualDraftIdentity verifies session ownership]
    Identity --> Store[CurriculumImportStore validates and saves]
    Store --> Resource[CurriculumResponse: saved ID and URL]
    Resource --> Browser
```

The DTO is a named container for related values. The factory assembles the page's data. Neither replaces the storage service or permission check. The [beginner walkthrough](09_Codebase_Walkthrough.md) follows these files step by step.

## Conditions and remaining integration details

- If adding another HTTP endpoint for curriculum entry, put it inside the import Gate group. Form Requests return `true` for authorization because the route already checks the ability. Calling a store/service directly outside HTTP requires an authorized caller; domain validation and draft ownership checks still apply.
- If CAIS supplies its user/session role contract, connect the existing Gate to those authoritative permissions and implement the Bootstrap RIC/RA presentation separately from the Tailwind student/faculty presentation. The module currently has no verified field/value mapping or confirmed roles allowed to create/import. The user requested clarification on this missing detail; no role mapping has been assumed.
- If applying the naming paragraph, keep PascalCase PSR-4 class files and one class per file. Existing methods/URLs/storage IDs remain compatible; the meaning of "method file names" needs clarification before enforcing a different method naming convention. The supplied migration subsection contains no additional requirements.
- If deploying public JavaScript changes, deploy the entire `public/js/` directory and refresh/invalidate browser or CDN caches. Public modules are not Vite-hashed. Run `npm run build` for CSS changes; JavaScript no longer requires a Vite build.
- If using MySQL publication, first complete the documented program/major/series mappings. This architectural refactor does not publish private records or run migrations. Existing imports remain in `storage/app/curriculum-imports/`; CAIS reader integration remains pending.

## Verification

- Before the public loader/layout change, the new script-path HTTP assertion and updated bootstrap test failed as expected.
- `php artisan test`: **63 passed, 1 skipped, 1513 assertions**. The optional Psychology reference PDF test was skipped because its external fixture was not configured.
- `node --test tests/js/*.test.js`: **11 passed**, including root/subdirectory/asset-host lazy imports, loading failure feedback, row totals, prerequisites and fetch behavior.
- `npm run build`: **passed**; the manifest contains the CSS entry. The restricted build could not load Tailwind's native dependency; the permitted build outside the sandbox succeeded with the installed dependencies.
- `php vendor/bin/pint --test app routes config database tests bootstrap/app.php public/index.php`: **passed**. `git diff --check`: **passed**.
- Automated checks cover source-cell preservation, exact comparison, duplicate/idempotent saves, owner isolation, invalid uploads, authorization, CSRF and throttling. No manual browser interaction or host CAIS role integration was verified.
