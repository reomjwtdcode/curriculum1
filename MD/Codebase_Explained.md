# Understanding the Curriculum Management Codebase

This is the one developer guide for the module (it absorbed the former `MD/22_Developer_Start_Here.md` on Nov 17, 2026). For a quick start, read section 1, then **Where to make common changes** in section 22 and the integration table in section 23. Feature rules live in `MD/19`, `MD/23`–`MD/26`; cleanup history in `MD/27_Cleanup_Plan.md`.

## November 9 readability update

Page factories now show draft loading and revision preparation with explicit variables and dependencies. Catalog status filtering, pagination and comparison have named methods, with explicit Blade output keys. Approval listing dependencies are constructor arguments and its row construction uses a direct loop. Entry saving separates source persistence from optional proposal staging. The editor uses one unfinished-save request handler, removes an unreachable rendering branch, and names selection messages and rendering functions by purpose. Catalog request variables distinguish cancellation, request ordering and search timing. The root Blade view selects its browser module with readable conditions. Routes, permissions, schemas, source data and response contracts are unchanged.

This explains the application, with the controller and catalog architecture updated on October 22, 2026 after studying the supplied CLSU-CAIS-main reference archive. Later updates in this document supersede historical workflow examples. It covers our application and how its pieces work together, rather than every line inside third-party packages.

**You do not need to memorize this codebase to understand it.** Start by following one action from beginning to end. Once that makes sense, the other actions reuse many of the same parts.

This is one explanation document, created at your request. Future work should not automatically add explanation or guideline Markdown files.

## 1. Start with this mental model

The application has two sides:

- **Browser:** shows the page and reacts when someone clicks or types. Blade generates the initial HTML; CSS styles it; JavaScript handles interactions.
- **Server:** runs Laravel and PHP. It checks permission, validates input, reads PDFs, and saves or retrieves data.

The browser cannot directly call a PHP class. It sends an HTTP request to a URL. Laravel connects that URL to PHP code through a route.

Here is the usual journey:

```text
User clicks something
    |
Browser sends a request
    |
Route identifies the controller method
    |
Middleware checks the request
    |
Request validation checks the input
    |
Controller asks a factory or service to do the work
    |
Service reads files or uses models to access the database
    |
Controller returns HTML or JSON
    |
Browser displays the result
```

Some requests only open a page. Others extract a PDF or save a curriculum. They do not all need every step above.

### What each layer means

| Name | Plain explanation | Example here |
|---|---|---|
| Route | Connects a URL and HTTP method to an action | `/curricula/import` opens the import page |
| Middleware | Checks a request before it reaches the action | Permission and CSRF checks |
| Controller | Receives the request and delegates the work | `CatalogController` |
| Form Request | Defines acceptable incoming input | `EntryRequest` |
| Factory | Prepares the information needed to build a page | `PageFactory` |
| DTO | Carries a defined set of values between classes | `ChecklistSubmission` |
| Service | Performs a specific application task | `Publisher` |
| Model | Represents and queries database records | `Subject` |
| Repository | Provides a place to obtain catalog data | `CatalogRepository` |
| View | Describes the HTML shown to the user | `import.blade.php` |
| Resource | Gives JSON responses a consistent shape | `ModuleResponse` |

You can remember the main distinction as: **controller coordinates, service works, model accesses records, view displays.**

## 2. The folders

### Role-based HTTP and view folders (November 2, 2026)

Controllers under `Http/Controllers/Curriculum/` now use `Admin/`, `Chair/`, `Oloi/` and `Shared/`. Admin contains access management; Chair contains entry/import and approval-status pages; Oloi contains the approval queue. Shared contains the catalog, drafts, revisions, removal, program requests, approval transitions and local role preview. Approval transitions remain shared because submission and review are actions by different roles. Route Gates and service authorization remain the access boundaries; directory placement grants no permissions.

Views under `resources/views/curriculum/` use matching lowercase `admin/`, `chair/`, `oloi/` and `shared/` folders. The approval queue and status pages include one shared listing. Manual entry and its editor partials stay shared because Admin revision editing reuses them; PDF import belongs to Chair. Catalog, program requests, drafts, review actions and the local role preview are shared. Services, models, requests and factories retain their responsibility-based organization. URLs, route names, payloads and browser module names are unchanged.

### Naming update (November 2, 2026)

Keep `Curriculum` as the module folder within Laravel's controller, request, service, factory, DTO and resource layers. Inside that namespace, name classes by their responsibility: `AccessRequest`, `ApprovalController`, `EntryService`, `PageFactory` and `PageData`. The catalog entry controller is `CatalogController`; permission scoping is `AccessScope`; the shared JSON envelope is `ModuleResponse`. This removes the repeated `Curriculum` prefix from 35 filenames and their class references.

