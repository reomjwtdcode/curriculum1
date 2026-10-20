# Codebase Directory Guide

October 20, 2026. Curriculum code is grouped by responsibility while retaining Laravel's conventional layers.

## Basis in the CAIS standard

The standard requires thin controllers, factory-prepared pages, service business logic, DTOs, API Resources, PSR-12 and external public JavaScript. It does not prescribe a specific folder tree. The structure below applies those requirements without adding a separate framework or changing public routes.

## Application structure

```text
app/
  Http/
    Controllers/
      Controller.php
      Curriculum/
        CurriculumController.php
    Requests/
      Curriculum/
        CurriculumEntryRequest.php
        CurriculumImportRequest.php
        CurriculumMajorsRequest.php
        CurriculumRevisionRequest.php
    Resources/
      Curriculum/
        CurriculumResponse.php
    Middleware/                   Shared Laravel request/security processing
  Factories/
    Curriculum/
      CurriculumPageFactory.php
  Data/
    Curriculum/                   Request/page/publication DTOs
  Models/
    Cais/                         Eloquent models for existing and module tables
    User.php
  Services/
    Curriculum/
      Catalog/                    Reading, filtering, comparison and page state
      Import/                     Extraction, entry workflow, private records, draft identity
      Publication/                Transactional publication into CAIS
      Reference/                  Program manifest and local reference seeding
      Revision/                   Version creation and selected/all-version removal
      Validation/                 Filename and prerequisite domain rules
  Console/
    Commands/                     Existing curriculum CLI entry points
  Exceptions/                     Shared exception handler and safe operation errors
  View/
    Components/                   Shared searchable select and script loader
```

## Where to start for a task

| Task | Start here |
|---|---|
| Understand an endpoint | `routes/web.php`, then `app/Http/Controllers/Curriculum/CurriculumController.php` |
| Change request validation | `app/Http/Requests/Curriculum/` |
| Change page data | `app/Factories/Curriculum/CurriculumPageFactory.php` |
| Fix PDF parsing | `app/Services/Curriculum/Import/ProgramOfStudyExtractor.php` |
| Fix filename matching | `app/Services/Curriculum/Validation/CurriculumFilename.php` |
| Change prerequisite rules | `app/Services/Curriculum/Validation/ChecklistPrerequisites.php` |
| Change program choices | `database/imports/clsu-programs.json`, then `app/Services/Curriculum/Reference/ProgramManifest.php` |
| Change filtering/comparison | `app/Services/Curriculum/Catalog/` |
| Change database publication | `app/Services/Curriculum/Publication/CurriculumPublisher.php` |
| Change revisions or archiving | `app/Services/Curriculum/Revision/` |
| Change markup | `resources/views/curriculum/` |
| Change browser behavior | `public/js/` |

## Other folders

- `resources/views/curriculum/partials/`: reusable pieces within curriculum screens.
- `resources/views/components/`: shared Blade components.
- `resources/css/app.css`: shared CLSU design tokens and CSS.
- `public/js/`: native ES modules; `app.js` lazy loads the screen.
- `database/migrations/`: conventional Laravel migrations.
- `database/migrations/cais/`: integration migrations, invoked explicitly with the CAIS path/connection.
- `database/imports/`: program inventory and explicit source fixtures.
- `database/seeders/`: seed entry points; local reference seeding remains explicit.
- `tests/Feature/`, `tests/Unit/`, `tests/js/`: tests organized by test level.
- `MD/`: numbered workflow and module guides.
- `MD/guidelines/`: user-supplied standards.
- `docs/`: reference material; `docs/diagrams/` contains visual ERDs.
- `storage/app/curriculum-imports/`: private source artifacts, not application code.
- `tmp/`: local scratch work; historical diagnostic scripts are not supported application entry points.

## What this refactor changes

Moved PHP classes have matching PSR-4 namespaces. Routes, exception handling, CLI commands, seeders, Blade references and tests now reference those namespaces. Existing documentation links were updated where they named moved files.

No database migration or data rewrite is part of this refactor. Existing endpoint names, frontend module URLs and private storage paths remain stable. Moving migration files would change how deployment commands discover them, so their established paths are retained.

`CurriculumImportStore` still contains several responsibilities. Grouping it under Import improves navigation but does not claim to have separated persistence, validation and extraction into fully independent services. That is a separate behavioral refactor.

The CAIS host permissions and role-specific Bootstrap/Tailwind integration remain pending; folder changes do not resolve those requirements.

## Verification

- Full PHP suite: 91 passed, 1 optional PDF fixture skipped, 2,204 assertions.
- PSR-12 check passed.
- All nine curriculum routes and the three curriculum CLI commands resolve after the namespace changes.
- Corrected stale inventory/removal test fixtures and malformed multiline Blade `@error` directives exposed by the full suite.
- No frontend JavaScript files or database records were moved or rewritten.
