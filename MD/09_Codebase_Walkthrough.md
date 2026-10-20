# Curriculum Module: A Beginner's Walkthrough

Temporary removal flow: Remove curriculum expands a confirmation -> Confirm removal submits a native form with DELETE override -> route permission/CSRF checks -> `CurriculumController::destroy()` -> `CurriculumRemovalService` adds a private `removed_at` marker -> browser redirects to the catalog, which omits the record and subjects. No JavaScript is required for removal. Source files remain. See [Temporary Curriculum Removal](11_Temporary_Curriculum_Removal.md).

October 15 update: `CatalogRepository` now reads the program inventory and saved PDF/manual records only. Old BSIT Test V1/V2 records are retained in regression fixtures, not shown in the live app. The explorer imports `public/js/sidebar.js` to handle its small-screen Menu drawer; `explorer.js` closes it before replacing catalog HTML after filtering.

A guide to how this project's files work together, checked against the implementation on October 14, 2026.

## Start here

Read sections 1-6 first. Follow one action through the files before trying to understand every function. Sections 7 onward explain the other actions and provide a reference for later.

The basic idea is:

```text
You open a page or click something
    -> The browser sends a request
    -> Laravel finds the route and runs its controller method
    -> The controller uses services to do the work
    -> Laravel returns a page or data
    -> The browser displays the result
```

## 1. Two places run the code

**The server runs Laravel/PHP.** It receives requests, checks permission, validates data, reads stored records, and saves changes.

**Your browser runs JavaScript.** It handles clicks, searches dropdowns, edits rows, calculates displayed totals, and sends requests to Laravel.

| Part | What it does here |
| --- | --- |
| PHP / Laravel | Processes requests and checks/saves data on the server |
| Blade | Builds HTML on the server using data from PHP |
| HTML | Defines the page's buttons, inputs, tables, and text |
| Tailwind CSS | Controls appearance, spacing, and CLSU colors |
| JavaScript | Makes the displayed page respond to your actions |

Blade files end in `.blade.php`. The browser receives the HTML that Laravel generates from them; the browser does not execute Blade or PHP.

## 2. A route connects an address to a method

Open `routes/web.php`.

```php
Route::get('/create', [CurriculumController::class, 'create']);
```

Inside the `prefix('curricula')` group, this means:

> When someone requests `/curricula/create` using GET, run `create()` in `CurriculumController.php`.

A **method** is a function belonging to a class. Here, `create()` is a method of `CurriculumController`.

**GET** requests ask for a page or information. **POST** requests send data for processing, such as a PDF upload or a curriculum to save. Typing an address into your browser sends GET; it does not call the POST save method.

### All current curriculum routes

Every method below belongs to `app/Http/Controllers/Curriculum/CurriculumController.php`.

| Request | Method | What happens |
| --- | --- | --- |
| GET `/` | `index()` | Opens the curriculum explorer; also handles AJAX filtering |
| GET `/curricula/create` | `create()` | Opens manual curriculum entry |
| GET `/curricula/import` | `import()` | Opens PDF upload/review |
| GET `/curricula/majors` | `majors()` | Returns the selected program's major/track choices |
| POST `/curricula/manual` | `storeManual()` | Saves a reviewed manual curriculum |
| POST `/curricula/extract` | `extract()` | Reads a PDF and returns rows for review |
| POST `/curricula/imports` | `storeImport()` | Saves the reviewed PDF curriculum |

### What is `name('curricula.create')`?

It is a name for generating the URL. It is not a file or another controller method.

```blade
<a href="{{ route('curricula.create') }}">Manual entry</a>
```

Laravel finds the named route and puts its URL in the link. That link opens `/curricula/create` on this application.

## 3. What is `can:import-curricula` connected to?

In `routes/web.php`:

```php
middleware('can:import-curricula')
```

**Middleware** performs checks around a request. This middleware checks the permission named `import-curricula` before allowing the route's controller method to run.

