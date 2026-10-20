# CAIS Technical Standard Refactor

October 20 directory refactor: curriculum controllers, requests, resources and factories now have dedicated `Curriculum/` folders. Services are grouped into Catalog, Import, Publication, Reference, Revision and Validation. Namespaces and callers were updated; public URLs and database/storage paths are unchanged. See `MD/19_Codebase_Directory_Guide.md` for the current navigation map. Earlier compliance review findings below are historical.

October 19 follow-up implementation: `app/Models/Cais/` now contains explicit-fillable Eloquent models; `CaisCatalogReader` uses them for program/curriculum/version/subject reads. `CurriculumPublisher`, `PublicationPlan` and `PublishCurriculum` add a transactional, opt-in publication workflow. The earlier same-day audit below describes the pre-implementation state. Browser persistence and host role integration remain pending. See `MD/13_Eloquent_Publication_Walkthrough.md`.

The user supplied `CAIS Technical Standard.md` on October 14, 2026 and requested a codebase refactor. An unchanged copy is retained at `MD/guidelines/CAIS_Technical_Standard.md`.

## October 19, 2026 compliance review

Compared the current code with `C:/Users/NitroV/Downloads/CAIS Technical Standard.md`. The main architecture follows the standard, but full host integration compliance is not yet achieved. This review changed documentation only.

| Requirement | Result and evidence |
| --- | --- |
| Laravel 10 | Meets: `composer.json` requires Laravel 10; `composer.lock` resolves v10.50.3. |
| PSR-12 | Meets automated check: the project Pint configuration uses `psr12`; application, routes, configuration, migrations and tests passed. |
| Thin controllers / factories | Meets the project's agreed interpretation: `CurriculumController` delegates page assembly to `CurriculumPageFactory` and workflow operations to services. This is a concrete page factory, not an inheritance-based Factory Method pattern. |
| Services / SOLID | Substantially aligned: controllers coordinate HTTP; services perform extraction, validation, persistence and comparison. Maintainability follow-up: `CurriculumImportStore` combines several responsibilities and `CatalogRepository` resolves the store via `app()` rather than explicit constructor injection. These are refactor opportunities, not failing functional tests. |
| DTOs between layers | Partial: readonly `ChecklistSubmission`, `PdfExtraction` and `CurriculumPageData` cover key request/service/page boundaries. Metadata, rows, catalog results and store calls still use arrays; the codebase does not use DTOs at every service/repository boundary. |
| API Resources | Meets for curriculum AJAX endpoints and their errors: `CurriculumResponse` supplies the shared response envelope. HTML page/redirect responses appropriately remain HTML. |
| Public, lazy native JavaScript | Meets: `public/js/app.js` lazily imports the current screen, `http.js` uses async/await fetch, Vite builds CSS only. `CurriculumScripts` supplies content-hashed URLs and an import map for nested modules. No Livewire, Alpine or jQuery application usage found. The inline import map is asset configuration, not application JavaScript logic. |
| Bootstrap RIC/RA / Tailwind Students/Faculty | Pending: screens use Tailwind, with no session-driven Bootstrap variant. Authoritative CAIS role/session values remain unknown. |
| Gates/Policies | Gate structure is present, but host authorization is pending: `AppServiceProvider` permits the ability only in local/testing. Production denies it; it does not evaluate real CAIS permissions. Every entry/import/removal route is grouped behind this Gate. Do not assume all authenticated users may import. |
| MySQL | Prepared integration only: `CaisCatalogReader` uses Query Builder for CAIS tables, but `CatalogRepository` loads saved private JSON records. Saved curricula are not published to MySQL. Existing records must be preserved during a later publication implementation. |
| SQL injection protection | Reviewed reader uses Query Builder. Its raw `MAX(curricula.id)` expression is fixed SQL without user interpolation; the subject table is restricted to `tbl_subjects`. |
| Upload protection | Meets reviewed path: MIME, size and PDF extension checks, generated UUID/hash storage names, private local disk. Original filenames are display metadata. |
| Rate limits | Meets implemented mutation scope: extraction has 5/minute and saves/removal 30/minute, keyed by IP. Host login/password-reset endpoints are outside this module and were not certified. |
| Explicit model fillable | Meets: the application's sole Eloquent model, `User`, declares `$fillable`. Query Builder integration does not require inventing Eloquent models. |
| Testing / “TTD” | Tests exist and pass; if the document means test-driven development, current tests alone cannot establish a consistently test-first development history. |
| Naming | Follows the standing project interpretation: PascalCase PSR-4 classes, matching filenames, camelCase methods and snake_case migrations. The standard's “method file names” wording remains ambiguous. |
| Git/GitHub | Git working tree was clean before this review. Remote GitHub configuration, branch policy and CI were not audited. |

