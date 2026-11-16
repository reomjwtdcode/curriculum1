# Start here: understanding the curriculum module

You do not need to understand every file before changing one screen. Start with the route for the action you are working on, then follow its controller.

## 1. What the layers mean

| Folder | In plain language | What belongs here |
| --- | --- | --- |
| `routes/web.php` | The URL directory | URLs, controllers and route permissions |
| `app/Http/Controllers/Curriculum/` | The request coordinator | Receive validated input, call the appropriate factory/service, return a response |
| `app/Http/Requests/Curriculum/` | Input checks | Validate submitted fields and request-level authorization |
| `app/Factories/Curriculum/` | Screen preparation | Load and arrange the data a Blade screen needs |
| `app/Data/Curriculum/` | Named packages of data | Carry fields between layers; these are the required DTOs |
| `app/Services/Curriculum/` | Workflows and calculations | Save, compare, review, publish, check access, interpret PDFs |
| `app/Models/` | Database records | Tables, relationships, casts and reusable queries |
| `app/Http/Resources/Curriculum/ModuleResponse.php` | The shared JSON format | Keep browser success/error responses consistent |
| `resources/views/curriculum/` | Screens | Blade markup, loops and display conditions |
| `resources/views/components/` | Reused pieces of screens | Sidebar, status label, dropdown, remarks and confirmation dialog |
| `public/js/` | Browser interactions | Events, field updates, fetch requests and response handling |

These are ordinary PHP classes and JavaScript functions, not separate applications. A DTO such as `PageData` simply carries a screen name, its values and optional browser state. A page factory prepares those values; it does not manufacture database records.

Laravel supplies constructor arguments automatically when a controller or service asks for another class. For example, `private readonly Remarks $remarks` means this service uses the existing Remarks class. Calls such as `$this->remarks->collect(...)` make that dependency visible. Some older services still use `app(Remarks::class)` to ask Laravel for it inside a method.

Common syntax you will still see:

- `...$values` copies entries into another array; in JavaScript, `...values` does the same for an object or array.
- `??` supplies a default only when the value is missing or null. It does not replace a legitimate zero or blank string.
- `fn ($row) => ...` is a short function used for one operation on a row.
- Laravel's `filter()` keeps matching items; `map()` transforms each item; `keyBy('id')` makes lookup by ID easier.
- `readonly` prevents reassigning a dependency after construction. It does not make the database read-only.
- A transaction groups database changes; `lockForUpdate()` prevents competing saves from changing the same locked rows at once. Keep these protections around approvals and revisions.

## 2. Follow one real page

Opening the curriculum explorer follows this path:

```text
GET /
routes/web.php
  -> Shared/CatalogController::index()
  -> PageFactory::catalog()
  -> CatalogPageFactory::make()
  -> PageData
  -> resources/views/index.blade.php
  -> curriculum/shared/catalog/index.blade.php
```

Inside `CatalogPageFactory`, `CatalogRepository` loads the catalog, `CatalogExplorer` adds display information and filters records, and `CatalogComparison` compares subjects. `CatalogQueryValidator` checks the URL filters. The factory now names status filtering, subject pagination and two-curriculum comparison separately so these rules are easier to find.

Changing a filter uses the same endpoint. `public/js/catalog/catalog-page.js` calls it with `fetch()` through `shared/http.js`. Laravel returns a `ModuleResponse` containing server-rendered `html` and validated `state`; the browser replaces the explorer fragment. Keep permission checks on the server even though the browser has its own state.

The catalog's request sequence number prevents a slow, older response from replacing newer results. `AbortController` cancels unnecessary requests. Both protect correctness when typing/filtering quickly; they are not extra application layers.

## 3. Follow a save

The curriculum map uses this same save path. Its additional typed field is `ChecklistSubmission::curriculumMap`; `Validation/CurriculumMap` validates local references and prepares read/print tables. It is stored as `curriculum_map` beside program outcomes in the version snapshot, not in a separate scheduling table. See `MD/25_Curriculum_Map.md` for the source files and lifecycle.

Manual entry starts in `Chair/EntryController`. Its save action receives a validated `EntryRequest`, obtains a `ChecklistSubmission` data object from it, and calls `EntryService::saveManual()`.

```text
entry-page.js sends the form
  -> route Gate and Form Request validate access/input
  -> EntryController
  -> EntryService
  -> ImportStore saves the source record
  -> ProposalStore stages it when database catalog mode is enabled
  -> ModuleResponse returns the destination
```

`EntryService` now shows saving and optional staging as separate statements. It translates unexpected failures into a user-facing operation error; validation errors retain their field messages.

The editor has three unfinished-save cases: a new manual working draft, an imported PDF proposal, and a revision proposal. `saveUnfinishedDraft()` selects the appropriate URL and fields, then uses one request/error handler. A new manual working draft stays on the page after saving; proposal saves navigate to the response's destination. Do not merge those outcomes.

## 4. Draft, proposal and official version are different

| Term | Meaning | Main code |
| --- | --- | --- |
| Working draft | Incomplete manual entry that can be resumed | `WorkingDraftStore`, `Models/Curriculum/WorkingDraft` |
| Proposal | Editable/submitted curriculum awaiting a review decision | `ProposalStore`, `RevisionService`, `Models/Cais/CurriculumProposal` |
| Publication | Official version created by approval | `Publisher`, `Models/Cais/CurriculumPublication` |
| Source snapshot | Preserved source values and metadata for a record | `source_record`, `ImportStore`, `Snapshots` |