The permission is defined in `app/Providers/AppServiceProvider.php`, inside `boot()`:

```php
Gate::define('import-curricula', fn ($user = null) =>
    app()->environment(['local', 'testing'])
);
```

A **Gate** is Laravel's way of answering a permission question. The current rule asks whether the application is running in the `local` or `testing` environment. That environment normally comes from `APP_ENV` configuration.

`import-curricula` is a permission name. There is no requirement for a file or method with that name.

This permission is checked once by the route group. The controller and Form Requests do not repeat it. Form Requests validate the submitted fields; services still verify private draft ownership and checklist rules.

The current environment check is temporary development access. It does not identify a department user or administrator. Real CAIS user permissions still need integration. The existence of scaffold middleware files such as `Authenticate.php` does not mean these curriculum routes already require a CAIS login.

### What does `throttle:curriculum-save` mean?

It limits repeated requests. The named limits are also defined in `AppServiceProvider.php`:

- `curriculum-save`: 30 save requests per minute per IP address, shared by both save routes.
- `curriculum-extract`: 5 extraction requests per minute per IP address.

## 4. Follow one page: opening manual entry

Open these files in this order:

1. `routes/web.php`
2. `app/Http/Controllers/Curriculum/CurriculumController.php`, method `create()`
3. `resources/views/index.blade.php`
4. `resources/views/curriculum/manual-entry.blade.php`

The sequence is:

```text
Browser asks for /curricula/create
    -> Route checks import-curricula permission
    -> CurriculumController::create() runs
    -> CurriculumPageFactory asks ProgramManifest for program/major choices
    -> The factory asks ManualDraftIdentity for a form identity token
    -> Laravel renders index.blade.php
    -> index includes manual-entry.blade.php
    -> Browser receives the completed HTML page
```

### Why do several methods return `view('index', ...)`?

`resources/views/index.blade.php` is the shared outer page. It contains the HTML document, CSS/JavaScript loading, and the feedback area.

The controller asks CurriculumPageFactory for page data. The factory chooses the content name. Conceptually, the resulting view call is:

```php
return view('index', [
    // Other page data is also passed here in the actual method.
    'screen' => 'curriculum.manual-entry',
]);
```

Inside `index.blade.php`:

```blade
@include($screen)
```

Laravel replaces that include with the selected content. Dots in a view name represent folders:

```text
curriculum.manual-entry
    -> resources/views/curriculum/manual-entry.blade.php
```

| Controller method | Shared wrapper | Included content |
| --- | --- | --- |
| `index()` on a normal page request | `index.blade.php` | `curriculum/explorer.blade.php` |
| `create()` | `index.blade.php` | `curriculum/manual-entry.blade.php` |
| `import()` | `index.blade.php` | `curriculum/import.blade.php` |

**`view('index')` loads a Blade file. It does not call the controller's `index()` method.**

If you see `View` as a PHP return type, it describes the kind of result a method returns. For example, `SearchableSelect::render(): View` returns the dropdown's Blade view.

## 5. How JavaScript starts

The shared layout contains:

```blade
@vite(['resources/css/app.css'])
<script type="module" src="{{ asset('js/app.js') }}"></script>
```

**Vite** serves and builds the Tailwind CSS. Laravel serves the JavaScript directly from `public/js/`; it no longer goes through Vite.

The entry file `public/js/app.js` reads the page marker on `<body>` and loads only the matching module:

```text
public/js/explorer.js -> initializes catalog interactions
public/js/entry.js    -> initializes manual/PDF entry interactions
```

The explorer page loads only `explorer.js`. Manual entry and PDF import load only `entry.js`. Each module also imports the small shared modules it needs. This is lazy loading: the browser downloads the relevant page behavior when needed.

The shared layout provides the public JS base URL in its `curriculum-js-base` meta tag. `app.js` resolves it against the browser page address, so public modules are requested from the Laravel application rather than Vite's development port.