### Verified this session

- `php artisan test`: **71 passed, 1 skipped, 1,994 assertions**.
- `node --test tests/js/*.test.js`: **13 passed**.
- `php vendor/bin/pint --test app routes config database tests bootstrap/app.php public/index.php`: **passed**.
- These results do not establish browser visual correctness, host MySQL compatibility or real CAIS role authorization. The optional Psychology PDF fixture remains outside default coverage.

### Next steps

1. Obtain CAIS role/session fields and permitted actions, then connect the Gate and role-specific presentation.
2. Finish program/major/source mappings and implement tested publication to CAIS MySQL without losing saved records or historical subject IDs.
3. Decide whether the lead requires DTOs at every internal boundary and a literal Factory Method pattern; extend the current design only where required.
4. When touching persistence next, separate storage from workflow validation/extraction coordination and make dependencies explicit.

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

- `app/Http/Controllers/Curriculum/CurriculumController.php`: HTTP coordination.
- `app/Factories/Curriculum/CurriculumPageFactory.php`: page construction.
- `app/Data/Curriculum/`: the three DTOs.
- `app/Http/Requests/Curriculum/CurriculumEntryRequest.php`, `CurriculumImportRequest.php`, `CurriculumMajorsRequest.php`: request validation and DTO creation.
- `app/Services/Curriculum/Import/CurriculumEntryService.php`, `ManualDraftIdentity.php`, `CurriculumImportStore.php`: workflow, identity and persistence.
- `app/Http/Resources/Curriculum/CurriculumResponse.php`, `app/Exceptions/Handler.php`, `CurriculumOperationFailed.php`: JSON responses and safe failures.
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
- If deploying public JavaScript changes, deploy the entire `public/js/` directory together with the current layout and `CurriculumScripts` component. Modules are content-hashed through the import map (not Vite); reload the document to pick up changed mappings. Run `npm run build` for CSS changes; JavaScript no longer requires a Vite build.
- If using MySQL publication, first complete the documented program/major/series mappings. This architectural refactor does not publish private records or run migrations. Existing imports remain in `storage/app/curriculum-imports/`; CAIS reader integration remains pending.

## Verification

- Before the public loader/layout change, the new script-path HTTP assertion and updated bootstrap test failed as expected.
- `php artisan test`: **63 passed, 1 skipped, 1513 assertions**. The optional Psychology reference PDF test was skipped because its external fixture was not configured.
- `node --test tests/js/*.test.js`: **11 passed**, including root/subdirectory/asset-host lazy imports, loading failure feedback, row totals, prerequisites and fetch behavior.
- `npm run build`: **passed**; the manifest contains the CSS entry. The restricted build could not load Tailwind's native dependency; the permitted build outside the sandbox succeeded with the installed dependencies.
- `php vendor/bin/pint --test app routes config database tests bootstrap/app.php public/index.php`: **passed**. `git diff --check`: **passed**.
- Automated checks cover source-cell preservation, exact comparison, duplicate/idempotent saves, owner isolation, invalid uploads, authorization, CSRF and throttling. No manual browser interaction or host CAIS role integration was verified.