`Snapshots::all()` retains earlier unapproved publications for authorized remarks history. `Snapshots::active()` excludes an unapproved ancestor once its explicitly linked revision is approved; `SavedCurricula` and `ApprovalListService` apply that rule to visible records. This handles legacy drafts that already had a version number before the proposal workflow, including a draft V1 replaced by the first approved V1. Approved historical versions, unrelated curricula and open proposals remain visible. Direct lookup rejects a replaced draft, so an old edit/approval URL cannot revive it. Stored snapshots, PDFs, subject IDs and scheduling references are preserved.

`Snapshots` lets listing code read publications and open proposals together. A saved proposal must not silently replace an approved version. Approval and activation are separate: the full BOR/CHED activation workflow remains unfinished.

## 5. Where to make common changes

| Task | Start here |
| --- | --- |
| Change checklist columns or text layout | `resources/views/curriculum/shared/catalog/checklist-table.blade.php` |
| Change PEOs, outcome statements or their relationship tables | `Validation/ProgramOutcomes`, `public/js/entry/program-outcomes.js`, `MD/24_Program_Outcomes.md` |
| Change the shared layout/navigation | `resources/views/components/curriculum-workspace.blade.php` |
| Change colors or shared styles | `resources/css/app.css` |
| Change catalog filters | `CatalogPageQuery`, `CatalogQueryValidator`, `CatalogExplorer`, `public/js/catalog/catalog-state.js` |
| Change approval/status listing | `ApprovalListService` and `resources/views/curriculum/shared/approval/index.blade.php` |
| Change approval rules | `app/Services/Curriculum/Approval/` and the relevant Form Request |
| Change entry interactions | `public/js/entry/entry-page.js` |
| Change course/unit validation | `app/Services/Curriculum/Validation/` and the corresponding `public/js/entry/` helper |
| Change permitted program scope | `AccessScope`, `Roles`, `AppServiceProvider` |
| Diagnose PDF extraction | `ProgramOfStudyExtractor`, then `ImportStore` |

`resources/views/index.blade.php` chooses the browser module using `$browserModule`. `public/js/app.js` loads it. Browser files remain ES modules with explicit `.js` imports; do not move them into Vite's JavaScript pipeline.

## 6. CAIS integration: files to review with the host developer

| Integration decision | Files | Required confirmation |
| --- | --- | --- |
| Signed-in user/session | `CurriculumAuthenticated`, `Models/User`, `config/auth.php` | How the host supplies its authenticated user |
| Permissions and assignments | `AppServiceProvider`, `AccessScope`, `Roles`, `config/curriculum_access.php` | Actual host role/permission identifiers; local labels are not proof of host mappings |
| Database connections | `config/database.php`, `config/curriculum.php` | Target connections and compatible schema |
| College/program/major IDs | `config/curriculum_publication.php`, `ProgramMappings` | Authoritative IDs, including major ownership |
| Source storage | `ImportStore`, `config/filesystems.php` | Private storage location and retention of PDF/raw source |
| Publication and host consumers | `Publisher`, `Models/Cais/`, `database/migrations/cais/` | Host checklist/scheduling joins and preservation of historical subject IDs |
| Host layout and asset URL | `resources/views/index.blade.php`, workspace component, `CurriculumScripts` | Mount path and shared host layout; retain Laravel asset base/import map handling |

The catalog and proposals are always database-backed (the old file-storage switch was removed on November 16, 2026). `curriculum_publication.enabled` gates publication. `local_mappings` is a local reference facility, not permission to invent production identifiers. These settings are distinct; enabling one does not complete integration. Do not point tests or unreviewed migrations at production.

The table target is settled as `tbl_subjects`. The host scheduling/checklist queries and major-aware effective selection still require verification. Keep entry/import endpoints inside their existing Gate-protected route group. Preserve transaction locks, duplicate checks, stale-edit checks and record-level authorization during integration.

## 7. How to read changes safely

For a screen-only edit, start at its Blade file. For changed behavior, follow its route and service. Read the relevant feature test to see examples of allowed and rejected requests. Run `php artisan test --compact`, `npm test`, and a CSS build when styles or scanned templates change. Use a PHP version compatible with installed dependencies; this workstation currently uses Herd PHP 8.4.

The current `.gitignore` excludes new files under `tests/`; some existing tests are already tracked. Local passing tests alone do not guarantee another developer receives every test or fixture. Check `git ls-files tests` when preparing the handoff. Some older numbered MD files referenced by AGENTS/docs are also absent; use current source plus the latest dated sections in `docs/curriculum-module.md` rather than treating older historical entries as current scope.

## November 9 readability review

Addressed: nested module-selection expression, hidden dependencies in the touched page/save/list services, mixed catalog preparation steps, nested save/stage calls, repeated unfinished-save error handling, an unreachable editor rendering branch, terse catalog request names, and the boilerplate README. No new service framework, interface hierarchy, database schema or route was introduced.

The first full regression run exposed a navigation test coupled to HTML whitespace from the existing formatted sidebar. It now checks the DOM link destination, active class and `aria-current`, retaining its permission and single-menu assertions.

Remaining complexity is explicit: `entry-page.js` still coordinates a long editor, `ProgramOfStudyExtractor` supports several source layouts, and publication/revision code contains transaction and identity safeguards. These files are not claimed to be fully simplified by this pass. Future extraction should isolate a real task with clear inputs/outputs, not add forwarding classes merely to shorten files. Real host integration and rendered browser acceptance remain separate work.

Verification: 136 PHP tests passed, 2 skipped, with 2,974 assertions; all 43 JavaScript tests passed. Pint, Blade compilation, changed JavaScript syntax checks and whitespace checks passed. No database migrations or live-record changes were performed. Browser interaction testing was not performed in this refactor.