With Laravel served from its `public` directory, `public/js/checklist.js` is requested as `/js/checklist.js` on the application. An application hosted under a subdirectory needs the appropriate asset prefix.

### What do `import` and `export` mean in JavaScript?

```js
import {blankRow, checklistSummary} from './checklist.js';
```

This lets one JavaScript file use functions from another. `export` makes a function available for that purpose. The `.js` extension is important for these browser modules.

This use of `import` is separate from uploading a curriculum PDF.

### Which JavaScript file does what?

| File in `public/js/` | Responsibility |
| --- | --- |
| `explorer.js` | Listens for catalog filters, tabs, pagination, history, and comparison actions |
| `catalog-state.js` | Calculates the selected filters/tab/page and builds their URL |
| `entry.js` | Handles program/major choices, adding/editing rows, PDF extraction, and saving |
| `checklist.js` | Creates empty row data and calculates subject/checklist unit totals |
| `prerequisites.js` | Builds earlier-semester choices and displays multiple prerequisite selections |
| `searchable-select.js` | Opens, searches, and handles the shared single-choice dropdowns |
| `http.js` | Sends requests and handles responses, feedback, and field errors |

## 6. What happens while you enter subjects?

`entry.js` keeps the current subjects in a JavaScript array called `rows`.

An **array** is a list. Each item is an **object** containing named values. A shortened example is:

```js
const rows = [
    {code: 'IT 101', title: 'Example subject', lecture_units: '2', laboratory_units: '1', units: '3'},
];
```

That example is only illustrating the data shape; actual saved rows have more required fields.

### Adding a row

1. You click Add subject or elective row.
2. `entry.js` calls `blankRow()` from `checklist.js`.
3. The row receives a local identity for prerequisite links.
4. JavaScript copies the HTML row template and fills its fields from the row data.

The row markup is in `resources/views/curriculum/partials/row-template.blade.php`. A **partial** is a smaller Blade file included in a larger page. A `<template>` holds markup that JavaScript can copy when needed.

### Calculating total units

1. You type lecture or laboratory units.
2. `entry.js` updates the row data using `updateRow()`.
3. For manual entry, `calculatedUnits()` adds lecture + laboratory units.
4. JavaScript updates the read-only total field and the summaries.

`checklistSummary()` adds checklist courses and elective slots. It lists elective options separately so choosing among alternatives does not count every alternative toward the curriculum total.

`checklist.js` calculates values in the browser. Saving happens through Laravel later. Laravel independently validates and recalculates manual totals before storing them.

### Choosing prerequisites

`prerequisites.js` looks at year level and semester to offer subjects from earlier placements in the same checklist. You can select several and add specific text such as instructor consent.

Local row identities keep the links stable when another row is removed. These identities are not CAIS subject IDs. Removed or ineligible selections remain visible for correction. Laravel validates the references again when saving.

### What is saved at this point?

Typing and adding rows changes browser memory. Saving a curriculum requires the Save action. Leaving or refreshing the page before saving loses unsaved edits.

## 7. Choosing a program and its major

Follow this sequence:

```text
Choose a program
    -> entry.js requests /curricula/majors?program=the-program-key
    -> CurriculumMajorsRequest validates the program before majors() runs
    -> ProgramManifest supplies its major/track choices
    -> Laravel returns JSON
    -> entry.js updates the Major / Track dropdown
```

**JSON** is a text format for sending named data between the server and browser. Laravel often returns HTML when you first open a page and JSON when JavaScript asks for data.

`ProgramManifest.php` reads `database/imports/clsu-programs.json`, the supplied college/department/program inventory. Its local keys do not yet identify official CAIS database rows.

The dropdown itself uses three pieces:

- `app/View/Components/SearchableSelect.php` prepares the options.
- `resources/views/components/searchable-select.blade.php` builds the HTML.
- `public/js/searchable-select.js` handles opening, searching and choosing.