The four module access/workflow models now live in `Models/Curriculum/`: `ProgramAssignment`, `RequestedProgram` (a chair's request for a new program; renamed from `ProgramRequest` on Nov 17, 2026 so it no longer shares a name with the `ProgramRequest` form request), `ProgramMajor` and `WorkingDraft`. Each explicitly maps to its existing `curriculum_*` table. Their relationships, user references, connection selection, keys and stored values are preserved. `Models/Cais/` continues to hold the integration models; shared authentication models remain in `Models/`. Middleware, commands, Blade components and test classes retain their domain-specific names. Database tables, stored records, route names, URLs and permissions retain their existing identifiers. The tables and examples below use the new PHP class names. The reference archive recorded for the earlier architectural review is `CLSU-CAIS-main`; these naming changes preserve the existing Laravel layers and CAIS technical standard.

Paths below are relative to the project root.

```text
app/
  Console/Commands/             Terminal commands
  Data/Curriculum/              DTOs
  Exceptions/                  Error handling
  Factories/Curriculum/         Page preparation
  Http/
    Controllers/Curriculum/    HTTP actions
    Middleware/                Request checks
    Requests/Curriculum/       Input validation
    Resources/Curriculum/      JSON response format
  Models/Cais/                 CAIS Eloquent models
  Models/Curriculum/           Program assignments, requests, majors and working drafts
  Providers/                  Application setup
  Services/Curriculum/
    Access/                   Roles, program scope and assignments
    Approval/                 Review decisions and remarks
    Catalog/                  Browsing and comparing curricula
    Draft/                    Unfinished entries and revision proposals
    Import/                   PDF and manual entry
    Publication/              Writing curricula to CAIS tables
    Reference/                Program and major information
    Revision/                 Editing and removing versions
    Validation/               Shared curriculum rules
  View/Components/            Reusable Blade component classes

config/                       Application settings
database/
  imports/                    Supplied reference data and test datasets
  migrations/                 Database structure changes
  seeders/                    Explicit reference-data population
public/js/                    Browser JavaScript
resources/
  css/                        Styling source
  views/                      Blade templates
routes/                       URL definitions
storage/                      Private files, logs, caches
tests/                        Automated checks
```

Other important root items:

| Item | Purpose |
|---|---|
| `artisan` | Laravel's terminal entry point |
| `composer.json` | PHP package requirements and project setup |
| `composer.lock` | Exact resolved PHP package versions |
| `package.json` | JavaScript/build tooling and npm commands |
| `package-lock.json` | Exact resolved npm package versions |
| `vite.config.js` | Frontend build configuration |
| `.env` | Local environment settings, including credentials |
| `.env.example` | Example settings for another installation |
| `.gitignore` | Files Git should ignore when they are not already tracked |
| `vendor/` | Installed PHP dependencies; normally do not edit these |
| `node_modules/` | Installed frontend/build dependencies; normally do not edit these |
| `bootstrap/` | Laravel startup and generated framework caches |

The source code and installed libraries are different things. Most daily work happens in `app/`, `resources/`, `public/js/`, and `routes/`.

## 3. Reading PHP without getting lost

Consider this real controller method:

```php
public function import(PageFactory $pages): View
{
    return view('index', $pages->pdf()->viewData());
}
```

Read it in this order:

1. `public function import` means this class has an accessible method named `import`.
2. `PageFactory $pages` means it needs a page factory. Laravel supplies that object.
3. `: View` means the method returns a Laravel view.
4. `$pages->pdf()` prepares the PDF import page information.
5. `->viewData()` turns that information into the array passed to Blade.
6. `view('index', ...)` renders `resources/views/index.blade.php`.

The controller does not manually create the factory with `new` because Laravel's **service container** can construct dependencies. That is called dependency injection.

Useful symbols:

| Syntax | Meaning |
|---|---|
| `$name` | A PHP variable |
| `$object->method()` | Call a method on an object |
| `ClassName::method()` | Call a class-level method; Eloquent also uses this query style |
| `namespace ...;` | Identifies where a class belongs |
| `use ...;` | Lets this file refer to a class by its short name |
| `?string` | A string or `null` |
| `readonly` | A property cannot be reassigned after initialization |
| `...$values` inside an array | Includes the values from another array |
| `throw` | Stops normal execution with an exception |
| `try` / `catch` | Attempts work and handles an error |

Do not try to understand an entire large class in one pass. Find the public method called by the controller, then follow only the methods it uses.

## 4. Routes: where each button eventually goes

Open [routes/web.php](../routes/web.php).

| HTTP method | URL | Controller method | Job |
|---|---|---|---|
| GET | `/` | `index` | Show the explorer or return updated explorer HTML |
| GET | `/curricula/create` | `create` | Open manual entry |
| GET | `/curricula/import` | `import` | Open PDF import |
| GET | `/curricula/majors` | `majors` | Return choices for the selected program |
| POST | `/curricula/extract` | `extract` | Validate the upload and extract a preview |
| POST | `/curricula/manual` | `storeManual` | Save manual V1 |
| POST | `/curricula/imports` | `storeImport` | Save the reviewed PDF preview |
| GET | `/curricula/{curriculum}/edit` | `edit` | Open an existing version for editing |
| POST | `/curricula/{curriculum}/revisions` | `revise` | Save changes as another version |
| DELETE | `/curricula/{curriculum}` | `destroy` | Remove selected versions or the whole series from the catalog |

`{curriculum}` is a placeholder filled with a record identifier. These routes restrict its format to the module's `manual-...` or `import-...` identifiers.

`GET` retrieves information. `POST` submits work. `DELETE` requests removal.

A route name such as `curricula.import` is a convenient internal label. Blade can use `route('curricula.import')` to generate the URL.

### Where `import-curricula` is connected

The route group uses:

```php
middleware('can:import-curricula')
```

Laravel's `can` middleware asks the Gate named `import-curricula` whether the request is allowed.

That Gate is defined in [AppServiceProvider.php](../app/Providers/AppServiceProvider.php). It checks module permissions through `AccessScope`. Local role preview is a separate development-only entry point.

**Two layers, each check once (cleanup Step 8, Nov 17, 2026):**
- **Routes** keep one coarse role/permission guard per route or group (for example `can:import-curricula`).
- **Record checks** ("may this user act on *this* program or curriculum?") run once, in the service, through
  `AccessScope`, and answer 403. Do not repeat them in controllers or form requests. For example:
  - `canCreate` runs in `ImportStore::preview()` (PDF preview), `ProposalStore::stage()` (every manual and
    PDF save) and `WorkingDraftStore` (unfinished drafts).
  - `canEdit` for a revision runs in `RevisionService::save()` on the locked row.
- **`App\Policies\CurriculumPolicy`** (`view`, `edit`, `submit`, `download`) is the Laravel entry point to
  those rules. It is registered for `CurriculumProposal` and `CurriculumPublication` in `AuthServiceProvider`.
  - With a model: `Gate::authorize('edit', $proposal)` or `$user->can('edit', $publication)`.
  - With a catalog array (Blade): the named Gates `edit-curriculum`, `submit-curriculum` and
    `download-curriculum` call the same Policy methods, so `@can('edit-curriculum', [$record])` still works.
  - The Policy only forwards to `AccessScope`; change a rule there, not in the Policy.
- **Form requests only validate input.** `ProgramManifest::selectionRules()` checks that the program exists in
  the inventory, not that the user is assigned to it. The entry dropdowns still list only the chair's programs
  (`entryOptions()`).

The actual CAIS permissions and role/session identifiers still need to be connected.

## 5. The controller and why pages return `index`

The catalog controller is [CatalogController.php](../app/Http/Controllers/Curriculum/Shared/CatalogController.php). Entry/import actions are in `EntryController`, revision actions in `RevisionController`, and removal in `RemovalController`. Drafts, access management, program requests, and approval retain their dedicated controllers.

It has three broad responsibilities:

1. Ask the page factory for a page.
2. Pass validated input to the appropriate service.
3. Return a view, redirect, or JSON response.

It should not contain the entire PDF parser or database publication process. Keeping those tasks in services makes them easier to follow and test separately.

### `index.blade.php` is the shared page shell

[index.blade.php](../resources/views/index.blade.php) provides:

- The HTML document structure.
- The CSRF token used by requests.
- The JavaScript asset base URL.
- The CSS entry point.
- The script component.
- A shared message area.
- A place to insert the selected screen.

This line inserts the actual screen:

```blade
@include ($screen)
```

`$screen` is a variable supplied by the page factory. For example:

```text
curriculum.import
    means
resources/views/curriculum/chair/entry/import.blade.php
```

Returning `index` does **not** mean every route displays the same page. It means the routes reuse the same outer document.

### Page factory and page DTO

[PageFactory.php](../app/Factories/Curriculum/PageFactory.php) prepares:

- `catalog()`: delegates explorer data and filter state to `CatalogPageFactory`.
- `manual()`: program/college choices and a manual draft token.
- `pdf()`: import-page choices.
- `revision()`: an existing curriculum snapshot inside the entry screen.

[PageData.php](../app/Data/Curriculum/PageData.php) carries the screen name, values, and optional state.

This DTO is a container for page information. It is not a database table.

## 6. Blade views: which file controls what you see

All these files are inside `resources/views/`.

| View | Responsibility |
|---|---|
| `index.blade.php` | Shared HTML shell |
| `curriculum/explorer.blade.php` | Explorer screen and surrounding layout |
| `curriculum/filters.blade.php` | Catalog filtering controls |
| `curriculum/curricula.blade.php` | Curriculum listing |
| `curriculum/catalog.blade.php` | Selected curriculum content |
| `curriculum/checklist-table.blade.php` | Subject checklist display |
| `curriculum/comparison.blade.php` | Curriculum comparison |
| `curriculum/history.blade.php` | Subject history display |
| `curriculum/import.blade.php` | PDF upload and review screen |
| `curriculum/manual-entry.blade.php` | Manual entry and revision screen |
| `curriculum/partials/program-major-fields.blade.php` | Shared program/major controls |
| `curriculum/partials/row-template.blade.php` | Editable subject-row template |
| `curriculum/partials/prerequisite-fields.blade.php` | Prerequisite controls |
| `curriculum/partials/remove-button.blade.php` | Removal controls and confirmation forms |
| `components/searchable-select.blade.php` | Reusable searchable dropdown |
| `components/field-error.blade.php` | Field validation message |
| `components/curriculum-scripts.blade.php` | Module script/import-map output |

Blade runs on the server. The browser receives the generated HTML, not executable Blade directives.

`{{ $value }}` outputs an escaped value. `@if` conditionally includes content. `@foreach` repeats content. A partial is simply a smaller view included by another view.

## 7. JavaScript: what happens after the page appears

All browser JavaScript lives in [public/js](../public/js).

| Module | Responsibility |
|---|---|
| `app.js` | Reads the page marker and lazy loads the appropriate page module |
| `explorer.js` | Explorer interactions, fetching updates, and refreshing displayed results |
| `catalog-state.js` | Filter/query state helpers |
| `entry.js` | Program selection, upload preview, editable rows, review, and submission |
| `checklist.js` | Row and unit calculation helpers |
| `prerequisites.js` | Earlier-subject choices, stable row identities, and prerequisite handling |
| `http.js` | Shared `fetch()` requests, response handling, and feedback |
| `searchable-select.js` | Search and selection behavior for dropdowns |
| `sidebar.js` | Mobile sidebar behavior |
| `removal.js` | Compatibility stub for older cached imports; current removal uses Blade forms |

### Why `app.js` does not load everything immediately

`index.blade.php` gives the body a `data-curriculum-page` value.

- `explorer` loads `explorer.js`.
- `entry` loads `entry.js`.

This is lazy loading: a page loads the code it needs.

`CurriculumScripts`, in `app/View/Components/`, adds content hashes to module URLs through an import map. When a file changes, its URL changes so the browser can obtain the updated code.

Vite builds the CSS. These public JavaScript modules are served directly and use explicit `.js` imports.

### What `async`, `await`, and AJAX mean here

```javascript
const response = await fetch(url, options);
```

Conceptually: “Send this request and continue this function when its response arrives.”

The browser remains able to work while the network request is pending. `async` marks a function that works with promises; `await` waits for a promise's result inside that function.

AJAX means updating a page through requests without navigating away for every action. This project uses native `fetch()`, not jQuery.

### Rows in the editor

The editor keeps subject information in JavaScript data and renders controls for it. Changes update that data.

Grouping by year/semester and filtering rows make the editor easier to browse. A hidden row is not automatically removed from the submitted curriculum.

Unit totals are calculated from lecture and laboratory units. Prerequisite choices come from earlier semesters, while a separate text field handles requirements such as standing or instructor consent.

The server validates these rules again. A correct-looking browser form alone is not sufficient.

## 8. Validation, DTOs, and responses

### Form Requests

Located in `app/Http/Requests/Curriculum/`:

| Class | Checks |
|---|---|
| `EntryRequest` | Manual entry or extraction input and selected program/major (input only; program access is checked in the service) |
| `ImportRequest` | Reviewed PDF submission |
| `MajorsRequest` | Program used to obtain major choices |
| `RevisionRequest` | Changes submitted for another version |

When a controller method asks for one of these classes, Laravel validates it before running the method.

Validation also exists deeper in the services for rules tied to stored drafts, relationships, and publication. This matters because a service may also be called outside an HTTP controller.

### DTOs

Located in `app/Data/Curriculum/`:

| Class | Carries |
|---|---|
| `PdfExtraction` | Uploaded PDF, metadata, and draft owner |
| `ChecklistSubmission` | Draft token, owner, rows, and metadata |
| `PageData` | Screen name and page data |
| `PublicationPlan` | Prepared information for database publication |
| `CurriculumRecord` | A saved curriculum: typed `id`, `programId`, `status`, `version`, `seriesId`, `isProposal`, `proposalOwnerId`, `removedAt`; other fields in `data` |

DTO means **Data Transfer Object**. Its purpose is to make the expected information explicit.

`CurriculumRecord` is being introduced gradually (cleanup Step 8 item 3):
- **Building one:** `CurriculumRecord::fromModel($row)` from a saved row, `fromArray($record)` from a record or
  catalog array, or `CurriculumRecord::from($either)` when you may have either. `toArray()` turns it back.
- **Defaults:** they match how the arrays were always read. A missing status is `draft`, a missing series is the
  record's own ID, and an empty `removed_at` means not removed.
- **Where it's used so far:** `AccessScope` and `CurriculumPolicy`. `AccessScope`'s record methods accept a DTO
  or an array, so other services can switch one at a time.

### JSON response

`ModuleResponse` produces this common shape:

```json
{
  "success": true,
  "message": "Curriculum saved as version 1.",
  "data": {
    "id": "the-module-record-id",
    "redirect": "the-destination-url"
  },
  "errors": null
}
```

`http.js` can handle responses consistently because their outer structure is predictable.

`CurriculumOperationFailed` and `Exceptions/Handler.php` help turn unexpected failures into useful responses while reporting technical details for diagnosis.

## 9. Complete journey: importing a PDF

Follow this sequence when studying the import:

1. **Open the page.** `GET /curricula/import` calls `import()`.
2. **Prepare the screen.** The factory supplies college/program choices and PDF mode.
3. **Choose metadata.** `entry.js` updates program and major controls.
4. **Choose a PDF and extract.** JavaScript submits the upload to `/curricula/extract`.
5. **Check permission and input.** The route Gate, request rules, and domain validation run.
6. **Check the filename.** `Filename` checks the selected program and, when applicable, major.
7. **Check duplicates and limits.** The store checks the file and existing import information.
8. **Read the PDF.** `ProgramOfStudyExtractor` uses Smalot and the application's parsing rules.
9. **Create a temporary preview.** The PDF/draft is retained privately and tied to the session owner.
10. **Return rows.** The browser shows editable extracted subjects.
11. **Review and correct.** The user checks units, prerequisites, semesters, and elective entries.
12. **Confirm the save.** The browser posts the reviewed rows and draft token to `/curricula/imports`.
13. **Validate again.** The server verifies the draft and submitted rows.
14. **Save the source record.** `ImportStore` writes the private curriculum record.
15. **Publish when database catalog mode is enabled.** `EntryService` calls `Publisher`.
16. **Return the destination.** The browser opens the saved curriculum.

### Important import files

| File | Purpose |
|---|---|
| `Import/EntryService.php` | Coordinates extraction/save and handles failures |
| `Import/ImportStore.php` | PDF preview drafts, duplicate checks, and saving new curricula as proposals |
| `Import/ProgramOfStudyExtractor.php` | PDF text/table interpretation |
| `Validation/ChecklistRows.php` | Subject row checks (finished and unfinished) and the list of row fields; used by imports, manual entry, revisions, and publication |
| `Validation/Filename.php` | Program/major filename matching |
| `Validation/ChecklistPrerequisites.php` | Structured prerequisite validation |

These paths are under `app/Services/Curriculum/`.

### What the filename rule can and cannot do

The rule normalizes capitalization and separators such as spaces, underscores, and hyphens. It checks for the appropriate program and major wording.

It can catch someone selecting Biology while uploading an Information Technology-named file.

It cannot prove that a correctly named PDF contains the correct curriculum. That is why content review is still necessary.

### Why PDF extraction sometimes needs correction

A PDF often contains positioned text rather than a clean spreadsheet table. Columns, wrapped titles, repeated headings, and elective sections can vary.

The extractor must reconstruct the intended rows. Current rules handle supported layouts, but a new format may require another parsing rule.

- No laboratory column means the printed units belong to lecture units, with laboratory units set to zero.
- Blank and dash values in layouts that actually have those cells retain their source meaning.
- Summary totals should not become subjects.
- Semester code `3` is displayed as Mid Year/Summer.
- Elective choices are kept separately from checklist totals.
- Scanned image-only PDFs need a text layer; Smalot is not an OCR engine.

## 10. Complete journey: manual entry

Manual entry shares much of the PDF save process:

```text
Open /curricula/create
  -> Factory creates choices and a draft identity
  -> User enters metadata and subjects
  -> JavaScript submits reviewed rows
  -> Request and service validate them
  -> Store saves the manual source record
  -> Publisher writes database records when enabled
  -> Browser opens the curriculum
```

`ManualDraftIdentity` creates and validates a session-bound draft identity. It helps distinguish a new form from a retry of a form already saved.

**Idempotent** means repeating the same completed request should not create another copy. For example, retrying after a network problem should not accidentally create two V1 curricula.

Manual records identify their source as manual. They do not pretend to have a PDF checksum, extracted text, or PDF page numbers.

## 11. Models and the database

Eloquent is Laravel's model-based database interface.

For example, this style starts a query using the publication model:

```php
CurriculumPublication::query()->where('record_id', $id)->first();
```

It asks for the first publication whose `record_id` matches `$id`.

### The models

Located in `app/Models/Cais/`:

| Model | Table | Meaning |
|---|---|---|
| `CaisModel` | No separate table of its own | Shared configured connection behavior |
| `Program` | `tbl_course` | Academic program |
| `Major` | `tbl_major` | Major associated with a program |
| `Curriculum` | `tbl_curriculum` | Curriculum database record |
| `CurriculumVersion` | `curriculum_versions` | Program/version/year/status mapping |
| `Subject` | `tbl_subjects` | Published subjects linked to a curriculum |
| `CurriculumPublication` | `curriculum_publications` | Module publication identity, source snapshot, and created subject IDs |

`app/Models/User.php` is the Laravel user model. Its existence does not mean the host CAIS login/role integration is complete.

### How to read a model

Common model properties:

- `$table`: which database table to use.
- `$primaryKey`: which column uniquely identifies a row.
- `$timestamps`: whether Eloquent manages `created_at` and `updated_at`.
- `$fillable`: attributes allowed through mass-assignment operations.
- `$casts`: how stored values should be represented in PHP, such as JSON becoming an array.

Relationships such as `belongsTo()` and `hasMany()` describe how records connect. Defining an Eloquent relationship does not itself create a database foreign-key constraint; migrations handle database structure.

### Why there is a publication table

The module needs to remember which source record produced which database curriculum and subjects.

`curriculum_publications` stores that link, including:

- `record_id`: the module's identifier.
- `record_hash`: a fingerprint used to detect conflicting repeat publication.
- `curriculum_id`: the resulting curriculum database ID.
- `course_id` and `major_id`: mapped CAIS reference IDs.
- `source_record`: the detailed reviewed curriculum snapshot.
- `subject_ids`: the IDs of subjects created during publication.
- `removed_at`: whether the publication has been withdrawn from the visible catalog.
- `status`, `version`, `series_id`, `program_key`: the record's `approval_status`, `version`, `series_id`
  (or the row's own `record_id`) and `program_id`. The database filters on them (for example the approval list's
  `WHERE status = ?`). `curriculum_proposals` has the same four columns. Since Nov 17, 2026 (cleanup Step 7)
  they are the **only** copy: these fields are no longer stored inside `source_record`.

**Read a row with `record()`, not `->source_record`.** `App\Models\Cais\Concerns\StoresRecordFieldsInColumns`
gives both models `record()`, which returns `source_record` with the four fields added back from the columns, so the
array looks the same as before. To change a record, put the fields in the array, assign it to `source_record` and
call `save()`: the four fields move into their columns and out of the JSON. A field that is missing from the array
leaves its column unchanged, and a null `status` throws instead of saving. Raw query-builder updates skip model
events, so do not use them for these tables.

`subject_ids` is a stored list of IDs. It is not itself a separate foreign key for each array item. The normalized subject-to-curriculum link is stored on the subject records.

### Module IDs and database IDs are different

An identifier such as `import-...` identifies a module source record.

An integer such as `tbl_curriculum.id = 42` identifies a database row.

A manifest program key identifies a supplied inventory entry.

These identifiers serve different purposes. Mapping explicitly connects them; their text or numbers are not assumed to match.

## 12. What publication actually does

Read [Publisher.php](../app/Services/Curriculum/Publication/Publisher.php).

Its main public operations are:

- `plan()`: validates and prepares the information required for publication.
- `publish()`: writes the records inside a database transaction.
- `checkRevision()`: checks a revision's relationship to its existing version history.

Publication checks reference mappings and source data before creating records.

For a new saved version, it creates:

1. A `tbl_curriculum` row.
2. A `curriculum_versions` row.
3. Its `tbl_subjects` rows.
4. A `curriculum_publications` row connecting them to the reviewed source record.

A **transaction** means the database work is committed together or rolled back if it fails. Database locks help prevent competing saves from creating conflicting results.

The database transaction does not make filesystem writes transactional. A private record can exist after a failed database publication, so the code must distinguish saved files from successfully published catalog entries.

### Saved is different from active

New versions are published with `status = 0`.

The intended effective-curriculum rule is the highest curriculum ID for a program **among mappings with `status = 1`**. Selecting the highest ID without filtering status would be incorrect.

Saving or editing does not automatically approve or activate a curriculum.

### Why old subject IDs stay

An existing subject may already be referenced by another system. Replacing its meaning during revision could change the interpretation of historical schedules.

The revision process creates new rows and preserves old IDs. The host scheduling query still needs compatibility verification; the module does not rewrite scheduling records.

## 13. Why JSON files still exist

There are several different uses of JSON:

| Location | Purpose |
|---|---|
| `database/imports/clsu-programs.json` | Supplied program/college inventory |
| Other BSIT JSON files in `database/imports/` | Explicit regression/reference datasets |
| `storage/app/curriculum-imports/records/` | Old saved snapshots (backup only; since Nov 16, 2026 new saves go to `curriculum_proposals`) |
| `source_record` in `curriculum_publications` | Database-stored reviewed snapshot |
| Local reference mapping file under private storage | Explicit local manifest-to-database mapping |

JSON is a data format. A JSON field stored in MySQL is still database data.

The source snapshot preserves details that do not map neatly to existing subject columns, including provenance and curriculum editing information.

The catalog always uses the database (`curriculum_proposals` and `curriculum_publications`); there is no file-storage mode. There are configuration switches:

- `CURRICULUM_PUBLICATION_ENABLED`: permit publication writes.
- `CURRICULUM_LOCAL_MAPPINGS`: permit the configured local reference mapping path.

These settings must be consistent with the intended environment. This explanation does not assert your current `.env` values.

The catalog never reads `curriculum-imports/records/*.json`; a leftover backup JSON file alone is not proof that a curriculum is currently visible or published.

## 14. Browsing, comparing, and history

The catalog classes live in `app/Services/Curriculum/Catalog/`.

| Class | Job |
|---|---|
| `CatalogRepository` | Loads reference data and saved curricula |
| `SavedCurricula` | Turns the saved records the user may see into catalog curricula and subject lines |
| `CatalogExplorer` | Helps organize, filter, and present catalog information |
| `CatalogPage` | Interprets query/filter state and prepares catalog view data |
| `CatalogComparison` | Compares subject identities and recorded fields |
| `CaisCatalogReader` | Prepared reader for the mapped CAIS schema |

The live repository obtains saved catalog data through `SavedCurricula`. It does not automatically substitute demonstration curricula when the database fails.

`CaisCatalogReader` is integration code, not a separate “CAIS mode” button. Do not assume that every visible screen directly queries `tbl_subjects` through this class.

For explorer updates:

```text
Filter changes
  -> explorer.js requests updated state
  -> index() asks the page factory for catalog data
  -> Blade renders explorer HTML
  -> JSON carries that HTML and state back
  -> JavaScript updates the displayed screen
```

The initial full-page response and later AJAX responses can reuse the same Blade views.

Comparison needs rules for matching subjects. A title difference, unit difference, or prerequisite difference only makes sense after identifying which rows should be compared. Ambiguous matches should not be treated as certain.

## 15. Editing creates another version

Read [RevisionService.php](../app/Services/Curriculum/Revision/RevisionService.php).

The edit route retrieves the saved source snapshot. The factory opens the entry screen with those rows already filled in.

On save, the service:

1. Finds the existing publication.
2. Validates the submitted changes.
3. Keeps the curriculum's program/major identity.
4. Preserves its series relationship.
5. Assigns the next version number.
6. Rejects an unchanged submission.
7. Publishes the new version with new database rows.

The snapshot uses relationships such as `series_id` and `revision_of` to connect versions.

Example:

```text
Original upload: V1
    |
Edit and save: V2
    |
Edit and save again: V3
```

V1 remains available as historical data. Editing V1 is not simply an SQL update that overwrites all its subjects.

Concurrency and retry checks matter here: two requests should not independently create conflicting versions from the same history.

## 16. What “remove” currently means

Read [RemovalService.php](../app/Services/Curriculum/Revision/RemovalService.php).

The current database behavior is withdrawal:

- Mark the selected publication records with `removed_at`.
- Set their version mappings to inactive.
- Exclude them from the visible catalog.
- Preserve historical curriculum rows, subjects, and source files.

The UI supports selected versions or all versions in the same curriculum series.

This explains why a curriculum can disappear from the application while its rows remain in the database. The current operation is not a physical purge of all related data.

Old IDs do not need renumbering. References depend on stable IDs, not consecutive numbering.

Duplicate checks must distinguish a current publication from a withdrawn one. Otherwise, a user could be blocked from reimporting a file whose visible curriculum was removed.

The current removal workflow is also not a complete archive-management interface with browsing and restoration.

## 17. Programs, majors, colleges, and mappings

`Reference/ProgramManifest.php` reads the supplied inventory and exposes choices suitable for the UI.

The base program and major are separate selectors. A selected combination resolves to an explicit inventory entry.

Example:

```text
Program: Bachelor of Science in Biology
Major: Biotechnology
    |
Resolved manifest entry
    |
Explicit CAIS course_id and major_id mapping
```

The college selector narrows program choices. The browser filtering is convenient, while the server still verifies valid program/major membership.

`Reference/LocalReferenceSeeder.php` and `database/seeders/LocalCaisReferenceSeeder.php` support explicit local reference population.

Temporary local values for `course_type` and `course_status` are configured in `config/curriculum_reference.php`. They are not confirmed production CAIS meanings. In particular, the temporary program `course_status` value should not be confused with the confirmed curriculum-version `status` rule.

Do not guess a real CAIS ID from a similar program name.

## 18. Middleware, providers, and framework files

### Middleware

Located in `app/Http/Middleware/`, registered through Laravel's HTTP kernel:

| Middleware | General purpose |
|---|---|
| `VerifyCsrfToken` | Protects state-changing web requests against forged cross-site submissions |
| `EncryptCookies` | Encrypts protected application cookies |
| `Authenticate` | Handles requests requiring authentication |
| `RedirectIfAuthenticated` | Handles guest-only routes for an authenticated user |
| `TrimStrings` | Removes surrounding whitespace from applicable input |
| `ConvertEmptyStringsToNull` | Converts applicable empty inputs to `null` |
| `PreventRequestsDuringMaintenance` | Handles maintenance mode |
| `ValidateSignature` | Checks signed URLs when used |
| `TrustProxies` | Controls interpretation of trusted proxy headers |
| `TrustHosts` | Provides host validation when configured |

Having a middleware file does not mean every route uses it. Check `app/Http/Kernel.php` and the route middleware.

### Providers

Providers set up framework behavior:

- `AppServiceProvider`: currently defines the curriculum Gate and rate limits.
- `RouteServiceProvider`: loads routes and route-related configuration.
- `AuthServiceProvider`: authentication/authorization setup; registers `CurriculumPolicy` for both curriculum models.
- `EventServiceProvider`: event/listener setup.
- `BroadcastServiceProvider`: broadcasting setup when used.

The extraction limiter is five requests per minute per IP; the save limiter is thirty. These are request-rate controls, not a replacement for authorization.

## 19. Configuration and storage

| Configuration | Responsibility |
|---|---|
| `config/curriculum.php` | Curriculum connection/table and module settings |
| `config/curriculum_imports.php` | PDF limits: 150 pages and 2,048 KB |
| `config/curriculum_publication.php` | Database catalog/publication switches and mappings |
| `config/curriculum_reference.php` | Local reference population policy |
| `config/database.php` | Database connection definitions |
| `config/filesystems.php` | Storage disks |
| `config/cache.php` | Cache and lock backend |
| `config/session.php` | Session storage and cookie settings |
| `config/logging.php` | Log destinations |
| `config/auth.php` | Authentication configuration |
| `config/view.php` | View paths and compiled Blade storage |

The other Laravel configuration files cover features such as mail, queues, hashing, broadcasting, CORS, and Sanctum. Their presence does not imply the curriculum workflow uses every feature.

`.env` supplies environment-specific values to configuration. Never publish passwords in explanation files or commit them to Git.

After an environment change, cached Laravel configuration can still contain old values. A database connection problem can therefore be a settings/cache problem rather than lost curricula.

Private uploads belong under application storage, not the public JavaScript directory. Logs under `storage/logs/` help diagnose failures. Compiled views and cache files are generated artifacts.

## 20. Migrations and commands

### Migrations

A migration describes a database structure change. A model describes how PHP works with records. They are related but not interchangeable.

The CAIS migrations under `database/migrations/cais/` introduce or adjust:

1. Curriculum/version mapping and subject linkage.
2. Version status in place of the separate effective-curriculum table.
3. Publication tracking.
4. Withdrawal support and nullable effective-year handling.

The older default Laravel migrations create framework tables such as users, password resets, failed jobs, and personal access tokens.

Do not use a destructive database reset as a routine way to understand these files.

### Application commands

Located in `app/Console/Commands/`:

| Class | Purpose |
|---|---|
| `PlanProgramImport` | Inspect proposed program mapping/import work |
| `PruneCurriculumImportDrafts` | Clean expired temporary import drafts |

`app/Console/Kernel.php` controls scheduled console work. Removing expired drafts is different from deleting saved curriculum versions.

`routes/console.php`, `routes/api.php`, and `routes/channels.php` are Laravel route-registration locations for other kinds of entry points. The curriculum browser workflow described here is registered in `routes/web.php`.

## 21. Tests: how we check behavior

Tests are under `tests/`.

| Area | Examples of what it checks |
|---|---|
| Import tests | Extraction, duplicate handling, review/save validation |
| Filename tests | Program and major filename matching |
| Manual-entry tests | Entered rows, draft identity, retries |
| Publication tests | Mapping and database writes |
| Removal tests | Selected/all-version withdrawal behavior |
| Catalog tests | Loading, filtering, and saved records |
| Major-selection tests | Valid program/major combinations |
| Script tests | JavaScript asset loading |
| Unit tests | Smaller comparison and parser rules |
| JavaScript tests | Checklist, prerequisites, and sidebar helpers |

`tests/Fixtures/` provides controlled test data. The fictional BSIT revision in `database/imports/` is a regression fixture, not an automatically loaded live curriculum.

Typical development commands:

```powershell
php artisan route:list --path=curricula
php artisan test
npm test
npm run build
```

Use the PHP executable compatible with the installed dependencies. If the terminal PHP differs from Herd's PHP, a command can fail before the application itself runs.

`npm run build` builds frontend assets; it does not save curricula. Tests are useful evidence for covered behavior, but do not prove that every external CAIS query is compatible.

## 22. Where to look when something breaks

| Problem | Start here | Then inspect |
|---|---|---|
| Page URL does not work | `routes/web.php` | Controller method and middleware |
| Page has the wrong content | Page factory | `$screen` and the corresponding Blade view |
| Button does nothing | Browser console and Network tab | `app.js`, then the page module |
| “Page scripts could not be loaded” | Failed module request in Network tab | Asset base URL, imports, script component |
| Wrong program/major choices | `ProgramManifest` | Inventory and `entry.js` |
| Filename rejected | `Filename` | Selected program and major |
| PDF rows incorrect | `ProgramOfStudyExtractor` | Extracted text and the PDF's actual layout |
| Units or prerequisites rejected | Form Request and shared validation | Row data sent by `entry.js` |
| Save fails | Response errors and Laravel log | Entry service, store, publisher |
| Curriculum missing after a database transfer | Connection configuration | Publication/catalog settings and database contents |
| Removed curriculum still exists in MySQL | Removal service | `removed_at` and version `status` |
| Wrong comparison result | `CatalogComparison` | Subject matching and source values |

A useful debugging habit:

1. Identify the exact user action.
2. Find the request URL in the browser's Network tab.
3. Find that route.
4. Follow its controller method to the service.
5. Read the error or returned data.

This is much easier than opening unrelated files until something looks suspicious.

### Where to make common changes

| Task | Start here |
|---|---|
| Checklist columns or text layout | `resources/views/curriculum/shared/catalog/checklist-table.blade.php` |
| PEOs, outcome statements or their relationship tables | `Validation/ProgramOutcomes`, `public/js/entry/program-outcomes.js`, `MD/24_Program_Outcomes.md` |
| Curriculum map | `Validation/CurriculumMap`, `public/js/entry/curriculum-map.js`, `MD/25_Curriculum_Map.md` |
| Shared layout and navigation | `resources/views/components/curriculum-workspace.blade.php` |
| Colors or shared styles | `resources/css/app.css` (tokens; see `docs/design-reference.md`) |
| Catalog filters | `CatalogPageQuery`, `CatalogQueryValidator`, `CatalogExplorer`, `public/js/catalog/catalog-state.js` |
| Approval/status listing | `ApprovalListService`, `resources/views/curriculum/shared/approval/index.blade.php` |
| Approval rules | `app/Services/Curriculum/Approval/` and the relevant Form Request |
| Entry interactions | `public/js/entry/entry-page.js` |
| Course/unit/row validation | `app/Services/Curriculum/Validation/` (`ChecklistRows`, `ChecklistUnits`, `CourseIdentity`) and the matching `public/js/entry/` helper |
| Who may see or change a curriculum | `AccessScope` (rules), `CurriculumPolicy`, `Roles`, `AppServiceProvider` |
| PDF extraction | `ProgramOfStudyExtractor`, then `ImportStore::preview()` |
| Approved PDF download layout | `Export/ChecklistPdf`, `Export/PdfPageFrame`, `catalog/pdf.blade.php`, `MD/23_Approved_Checklist_Downloads.md` |

`resources/views/index.blade.php` chooses the browser module with `$browserModule`, and `public/js/app.js` loads it. Browser files stay ES modules with explicit `.js` imports; do not move them into Vite's JavaScript pipeline.

## 23. What is still unfinished

### CAIS integration: files to review with the host developer

| Integration decision | Files | Needs confirmation |
|---|---|---|
| Signed-in user/session | `CurriculumAuthenticated`, `Models/User`, `config/auth.php` | How the host supplies its authenticated user |
| Permissions and assignments | `AppServiceProvider`, `AccessScope`, `CurriculumPolicy`, `Roles`, `config/curriculum_access.php` | Actual host role/permission identifiers; local labels are not proof of host mappings |
| Database connections | `config/database.php`, `config/curriculum.php` | Target connections and a compatible schema |
| College/program/major IDs | `config/curriculum_publication.php`, `ProgramMappings` | Authoritative IDs, including major ownership |
| Source storage | `ImportStore`, `config/filesystems.php` | Private storage location and retention of PDFs/raw extraction |
| Publication and host consumers | `Publisher`, `Models/Cais/`, `database/migrations/cais/` | Host checklist/scheduling joins; historical subject IDs must be preserved |
| Host layout and asset URL | `resources/views/index.blade.php`, the workspace component, `CurriculumScripts` | Mount path and shared host layout; keep the Laravel asset base / import map handling |

`curriculum_publication.enabled` gates publication; `local_mappings` is a local reference facility, not permission to invent production identifiers. Enabling one does not complete integration. Never point tests or unreviewed migrations at production. Keep transaction locks, duplicate checks, stale-edit checks and record-level authorization during integration.

The current code has working application workflows, but these integration details remain important:

- Replace local/testing-only authorization with confirmed CAIS permissions.
- Confirm real program type/status values and authoritative reference mappings.
- Verify the host scheduling/checklist queries against the published schema.
- Implement and verify the intended approval/activation workflow.
- Confirm major-aware effective-curriculum selection with the host system.
- Continue testing different PDF layouts against their source documents.
- Decide whether a separate archive/restore interface is required.
- Complete any role-specific UI styling once actual CAIS roles are known.

The technical standard mentions Bootstrap for particular roles and Tailwind for others. The current interface uses Tailwind; the role-specific integration is not established merely because that requirement exists.

Some classes, especially the import store and entry JavaScript, still handle many responsibilities. Folder organization makes navigation clearer, but it does not mean every future refactor has already been completed.

## 24. A practical reading order

### First pass: understand one page

Read these in order:

1. [routes/web.php](../routes/web.php)
2. [EntryController.php](../app/Http/Controllers/Curriculum/Chair/EntryController.php), only `import()`
3. [PageFactory.php](../app/Factories/Curriculum/PageFactory.php), only `pdf()`
4. [index.blade.php](../resources/views/index.blade.php)
5. [import.blade.php](../resources/views/curriculum/chair/entry/import.blade.php)
6. [app.js](../public/js/app.js)

At this point, try explaining aloud: “This URL prepares this screen, puts it inside the shell, and loads this JavaScript.”

### Second pass: follow one save

Read:

1. The submission handling in `public/js/entry/entry-page.js`.
2. `EntryController::storeManual()`.
3. `EntryRequest`.
4. `ChecklistSubmission`.
5. `EntryService::saveManual()`.
6. `ImportStore::saveManual()` validates the rows and builds the record. It writes no file.
7. `ProposalStore::stage()` receives that record and saves it as an unapproved proposal row. `Publisher::publish()` runs later through approval, not on an ordinary draft save.

Ask one question per step: **What information comes in, and what comes out?**

### Third pass: understand versions

Read the `Curriculum`, `CurriculumVersion`, `Subject`, and `CurriculumPublication` models, then the revision and removal services.

Do not start by memorizing the PDF parser. It is one of the more complicated parts because PDF layouts are inconsistent.

## 25. Short glossary

| Term | Meaning |
|---|---|
| Backend | Server-side PHP/Laravel code |
| Frontend | Browser-facing HTML, CSS, and JavaScript |
| Endpoint | URL plus HTTP method that performs an action |
| Payload | Data sent in a request |
| Metadata | Information about the curriculum, such as its name and program |
| Provenance | Where the information came from |
| Manifest | Supplied inventory used as reference data |
| Primary key | A row's unique identifier |
| Foreign key | A database relationship referring to another table's key |
| Mapping | Explicit connection between identifiers from different sources |
| Snapshot | Saved representation of data at a point in time |
| Transaction | Database changes committed or rolled back together |
| Idempotency | Retrying an operation does not create another unintended result |
| Checksum/hash | Fingerprint used to compare content or identify data |
| Session | Server-associated state for a browser's interaction |
| CSRF token | Token used to validate state-changing web requests |
| Migration | Versioned database structure change |
| Seeder | Code that deliberately populates reference or initial data |
| Eloquent | Laravel's model-based database interface |
| Dependency injection | Supplying an object's required collaborators |

You are making progress when you can trace a feature and explain why its parts exist. You do not have to remember every method name. Developers repeatedly look up their own code; understanding the path through it is the skill to build.
# Current folder map

Views in `resources/views/curriculum/` are grouped by screen responsibility:

- `catalog/`: curriculum browsing, subjects, comparison, history, and filters. `index.blade.php` is the explorer page.
- `entry/`: manual entry and PDF import, with their shared form partials.
- `drafts/`: unfinished saved work.
- `approval/`: OLOI review, Chair status tracking, and approval actions.
- `access/`: role assignment and local role preview.

Browser modules stay in `public/js/`: `catalog/` handles browsing, `entry/` handles form editing, `access/` handles assignments, and `shared/` contains HTTP and reusable controls. `app.js` remains the lazy-loading entry point. `CurriculumScripts` versions modules recursively so nested imports receive updated assets.

Backend layers retain Laravel's structure: controllers receive requests, factories prepare screens, DTOs carry data, services implement operations, and models access storage. Approval logic is in `Services/Curriculum/Approval/ApprovalService.php`; unfinished draft storage is in `Services/Curriculum/Draft/`. `Data/Curriculum/CatalogPageQuery.php` represents catalog query parameters and replaces the former `CatalogPage` name.


## 26. Following the reference project's Laravel conventions

The October 22 refactor keeps each responsibility in a predictable folder:

| What you need to change | Where to start |
|---|---|
| Which URL handles an action | `routes/web.php` |
| Open the curriculum catalog | `Http/Controllers/Curriculum/Shared/CatalogController.php` |
| Create manually or import a PDF | `Http/Controllers/Curriculum/Chair/EntryController.php` |
| Edit an approved curriculum or existing proposal | `Http/Controllers/Curriculum/Shared/RevisionController.php` |
| Remove saved records | `Http/Controllers/Curriculum/Shared/RemovalController.php` |
| Allowed access-management fields | `Http/Requests/Curriculum/AccessRequest.php` |
| Required confirmation and review remarks | `Http/Requests/Curriculum/ApprovalRequest.php` |
| Program review fields and mapping inputs | `Http/Requests/Curriculum/ProgramTransitionRequest.php` |
| Catalog URL validation | `Services/Curriculum/Validation/CatalogQueryValidator.php` |
| Catalog filter values | `Data/Curriculum/CatalogPageQuery.php` |
| Catalog page contents | `Factories/Curriculum/CatalogPageFactory.php` |

Paths in this table, except routes, are relative to `app/`.

### Follow a catalog request

```text
routes/web.php
  -> CatalogController::index
  -> PageFactory::catalog
  -> CatalogPageFactory::make
       -> CatalogRepository loads authorized records
       -> CatalogQueryValidator checks filter input
       -> CatalogPageQuery carries typed values and validation errors
       -> CatalogExplorer filters/groups and CatalogComparison compares
  -> PageData carries the prepared screen and values
  -> Blade HTML or ModuleResponse JSON
```

The important correction is that the DTO no longer performs all these tasks itself. You can read `CatalogPageQuery` to see the available filters without needing to understand database loading or HTML preparation. Its `values()` and `state()` methods only expose those values for the view and URL.

### Follow a review action

```text
routes/web.php and permission middleware
  -> ApprovalRequest validates action, confirmation, remarks
  -> ApprovalController::store
  -> ApprovalService::transition
       -> checks actor, record, current state, and saved corrections
       -> updates the record and audit history within a transaction
       -> publishes an official version only on approval
  -> redirect to curriculum details with feedback
```

Moving rules to a Form Request does not grant permission. The route Gates and service record checks still apply. Removal's Form Request also checks its feature flag and permission before validating input.

### What the archive teaches, and what remains module-specific

The supplied archive demonstrates Laravel controller/request/resource/model folders, feature-based views, and reusable Blade components. Its actual code also includes Livewire/Alpine and prototype behavior. The written CAIS standard still supplies our service, DTO, page-factory, PSR-12, and native-JavaScript requirements. We follow those requirements instead of copying every implementation detail from the archive.

The archive's `Subject` maps to scheduling data, so it must not replace our `Models/Cais/Subject` or its `tbl_subjects` mapping. Actual CAIS roles, authentication, and integration joins still need authoritative confirmation.

No database data or migration was changed by this refactor. Existing routes and browser response contracts remain compatible. Large domain operations such as PDF extraction and publication retain their existing behavior; this work does not claim that every future readability improvement is complete.

### Elective entry and review checks (October 24)

`public/js/entry/course-code.js` and `Services/Curriculum/Validation/CourseIdentity.php` apply the matching browser/server identity rules. An elective slot can use a printed placeholder such as `ITELEC 4____`; regular subjects and elective options still need valid numeric catalog numbers. Every occurrence keeps its own identity even when two slots have the same printed code.

`public/js/entry/entry-page.js` handles the Add elective option buttons and retains original extracted values while a PDF preview is open. `editor-sections.js` groups options by specialization and elective group. `checklist.js` calculates totals from courses and slots, excluding options.

`public/js/entry/review.js` computes live editor observations and sends Locate course through the existing validation navigation. For saved records, `CatalogPageFactory` calls `CatalogExplorer::groupChecklist`, which asks `Services/Curriculum/Validation/ChecklistReview.php` for current observations. Blade renders links to the affected checklist occurrences. These checks report possible problems without changing course data, inventing prerequisite mappings or modifying approval status.