The component's `$model` value names its field. It does not mean an Eloquent database model is being used there.

## 8. Saving a manually entered curriculum

This is the complete save sequence:

```text
Click Save curriculum
    -> entry.js collects rows, details and review confirmation
    -> http.js sends POST /curricula/manual
    -> Laravel checks CSRF, permission and request limits
    -> CurriculumEntryRequest validates the submitted details
    -> CurriculumEntryRequest creates a ChecklistSubmission DTO
    -> CurriculumController::storeManual() passes it to CurriculumEntryService
    -> ManualDraftIdentity verifies that the form belongs to this session
    -> CurriculumImportStore::saveManual() checks rows and saves the record
    -> Controller returns CurriculumResponse with success data and the saved curriculum URL
    -> entry.js opens that URL
    -> The explorer displays the saved checklist
```

### Why is there a Form Request?

`app/Http/Requests/Curriculum/CurriculumEntryRequest.php` checks submitted input before the controller method runs. For example, it checks program/major membership and requires review confirmation. The route Gate checks permission separately.

**Validation** checks whether data meets the rules. **Authorization** checks whether the action is allowed. A request can contain valid data and still lack permission.

### Why is there a storage service?

`app/Services/Curriculum/Import/CurriculumImportStore.php` performs the reusable saving work. It validates rows, recalculates manual totals and writes the record. `ChecklistPrerequisites.php` verifies subject references and builds the prerequisite display text.

The controller coordinates the request; the services contain the detailed work. The service validation remains useful outside a controller, but such callers must arrange authorization themselves; the route Gate protects HTTP requests only.

### Where does the saved data go today?

New manual and PDF-reviewed records currently go to:

```text
storage/app/curriculum-imports/records/{curriculum-id}.json
```

These files are persistent private storage. They remain after the browser closes. They are separate from the browser's unsaved `rows` array.

**Saving these records does not currently publish them into CAIS database tables.** Database publication remains development work. `CaisCatalogReader.php` is a prepared integration reader; the current single catalog does not call it.

Manual records have manual provenance. They do not pretend to have an uploaded PDF or extraction.

## 9. Uploading and saving a PDF

PDF entry has two separate actions: **extract for review**, then **save**.

### Extract for review

1. `import()` opens the PDF entry page.
2. You choose program/major details and a PDF, then submit extraction.
3. `entry.js` uses `FormData` to send the file to POST `/curricula/extract`. `FormData` is the browser's way to send form values and files together.
4. `CurriculumEntryRequest` validates the upload and details.
5. The request creates a `PdfExtraction` DTO. `extract()` passes it to `CurriculumEntryService`, which calls `CurriculumImportStore::preview()`.
6. The store calls `ProgramOfStudyExtractor.php`, which uses Smalot PDFParser to read the Program of Study.
7. The preview retains the PDF privately and uses a temporary session-bound draft.
8. Laravel returns extracted rows, page references and review notes as JSON.
9. JavaScript displays those rows for correction and review.

Extraction alone has not saved a curriculum record.

### Save the reviewed checklist

1. You correct rows and confirm review.
2. JavaScript sends POST `/curricula/imports` with the preview token and reviewed rows.
3. `CurriculumImportRequest` validates the review/token/rows and creates a `ChecklistSubmission`. `storeImport()` passes it to `CurriculumEntryService::saveImport()`, which calls `CurriculumImportStore::save()`.
4. The store verifies the preview/session, validates rows, retains the complete original PDF and extraction, and saves the reviewed record.
5. JavaScript opens the saved checklist.

Each distinct new upload starts an independent curriculum at version 1. An exact duplicate PDF for the same program is rejected. Retrying a completed save should return the original record rather than create another one.

PDF total units remain a reviewed source field. Automatic lecture + laboratory calculation is the manual-entry behavior.

## 10. Viewing, filtering, history and comparison

When opening `/`, `CurriculumController::index()` asks `CurriculumPageFactory::catalog()` for page data. The factory uses these services:

| Service | Job |
| --- | --- |
| `CatalogRepository` | Loads the current catalog: reviewed BSIT reference, labelled fictional revision, and saved private records |
| `CatalogExplorer` | Adds display information, applies filters and groups checklist data |
| `CatalogPage` | Validates URL choices and prepares the current page's data and pagination |
| `CatalogComparison` | Compares subject fields and builds subject history |

A **service** is a class for related work. These names describe different jobs; there is no special Laravel meaning attached to the word `Explorer`.

### Why can `index()` return two different kinds of response?

For an ordinary browser visit, it returns the complete page using `view('index', ...)`.

For a JavaScript request asking for JSON, it returns new catalog HTML and the validated filter state inside JSON. `explorer.js` replaces the catalog content and updates the URL.

```text
Change a catalog filter
    -> explorer.js receives the event
    -> catalog-state.js calculates the next filter choices and URL
    -> http.js sends GET with Accept: application/json
    -> index() validates the choices and prepares results
    -> Laravel renders the catalog fragment and returns it in JSON
    -> explorer.js displays the updated results
```

**State** means the current choices, such as program, keyword, selected tab and page number. `catalog-state.js` works out those choices; it does not save curriculum records.

Comparison examines actual fields, including titles, units, placement and prerequisites. It preserves spelling differences. Without a stable subject identity, a changed code can appear as a removal and addition. Similar titles do not automatically prove that two records are the same subject.

## 11. Understanding `fetch`, `async`, `await` and the response

**AJAX** means JavaScript asks the server for information without navigating the whole page. This project uses native `fetch()` for those requests.

```js
const data = await request(url, {method: 'POST', body});
```

This line, used in `entry.js`, calls our helper in `http.js`:

1. `request()` prepares headers and data, then uses `fetch()`.
2. It waits for the server response and reads its JSON.
3. It checks whether the request succeeded.
4. On success it returns the response's `data` value; on failure it throws an error for the caller to handle.

An `async` function returns a **Promise**, which represents a result that will arrive later. `await` waits for that result inside the function without freezing the browser. `Promise.all()` can wait for several independent operations together. Our `app.js` uses `await import(...)` to load just the module for the current screen.

A shortened success response looks like:

```json
{
  "success": true,
  "message": "Curriculum saved as version 1.",
  "data": {"id": "example-id", "redirect": "/?curriculum=example-id"},
  "errors": null
}
```

The helper returns the inner `data`. That is why `entry.js` can use `data.redirect` directly.

`try` runs work that may fail. `catch` handles its failure. Entry-page failures show feedback and keep entered rows available for correction or retry.

## 12. The different tokens and checks

These values have separate purposes:

| Value | Purpose |
| --- | --- |
| CSRF token | Helps Laravel reject state-changing requests that do not belong to the expected browser session |
| Manual form token | Identifies a manual form and binds it to its session; retries reuse its save identity |
| PDF preview token | Identifies the temporary extraction preview belonging to the session |
| Row UUID | Identifies a checklist row for prerequisite links; it is not a CAIS subject ID |

The layout supplies the CSRF token in a meta tag. `http.js` sends it with POST requests. The CSRF token does not grant import permission; the Gate performs that check separately.

### Common response codes

| Code | Meaning here |
| --- | --- |
| 200 | Request succeeded |
| 403 | Permission denied |
| 419 | CSRF/session verification failed; commonly an expired session |
| 422 | Validation failed; check the named fields |
| 429 | Too many requests for the configured limit |
| 500 | Unexpected server failure |

JavaScript makes the form convenient. Laravel remains responsible for deciding whether submitted data is allowed and valid.

## 13. How Laravel supplies the service objects

You will see controller parameters such as:

```php
public function create(Request $request, CurriculumPageFactory $pages): View
```

`Request` and `CurriculumPageFactory` are class types. Laravel supplies suitable objects when it calls the method. `$request` contains the incoming request; `$pages` builds the page data, including program choices and the form token.

This is called **dependency injection**: the method receives the objects it needs. You do not need to manually build the factory and all its dependencies in this controller.

`app(CurriculumImportStore::class)` is another way used in the project to ask Laravel for a service object.

PHP's `use App\Services\Curriculum\Reference\ProgramManifest;` lets the file refer to that class using its short name. It does not execute an import of a curriculum document.

## 14. Where the database and models fit

An **Eloquent model** represents database records and relationships. A controller can call a service that uses models to read or write a database.

The current curriculum saving service writes private JSON records, so it has not yet been replaced with curriculum Eloquent persistence. Existing CAIS tables and integration migrations provide a starting structure, but their existence does not mean the current Save buttons write to them.

The intended CAIS integration uses `tbl_subjects`, `tbl_curriculum`, program/major records and `curriculum_versions`. Remaining work includes mappings and publication of existing saved records. It must preserve historical subject IDs and schedules. See `MD/03_CAIS_Database_Map.md` and `MD/04_Module_TODO.md` for the current integration tasks.

## 15. The three new terms in the CAIS standard

### Factory: assembles a page

`app/Factories/Curriculum/CurriculumPageFactory.php` builds the data for a catalog, manual-entry or PDF-import page. For example, `manual()` gathers program choices and creates a session-bound form token. The controller then returns the shared `index` view with that data.

### DTO: carries related values together

DTO means **Data Transfer Object**. It does not save anything. `ChecklistSubmission` carries the form token, session owner, rows and curriculum details from the validated request to the service. Named readonly properties make it clearer which values the service receives.

```text
CurriculumEntryRequest validates the input
    -> creates ChecklistSubmission
    -> controller passes it to CurriculumEntryService
    -> service verifies identity and asks the store to save
```

`PdfExtraction` carries the uploaded PDF, metadata and owner. `CurriculumPageData` carries the Blade content name, page values and catalog state.

### API Resource: formats the JSON response

`app/Http/Resources/Curriculum/CurriculumResponse.php` produces the same response shape shown in section 11. The browser still receives `success`, `message`, `data` and `errors`. It does not need to know which PHP classes produced that result.

`CurriculumOperationFailed` carries safe error messages for failed extraction/saving. Laravel's exception handler turns them into Resource responses, so the controller does not repeat try/catch and JSON formatting for each action.

The implementation checklist and pending host role details are in [CAIS Standard Refactor](10_CAIS_Standard_Refactor.md).

## Files Used (Source of Truth)

Use this map when locating the code you want to study.

| Responsibility | Files |
| --- | --- |
| URL-to-method connections | `routes/web.php` |
| Request coordination and responses | `app/Http/Controllers/Curriculum/CurriculumController.php` |
| Page construction | `app/Factories/Curriculum/CurriculumPageFactory.php` |
| Structured data between layers | `app/Data/Curriculum/ChecklistSubmission.php`, `PdfExtraction.php`, `CurriculumPageData.php` |
| Entry workflow and form identity | `app/Services/Curriculum/Import/CurriculumEntryService.php`, `ManualDraftIdentity.php` |
| JSON response shape | `app/Http/Resources/Curriculum/CurriculumResponse.php`, `app/Exceptions/Handler.php` |
| Permission definition and request limits | `app/Providers/AppServiceProvider.php` |
| Entry/upload input checks | `app/Http/Requests/Curriculum/CurriculumEntryRequest.php`, `CurriculumImportRequest.php`, `CurriculumMajorsRequest.php` |
| Shared outer page and JS startup | `resources/views/index.blade.php`, `public/js/app.js` |
| Page content | `resources/views/curriculum/explorer.blade.php`, `manual-entry.blade.php`, `import.blade.php` |
| Row and prerequisite markup | `resources/views/curriculum/partials/row-template.blade.php`, `prerequisite-fields.blade.php` |
| Browser interactions and calculations | The modules listed in section 5 under `public/js/` |
| Program inventory | `app/Services/Curriculum/Reference/ProgramManifest.php`, `database/imports/clsu-programs.json` |
| Entry storage and prerequisite checks | `app/Services/Curriculum/Import/CurriculumImportStore.php`, `ChecklistPrerequisites.php` |
| PDF reading | `app/Services/Curriculum/Import/ProgramOfStudyExtractor.php` |
| Catalog preparation and comparison | `app/Services/Curriculum/Catalog/CatalogRepository.php`, `CatalogPage.php`, `CatalogExplorer.php`, `CatalogComparison.php` |
| Shared dropdown | `app/View/Components/SearchableSelect.php`, `resources/views/components/searchable-select.blade.php`, `public/js/searchable-select.js` |
| Styling | `resources/css/app.css` |
| Prepared CAIS reader | `app/Services/Curriculum/Catalog/CaisCatalogReader.php` |
| Behavior checks | `tests/Feature/NativeCurriculumTest.php`, `CurriculumManualEntryTest.php`, `CurriculumImportTest.php`, `tests/js/curriculum.test.js` |

## Conditions (If / Then): where to look first

- If a URL runs the wrong method:
  - Then check `routes/web.php`.
- If the wrong page content appears:
  - Then check the page factory's `screen` value and `index.blade.php`'s include.
- If an action is denied:
  - Then check the `import-curricula` Gate and the relevant authorization checks.
- If a button/dropdown does not respond:
  - Then check whether `app.js` and its public modules loaded, then the corresponding JavaScript handler.
- If displayed unit totals are wrong:
  - Then inspect `entry.js` and `checklist.js`; inspect `CurriculumImportStore` for saved manual totals.
- If a submitted value is rejected:
  - Then check the field error, Form Request and service validation.
- If PDF rows are extracted incorrectly:
  - Then inspect `ProgramOfStudyExtractor.php` and compare the preview with the source document.
- If a saved curriculum is missing from the catalog:
  - Then inspect `CurriculumImportStore`, the private record and `CatalogRepository`; do not assume it was published to CAIS.

## Sequences (Typical Flow): suggested review order

Study one sequence per sitting:

1. **Open a page:** route -> controller -> shared view -> included view.
2. **Edit one subject:** `entry.js` -> `checklist.js` -> updated field/summary.
3. **Load majors:** program selection -> JS request -> route -> `majors()` -> `ProgramManifest` -> updated dropdown.
4. **Save manual entry:** JS -> POST route -> permission/validation -> controller -> storage service -> saved record -> explorer.
5. **Import a PDF:** upload -> extraction preview -> row review -> save -> explorer.
6. **Filter the catalog:** browser state -> request -> server filtering/rendering -> updated HTML.

For each sequence, ask: **What triggered this? Which file receives it next? What comes back?**

You have understood the main structure when you can explain these five sentences:

1. A route selects a controller method for a request.
2. A controller coordinates the work and returns a response.
3. Services perform the detailed application work.
4. Blade builds the HTML; JavaScript handles interaction in the browser.
5. Current saves persist private JSON records; CAIS database publication is still pending.

## Related references

- `docs/curriculum-module.md`: agreed scope and current data sources.
- `MD/06_Manual_Curriculum_Entry.md`: manual units, prerequisites and saving rules.
- `MD/02_Curriculum_PDF_Import.md`: PDF extraction/review and source retention.
- `MD/08_Native_JavaScript_Refactor.md`: frontend architecture and request contract.
- `MD/04_Module_TODO.md`: remaining development work.

This guide documents the current code. It introduces no application behavior or schema changes. Verification for this documentation task consists of reading the referenced implementation and checking the listed paths; the application test suite was not rerun for a documentation-only change.
