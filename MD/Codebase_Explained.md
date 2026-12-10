# How the Curriculum Module Works

A beginner's guide to this codebase. It assumes you know some PHP and HTML, and nothing about Laravel or this
project. Every idea is explained in plain words first, then shown with a small piece of **real code from this repo**.

**How to read it**

- **Part 1** (sections 1–3): what the app does and the words it uses. Read this first.
- **Part 2** (sections 4–6): how a web app like this works, from a click in the browser to the reply. Read this second.
- **Parts 3–5** (sections 7–9): where the data lives, who may do what, and six walkthroughs that follow one action
  through the exact files.
- **Parts 6–8** (sections 10–17): tests, how to change things safely, and reference tables to look things up.

You do not need to memorize any of this. The trick is: **follow one action from start to end.** Every other action
reuses the same parts.

Related documents: feature rules are in `MD/19`, `MD/23`–`MD/26`, `MD/28`–`MD/32` (roles in `MD/31`, the module's own
login in `MD/32`). The database tables are drawn in
`docs/curriculum-erd.md`. What changed and when is in `MD/27_Cleanup_Plan.md`, not here.

---

# Part 1 — The big picture

## 1. What the app does

CLSU departments write **curricula**. A curriculum is the list of subjects a student takes in a program, year by year
and semester by semester (for example, "BS Information Technology, 2024").

This app lets a department:

1. **enter** a curriculum (type it in, or read it from a PDF),
2. **send it for review**,
3. **get it approved** (by OLOI, and then by CHED),
4. **download the official forms** as PDFs.

Five kinds of users (called **roles**) use it (split on Nov 25, 2026; details in `MD/31_Roles_and_Permissions.md`):

| Role | What they do here |
|---|---|
| **Department Chair** | Enters curricula for the programs assigned to them, edits them, submits them for review, downloads their PDFs (the Program of Study for CHED while Waiting for CHED; the Final Version and OAD Checklist once approved). |
| **OLOI Approver** | Reviews submitted curricula: approves them or sends them back ("returns" them) with remarks and a reason. Records CHED's decision, with the date CHED noted the contents, because CHED does not use the app. Sees every curriculum except drafts (Dec 10, 2026) and downloads every PDF. |
| **OLOI Viewer** | Sees every curriculum except drafts, its review history and change log. Downloads nothing and decides nothing. |
| **OAD Admin** (OAD = Office of Admissions) | Sees only curricula OLOI approved (Waiting for CHED, Approved; Dec 10, 2026). Enters the details printed on the PDFs (BOR Resolution No. from Waiting for CHED on, the OAD Checklist form code, and corrections to the CHED date), downloads every PDF. |
| **Super Admin** | Decides who has access (Manage access), fixes version numbers, resets reviews (deletes remarks, resets to Draft), deletes curricula, and can also do everything the OAD Admin and the OLOI Approver do. Never edits curriculum content. |

## 2. The life of a curriculum

Think of it like a paper you hand in to a teacher. You write a draft. You hand it in. The teacher either accepts it or
gives it back with comments. You fix it and hand it in again. Once it is accepted, it is filed, and nobody changes the
filed copy. If it needs changes later, you write a **new edition**; the old one stays in the file.

```text
 Chair types it in, or uploads a PDF
                │
                ▼
          ┌──────────┐   saved as a PROPOSAL (table: curriculum_proposals)
          │  draft   │◄──────────────────────────────┐
          └──────────┘                               │
                │ Chair clicks Submit                │ Chair fixes it and
                ▼                                    │ submits again
          ┌──────────┐   OLOI returns it       ┌──────────┐
          │submitted │──(remarks + reason:────►│ returned │
          └──────────┘   draft corrections or  └──────────┘
                │        CHED corrections)           ▲
                │ OLOI: "Approved by OLOI,           │ OLOI: "Return for corrections
                │  waiting for CHED"                 │  in accordance with CHED"
                ▼                                    │
          ┌───────────────┐                          │
          │ awaiting_ched │──────────────────────────┘
          └───────────────┘   still a proposal, locked
                │ OLOI records "Approved by CHED"
                │ (OLOI can also pick "Approved by OLOI and CHED" straight from submitted)
                ▼
          ┌──────────┐   becomes a PUBLICATION (table: curriculum_publications)
          │ approved │   gets the next VERSION number (V1, V2, …)
          └──────────┘   and is copied into the university's CAIS tables
                │        (tbl_curriculum, tbl_subjects, curriculum_versions)
                │
                │ Later, the Chair edits this approved curriculum
                ▼
   a NEW proposal in the same SERIES ──► draft → submitted → (awaiting_ched) → approved = V2
   (V1 stays untouched as history)
```

The words in the boxes (`draft`, `submitted`, …) are the **status** of the curriculum. The rules for moving between
them are in [28_Approval_Stages.md](28_Approval_Stages.md).

Two things that often confuse people:

- **Approved means usable (since Dec 6, 2026).** When OLOI records approval by OLOI and CHED, the version becomes
  usable in CAIS (`curriculum_versions.status = 1`). Earlier approved versions stay usable, so students already on them
  keep them; the catalog marks the highest `tbl_curriculum.id` with status 1 per program **and major** as the current
  one (since Dec 6, 2026; `Catalog/EffectiveCurricula`). CAIS picks each student's curriculum itself, from the year in
  the student's ID number (Dec 8, 2026; `docs/curriculum-erd.md`). Waiting for CHED is not usable, and Reset to Draft
  and Delete set the status back to 0.
- **Removing does not delete.** "Remove" fills in a `removed_at` date and hides the curriculum. The rows stay in the
  database, so nothing is lost.

## 3. The words this app uses

Most of the code is named after these words. Learn the first table; look up the second one when you meet a word.

**The essential ten**

| Word | In plain words | Where it lives |
|---|---|---|
| **Record** (curriculum record) | One curriculum with everything in it: program, name, year, status, subjects, outcomes… In PHP it is an array. Its ID looks like `manual-<long code>` or `import-<long code>`. | The `source_record` column of a row (see section 7); `Data/Curriculum/CurriculumRecord` is a typed version used by `AccessScope` and `Publisher::checkRevision` |
| **Proposal** | A record that is not approved yet (draft, submitted, returned or awaiting_ched). | table `curriculum_proposals`, class `Models/Cais/CurriculumProposal` |
| **Publication** | An approved, official version. Its content is never edited afterwards. | table `curriculum_publications`, class `Models/Cais/CurriculumPublication` |
| **Status** | Where the record is in its life: `draft`, `submitted`, `returned`, `awaiting_ched` or `approved`. | `Services/Curriculum/Approval/ApprovalStatus` (always use its constants, like `ApprovalStatus::DRAFT`; a test fails if you type `'draft'` by hand) |
| **Series** | All editions of the same curriculum (V1, V2, V3…). They share one `series_id`. | column `series_id` |
| **Version** | The edition number. Proposals have none; approval gives the next number. | column `version` |
| **Subject row** | One line of the curriculum: code, title, units, year, semester, prerequisites. | inside the record's `subjects` list |
| **Catalog** | The main page's list of curricula. It is **not a table**: it is built fresh on every visit from the saved records you may see. | `Services/Curriculum/Catalog/` |
| **Program** | A degree, like "BS Information Technology". Programs, colleges, departments and majors come from one supplied file, the **manifest**. | `database/imports/clsu-programs.json`, read by `Reference/ProgramManifest` |
| **AccessScope** | The one class that answers "may this person see / edit / download *this* curriculum?" | `Services/Curriculum/Access/AccessScope` |

**Everything else**

| Word | In plain words | Where it lives |
|---|---|---|
| **Official version** | A version that counts when numbering ("what is the latest?"): approved, or approved and later reset to draft by Admin (it keeps its number). | `ApprovalStatus::isOfficialVersion()`, `CurriculumPublication::officialVersions()` |
| **Return reason** | Why OLOI sent a curriculum back: `draft_corrections` or `ched_corrections`. | `ApprovalStatus::RETURN_REASONS` |
| **Active** | A version CAIS may use (`curriculum_versions.status = 1`). Set when OLOI records approval by OLOI and CHED (`ApprovalService`, since Dec 6, 2026); earlier versions stay active. Reset to Draft and Delete set it back to `0`. The current one is the newest active curriculum per program and major (`curriculum_versions.major_id`, `Catalog/EffectiveCurricula`). | table `curriculum_versions` |
| **Removed** | Hidden, but kept. To ask only for visible rows, add `->notRemoved()` to a query. | column `removed_at`; `Models/Cais/Concerns/CanBeRemoved` |
| **Subject row types** | Each row's `entry_type` is **Checklist course** (a normal subject), **Elective slot** (a placeholder like `ITELEC 4___`) or **Elective option** (one of the choices for a slot; does not count toward unit totals). | inside `subjects` |
| **Working draft** | A half-finished **new typed-in** entry form saved with **Save unfinished draft**, so the Chair can continue later. Not a proposal yet. (From a PDF import or a revision, the same button saves an unfinished *proposal* instead.) | table `curriculum_working_drafts`, class `Models/Curriculum/WorkingDraft` |
| **Mapping** | Which real CAIS program number (`course_id`) and major number (`major_id`) a manifest program belongs to. | `config/curriculum_publication.php`, `Reference/ProgramMappings` |
| **CAIS host tables** | The university system's own tables (`tbl_curriculum`, `tbl_subjects`, `tbl_course`, `tbl_major`). This app writes to them **only** when a curriculum is approved. | `Models/Cais/` |
| **Program of Study** | The CLSU-template PDF of the semester tables, in two versions: **For Submission to CHED** (the Contents Noted checklist, Waiting for CHED, with the Chair's semester comments in NOTE rows) and the **Final Version** (approved, with the date CHED noted the contents). | `Export/ProgramOfStudyPdf`, `Export/ProgramOfStudyVersion` |
| **OAD Checklist** | The Office of Admissions grade checklist PDF, based on the Final Version. | `Export/OadChecklistPdf` |
| **OAD details** | What prints on the PDFs besides the curriculum: the BOR Resolution No. and form code that Admin types in, and the date CHED noted the contents (OLOI enters it on final approval). One row per curriculum version, from Waiting for CHED on. | table `curriculum_oad_details`, class `Models/Cais/OadDetail` |
| **Semester comment** ("note" on the page) | The Chair's optional note on one semester, written in the editor's NOTE box (under the semester's Total units) while a curriculum is a Draft or returned; the curriculum page shows it read-only. See [30_Semester_Comments.md](30_Semester_Comments.md). | table `curriculum_semester_comments`, `Approval/SemesterComments` |
| **Change log** | The logsheet of a series: one line per change, with who and when. Never edited. See [29_Change_Log.md](29_Change_Log.md). | table `curriculum_change_log`, `Services/Curriculum/ChangeLog/` |

> **Careful with the word "checklist".** In most of the code it means *the list of subject rows*
> (`ChecklistRows`, `checklist-table.blade.php`). The one exception is the **OAD Checklist** PDF, whose classes all
> start with `Oad`.

---

# Part 2 — How a web app like this works

## 4. The journey of one click

### The restaurant picture

A web request is like ordering in a restaurant. Keep this picture in mind; the rest of this section fills it in.

| Restaurant | In this app | Folder |
|---|---|---|
| You order from the menu | The **browser** sends a **request**: an address (URL) plus a verb (`GET` = "show me", `POST`/`PUT` = "save this", `DELETE` = "remove this") | `public/js/`, Blade forms |
| The host looks up which table you belong to | The **route** says which controller method handles this URL | `routes/web.php` |
| The bouncer checks your ID | **Middleware** checks you are signed in, allowed in, and not sending too many requests | `app/Http/Middleware/`, `can:` and `throttle:` on routes |
| The waiter reads your order back | The **Form Request** checks the input is complete and sensible | `app/Http/Requests/Curriculum/` |
| The waiter passes the order on | The **controller** hands the work to the right service. It does not cook | `app/Http/Controllers/Curriculum/` |
| The kitchen cooks | The **service** does the real work: rules, saving, approving | `app/Services/Curriculum/` |
| The pantry | **Models** read and write database rows | `app/Models/` |
| Your plate arrives | The **reply**: a page (Blade), a redirect to another page, or JSON for JavaScript | `resources/views/`, `ModuleResponse` |

Now the same journey with real code, using one example: **a Chair saves a typed-in curriculum**.

### 4.1 The route: which code answers this URL

`routes/web.php` is the address book of the whole module. This line (inside some groups) says: *when someone sends
`POST /curricula/manual`, run `storeManual` on `EntryController`*:

```php
Route::post('/manual', [EntryController::class, 'storeManual'])->middleware('throttle:curriculum-save')->name('manual.store');
```

- `Route::post` = only for the "save" verb.
- `->middleware('throttle:curriculum-save')` = a check that runs first (here: at most 30 saves per minute per user).
- `->name('manual.store')` = a nickname, so other code can write `route('curricula.manual.store')` instead of the URL.

The **groups** around it add the shared parts once: the `/curricula` prefix, the `curricula.` nickname prefix, and the
door checks (signed in, allowed to use the module, allowed to create curricula).

### 4.2 Middleware: checks at the door

Middleware runs **before** the controller and can stop the request. This module uses:

- `CurriculumAuthenticated` — are you signed in? With the module's own login on (`CURRICULUM_OWN_LOGIN=true`,
  `MD/32`): if not, the login page (JSON calls: 401), and a deactivated account is signed out. With it off: 401,
  also on a local computer (the role-preview page was removed on Dec 9, 2026).
- `OwnLoginSession` — own login only: a session whose password was changed or reset elsewhere is signed out.
- `EnsurePasswordChanged` — own login only: someone still using a temporary password is sent to Change password.
- `OwnLoginOnly` — on the login, logout and password routes and the Super Admin's account tools: 404 while the own
  login is off.
- `can:…` — does your role have this permission? If not: **403 Forbidden**.
- `throttle:…` — too many requests in a minute? Then: **429 Too Many Requests**.
- Laravel's own: sessions (remembering who you are), the **CSRF check** (proves a form came from this site, not a
  stranger's page), and turning empty text boxes into `null`.

These door checks are **coarse**: they look at *who you are*, not at *which curriculum* you touch. The fine check
comes later, in the service (section 8).

### 4.3 The Form Request: is the input sensible?

A **Form Request** is a class whose only job is to check the input before the controller even starts. Its `rules()`
method lists the rules. One rule from `Http/Requests/Curriculum/EntryRequest.php`:

```php
'rows' => ['required', 'array', 'min:1', 'max:500'],
```

In words: "`rows` must be there, must be a list, with at least 1 and at most 500 subjects."

If a rule fails, Laravel stops and the controller never runs. When JavaScript sent the request, the reply is **422**
with a message per field, and the script shows each message next to its field. When a plain HTML form was posted,
Laravel sends the user back to the form with the messages.

Many Form Requests also have a helper like `submission()` that packs the checked input into a small typed object (a
**DTO**, see below), so the next layers don't have to dig through raw request data.

### 4.4 The controller: the waiter

The controller receives the request and **hands the work on**. It should be short. Here is the whole method from
`Http/Controllers/Curriculum/Chair/EntryController.php`:

```php
public function storeManual(EntryRequest $request, EntryService $entries): ModuleResponse|RedirectResponse
{
    $id = $entries->saveManual($request->submission(), $request->user(), $request->validated('workingDraftId'));

    return $this->savedDraft($request, $id);
}
```

Line by line:

- The parameters are filled in **by Laravel**. Because it asks for an `EntryRequest`, Laravel runs those rules first.
  Because it asks for an `EntryService`, Laravel builds one and passes it in. This is called **dependency injection**:
  "ask for what you need in the parameters, and Laravel hands it to you."
- `$entries->saveManual(...)` — the real work happens in the service. It returns the new curriculum's ID.
- `$this->savedDraft(...)` — the reply: open the saved curriculum, with the message "Draft proposal saved…".

Controllers are in folders by role: `SuperAdmin/`, `OadAdmin/`, `Oloi/` (both OLOI roles), `Chair/`, `Account/`
(signing in and your own password), and `Shared/` for actions several roles use. A file sits with the role whose job it
is, even when the Super Admin can use it too.

### 4.5 The service: the kitchen

**Services** are where the rules live: checking, saving, approving, publishing. They are plain PHP classes in
`app/Services/Curriculum/`, grouped by topic (`Import/`, `Approval/`, `Catalog/`…). Most do one job.

A service lists what it needs in its **constructor**, and Laravel hands those over (dependency injection again). From
`Draft/ProposalStore.php`, shortened:

```php
public function __construct(
    private readonly Publisher $publisher,
    private readonly AccessScope $accessScope,
    // … more helpers …
) {
}

/** Saves a newly entered or imported record as a draft proposal. */
public function stage(array $record, User $actor, bool $unfinished = false): string
{
    $plan = $this->publisher->plan($record, unfinished: $unfinished);   // 1. is the content valid?
    $id = $plan->record['id'];
    abort_unless($this->accessScope->canCreate($actor, $plan->record['program_id']), 403); // 2. may this user?

    return DB::connection(config('curriculum.connection'))->transaction(function () use (…) {   // 3. save
        // … if this exact form was already saved, return the same ID (no second copy) …
        $record['approval_status'] = ApprovalStatus::DRAFT;
        $proposal = CurriculumProposal::create([…, 'source_record' => $record]);
        $this->changeLog->add($proposal, $actor, ChangeLog::CREATE, […]);           // 4. write the log line
        return $id;
    });
}
```

Things to notice:

- **The order is always: check the content, check the person, then save.**
- `abort_unless($ok, 403)` stops everything with "Forbidden" unless `$ok` is true.
- A **transaction** means "save all of these changes together, or none of them". If the change-log line fails, the
  proposal is not saved either. You never end up half-saved.
- Saving the same form twice (a double click, a retry) returns the same ID instead of creating a copy. That property
  has a name: **idempotent**.

The service one level up, `Import/EntryService::saveManual`, wraps this in a `try`. If something unexpected breaks,
it turns the scary error into a friendly message ("could not be saved, try again") and writes a short note to
`storage/logs/laravel.log`: what failed and the type of error, never the document's contents
(`app/Exceptions/CurriculumOperationFailed.php`).

### 4.6 The model: one table, one class

A **model** is a PHP class for one database table. You use it to read and write rows without writing SQL. The whole of
`Models/Cais/CurriculumProposal.php`:

```php
class CurriculumProposal extends CaisModel
{
    use CanBeRemoved;
    use StoresRecordFieldsInColumns;

    protected $fillable = ['record_id', 'course_id', 'major_id', 'open_series_id', 'official_record_id', 'source_record'];

    protected $casts = ['source_record' => 'array', 'version' => 'integer'];

    /** Proposals still being worked on: not yet approved into an official version, and not removed. */
    public function scopeOpen($query)
    {
        return $query->whereNull('official_record_id')->notRemoved();
    }
}
```

- `extends CaisModel` — this table lives on the CAIS database connection (section 7).
- `use CanBeRemoved;` — borrows ready-made code (a **trait**). This one adds `->notRemoved()` to queries.
- `$fillable` — the columns you may fill with `create([...])`. Anything else is ignored (a safety net).
- `$casts` — `source_record` is stored as JSON text but you get a PHP array back; `version` comes back as a number.
- `scopeOpen` — a reusable filter. You call it as `CurriculumProposal::open()->get()` ("all open proposals").

Common ways to use a model:

```php
CurriculumProposal::where('record_id', $id)->first();   // one row, or null
CurriculumProposal::open()->get();                       // a list of rows
$proposal->record();                                      // the curriculum as an array (section 7)
CurriculumProposal::create([...]);                        // a new row
```

### 4.7 The reply

There are three kinds of reply:

1. **A page.** The controller returns `view('index', …)` (section 5).
2. **A redirect.** "Go to this other address now." After a form saves something, the app redirects to the curriculum
   (with code **303**), so pressing Reload does not save it twice.
3. **JSON**, when JavaScript asked. Every JSON reply has the same four fields, made by
   `Http/Resources/Curriculum/ModuleResponse.php`:

   ```json
   { "success": true, "message": "Draft proposal saved…", "data": { "id": "manual-…", "redirect": "http://…/?curriculum=manual-…&scope=all" }, "errors": null }
   ```

   On a problem: `success` is `false` and `errors` lists the messages per field.

The helper trait `Http/Controllers/Curriculum/RespondsAfterSaving.php` picks the right one for you: `saved()` replies
with JSON when JavaScript asked and with a redirect when a plain form was posted.

**Status codes you will see:** 200 OK · 303 "go there" (after a save) · 401 not signed in · 403 not allowed ·
404 not found · 409 conflict (for example, the curriculum was deleted meanwhile) · 419 the session expired (reload
the page) · 422 the input has problems · 429 too many requests · 500 a bug (look in `storage/logs/laravel.log`).

## 5. How a page is drawn

### Page factories and the one outer file

A screen needs data: lists, options, the record being shown. A **page factory** (`app/Factories/Curriculum/`)
gathers it and returns a small box called `PageData`: *which screen* plus *its values*. Then the controller hands
that to Blade. From `EntryController`:

```php
public function create(Request $request, PageFactory $pages): View
{
    return view('index', $pages->manual(hash('sha256', $request->session()->getId()))->viewData());
}
```

And `PageFactory::manual()` returns `new PageData('curriculum.shared.entry.manual', [ …college and program options… ])`.

**Every page uses the same outer file**, [index.blade.php](../resources/views/index.blade.php). It is the shell: the
`<head>`, the CSRF token, the messages, and the sidebar. In the middle it includes the actual screen:

```blade
@include ($screen)
```

The screen name uses dots for folders: `curriculum.shared.entry.manual` is the file
`resources/views/curriculum/shared/entry/manual.blade.php`. Screens are in folders by role, like the controllers.

### Blade in five minutes

Blade is HTML with a few extras. Everything inside `{{ }}` is printed **safely** (special characters are escaped, so
a curriculum name can never inject HTML).

```blade
<h2>{{ $programName }}</h2>                          {{-- print a value --}}
@if ($recordCount > 0) … @else … @endif               {{-- a condition --}}
@foreach ($curriculaPage as $item) … @endforeach      {{-- a loop --}}
@include ('curriculum.shared.catalog.checklist-table') {{-- paste another file here --}}
@can ('edit-curriculum', [$record]) … @endcan          {{-- show only if allowed --}}
<x-curriculum.status :status="$status" />             {{-- a reusable component --}}
```

**Components** are reusable pieces of HTML, like the status badge. `<x-curriculum.status>` is the file
`resources/views/components/curriculum/status.blade.php`. Generic ones are under `components/ui/` (form fields,
dialogs), module ones under `components/curriculum/`.

**Styles** are Tailwind CSS: small class names written right in the HTML (`mt-5` = margin on top, `text-sm` = small
text), plus the shared classes and colours in `resources/css/app.css`. After changing CSS, run `npm run build`.

### Sidebar

Most pages show the sidebar (`components/curriculum/workspace.blade.php`) as a fixed column from 1024 px wide, and as
a slide-in drawer behind the **Menu** button on narrower screens (`public/js/shared/sidebar.js`). The editor pages
(new curriculum, PDF import, unfinished drafts, revisions: screens `curriculum.shared.entry.manual` and
`curriculum.chair.entry.import`) use **focus mode**: the sidebar is a drawer at every width, so the form and its live
preview get the full width. `index.blade.php` switches it on by passing `focus` to the component.

## 6. How the browser part works (JavaScript)

Pages can be read without JavaScript, but filtering, comparing and entering curricula need it: filters that update
instantly, the step-by-step editor, live previews.

### One file decides which script a page needs

`index.blade.php` writes the page's kind on the `<body>` tag (`data-curriculum-page="entry"`, for example). Then
[public/js/app.js](../public/js/app.js) loads only the script that page needs:

```js
const screen = document.body.dataset.curriculumPage;
if (screen === "explorer") {
    const { initializeExplorer } = await import(`${moduleBase}/catalog/catalog-page.js`);
    initializeExplorer();
} else if (screen === "entry") {
    const { initializeEntry } = await import(`${moduleBase}/entry/entry-page.js`);
    initializeEntry();
} // … approval, programs, access …
```

| `data-curriculum-page` | Script |
|---|---|
| `explorer` | `catalog/catalog-page.js` (the main page) |
| `entry` | `entry/entry-page.js` (the editor) |
| `approval` | `approval/approval-page.js` |
| `access` | `access/access-page.js` |
| `static` | none (read-only pages such as the change log, the login page and Change password) |

The files are plain **ES modules**: one file `export`s a function, another `import`s it. There is no build step for
JavaScript and no framework (no jQuery, Alpine or Livewire). Small reusable helpers live in `public/js/shared/`.

### Talking to the server

Every request from JavaScript goes through one function, `request()` in `public/js/shared/http.js`. It adds the CSRF
token, sends the request, and:

- returns `data` when the reply says `success: true`;
- otherwise throws an error that carries the message and the per-field `errors`.

So a page script looks like this:

```js
try {
    const data = await request(saveForm.action, { method: 'POST', body });
    window.location.assign(data.redirect);          // go to the saved curriculum
} catch (error) {
    showErrors(form, error);                        // put the messages next to the fields
}
```

(This is the pattern, simplified; the real editor code is in `entry/entry-page.js`.)

### The main page updates without reloading

On the catalog, changing a filter does **not** reload the page:

1. `catalog/catalog-page.js` keeps the filters in a small object called `state` (college, program, page number…).
2. It asks the same address with those filters, as JSON.
3. The server builds the HTML as usual and sends it inside the JSON (`{ html, state }`).
4. The script swaps the old part of the page for the new HTML and puts the filters in the address bar, so Back and
   bookmarks work.

So the HTML is always made by Blade on the server. JavaScript only fetches it and swaps it in.

### The editor

`entry/entry-page.js` runs the editor and uses helpers next to it:

| Helper | What it does |
|---|---|
| `stepper.js` | Shows one step at a time (details, components, subjects, map, review); locks steps until a program is chosen; shows the Save / Back / Next bar's top line only while the bar floats over a long step |
| `checklist.js`, `course-code.js`, `prerequisites.js` | Subject rows, unit totals, course codes, prerequisites |
| `program-outcomes.js` | PEOs and program outcomes |
| `curriculum-map.js` | The curriculum map |
| `live-preview.js` | Sends the unsaved form to `POST /curricula/preview/components` and `/preview/map` after you stop typing, and shows how it will look. Nothing is saved |
| `unsaved-changes.js` | Warns before you leave with changes that are not saved |

---

# Part 3 — Where the data lives

## 7. The data

### Two databases

The app talks to **two database connections**:

| Connection | What is on it | Migrations folder |
|---|---|---|
| The module's own, **SQLite** (`database/curriculum-access.sqlite`; `curriculum_access.connection`) | Users (with the login fields, `MD/32`), roles and permissions, program assignments, working drafts | `database/migrations/` |
| **CAIS**, the university system, **MySQL** (database `admissions`; `curriculum.connection`) | Proposals, publications, OAD details, change log, semester comments, **and** the university's own tables (`tbl_curriculum`, `tbl_subjects`, `tbl_course`, `tbl_major`, `curriculum_versions`) | `database/migrations/cais/` |

Models on the CAIS connection extend `CaisModel`, which picks the right connection by itself.

### A curriculum is one row with a JSON document inside

A curriculum has a lot of nested parts (subjects, outcomes, the map, the approval history). Instead of spreading them
over many tables, each proposal or publication **row** keeps the whole curriculum as one JSON document in the
`source_record` column. A few important fields are also real columns, so the database can filter on them quickly:

```text
The same columns in curriculum_proposals and curriculum_publications (one row = one curriculum)
┌────────────┬──────────┬─────────┬───────────┬─────────────┬────────────┬──────────────────────────────────┐
│ record_id  │ status   │ version │ series_id │ program_key │ removed_at │ source_record (JSON)             │
├────────────┼──────────┼─────────┼───────────┼─────────────┼────────────┼──────────────────────────────────┤
│ manual-ab… │ approved │ 1       │ manual-ab…│ bachelor-o… │ null       │ {label, subjects:[…], outcomes…} │  ← a publication
│ manual-cd… │ draft    │ null    │ manual-ab…│ bachelor-o… │ null       │ {label, subjects:[…], …}         │  ← a proposal
└────────────┴──────────┴─────────┴───────────┴─────────────┴────────────┴──────────────────────────────────┘
```

The first row is the approved V1, in `curriculum_publications`. The second is a proposal for the next edition, in
`curriculum_proposals`: same series, not approved yet, so no version number.

**Always read a record with `->record()`**, never by reading `source_record` directly. `record()` returns the JSON
document *plus* the column values (status, version, program, series), which are the true ones:

```php
$record = $proposal->record();
$record['approval_status'];   // 'draft'
$record['subjects'];          // the list of subject rows
```

When you save, put those fields in the array as usual; the model moves them into their columns by itself
(`Models/Cais/Concerns/StoresRecordFieldsInColumns`). A new row without a status starts as `draft`; setting the status
to empty (`null`) is refused, so a curriculum always has one.

### Proposal, then publication

- A new curriculum is saved as a row in `curriculum_proposals` with status `draft`.
- Submitting, returning and so on change that row's status.
- **Final approval** (`Publication/Publisher::publish`) creates a row in `curriculum_publications` with the next
  version number, and copies the curriculum into the CAIS tables (`tbl_curriculum`, `tbl_subjects`,
  `curriculum_versions`). The proposal row stays and points to it (`official_record_id`).
- A publication's content (subjects, outcomes, map) is never edited. A change makes a new proposal in the same
  series. Only Admin tools touch a publication, and only its status, remarks, version number or removal.
- **One open proposal per series.** Proposals have a unique `open_series_id` column: it holds the series ID while the
  proposal is open and is emptied on approval or removal, so the database itself refuses a second open proposal in
  the same series.

### Files

Uploaded PDFs are kept privately in `storage/app/curriculum-imports/sources/`. They are needed later (to check the
source and for downloads), so **never delete them**. Logs are in `storage/logs/laravel.log`.

---

# Part 4 — Who may do what

## 8. Permissions

### Roles and permissions

A **role** is a bundle of **permissions** (named rights, like `curricula.approve`). Every name is listed in one file,
`Services/Curriculum/Access/Roles.php`:

```php
public const PERMISSIONS = [
    self::SUPER_ADMIN   => ['curricula.view-all', 'curricula.manage-access', 'curricula.manage-version', /* … */],
    self::OAD_ADMIN     => ['curricula.view-all', 'curricula.manage-oad-details', 'curricula.download'],
    self::OLOI_APPROVER => ['curricula.view-all', 'curricula.approve', 'curricula.return', 'curricula.download'],
    self::OLOI_VIEWER   => ['curricula.view-all'],
    self::CHAIR         => ['curricula.view-assigned', 'curricula.create', 'curricula.edit-draft', 'curricula.submit', 'curricula.download'],
];

/** Permissions that exist (and are checked) but no role gets by default; they are given to individual users. */
public const EXTRA_PERMISSIONS = ['curricula.view-approved', 'curricula.revise-approved'];
```

`curricula.view-all` means "every department", but **not every status** for every role: `Roles::VISIBLE_STATUSES`
limits the OAD Admin to Waiting for CHED and Approved, and the OLOI Approver and Viewer to everything but Draft
(Dec 10, 2026; `MD/31_Roles_and_Permissions.md`). `AccessScope::canView` applies it, and `visibleStatuses($user)` gives
the list to the status filters.

For example, a Chair can edit drafts but **not** approved curricula, unless that Chair is given the extra permission
`curricula.revise-approved` (extras go to individual users, not to a whole role; the Access page has no control for
them yet). After changing this file, run
`php artisan db:seed --class=CurriculumRoleSeeder` to update the database.

To check a permission, always use the same style:

```php
$user->can('curricula.approve')            // PHP
@can ('curricula.approve') … @endcan       // Blade
->middleware('can:curricula.approve')      // routes
```

(Never `hasPermissionTo()`: it crashes on a name that isn't in the database yet. A test enforces this, and also fails
on a misspelled permission name.)

### Two layers, each check once

1. **At the door (coarse):** the route checks the role or permission, for example `can:curricula.manage-access` on
   the Manage access pages (Super Admin). This answers "may this *kind* of user use this page at all?"
2. **On the record (fine):** "may *this* user act on *this* curriculum?" is answered **only** by
   `Services/Curriculum/Access/AccessScope.php`, called from inside the service. Don't copy these checks into
   controllers or Form Requests.

A real rule from `AccessScope`, in full:

```php
public function canEdit(?User $user, CurriculumRecord|array $record): bool
{
    $record = CurriculumRecord::from($record);
    if (! $this->canView($user, $record) || $user->hasAnyRole([Roles::OAD_ADMIN, Roles::SUPER_ADMIN])) {
        return false;                                  // can't see it, or an admin (admins never edit content)
    }
    if ($record->status === ApprovalStatus::APPROVED) {
        return $user->can('curricula.revise-approved'); // approved: only with the extra permission
    }
    $editable = in_array($record->status, [ApprovalStatus::DRAFT, ApprovalStatus::RETURNED], true);
    if ($editable && $this->ownsProposal($user, $record) && $user->can('curricula.revise-approved')) {
        return true;                                   // your own revision proposal
    }

    return $editable                                   // a draft or returned curriculum…
        && $user->can('curricula.edit-draft')          // …you may edit drafts…
        && $this->assigned($user, $this->program($record)); // …and it is one of your programs
}
```

**Which programs belong to a Chair?** `AccessScope::assigned()`. A department chair gets every program of their
department (read live from the manifest). Other chairs get the list an Admin gave them
(`curriculum_program_assignments`). Details: `MD/19_Department_Program_Relationships.md`.

**Policy and Gates** are Laravel's standard ways to ask "is this allowed?". Here they all just forward to
`AccessScope`, so there is still one rule:

- `App\Policies\CurriculumPolicy` (`view`, `edit`, `submit`, `download`, …), used like `$user->can('edit', $publication)`.
- The named Gates `edit-curriculum`, `submit-curriculum`, `download-curriculum`, … in `AppServiceProvider`, used in
  Blade like `@can('edit-curriculum', [$record])`.

---

# Part 5 — Walkthroughs

## 9. Six walkthroughs

Open the files in this order and read **only the method named**. For each step ask: *what comes in, and what goes
out?* Paths are relative to `app/` unless they start with `routes/`, `resources/` or `public/`.

Tip: in VS Code, **Ctrl+click** a class or method name to jump to it, and **Ctrl+P** to open a file by name.

### A. Open the catalog (the main page)

*In plain words:* load every curriculum you may see, apply the filters from the address bar, and draw the list (or the
one curriculum you opened).

1. `routes/web.php` — `GET /` → `CatalogController::index`.
2. `Http/Controllers/Curriculum/Shared/CatalogController::index` — asks the page factory; replies with a page, or with
   JSON (`html` + `state`) when the page's JavaScript is refreshing itself.
3. `Factories/Curriculum/PageFactory::catalog` → `CatalogPageFactory::make` — reads the filters from the URL
   (`Validation/CatalogQueryValidator` → `Data/Curriculum/CatalogPageQuery`).
4. `Services/Curriculum/Catalog/CatalogRepository::load` — loads the manifest and calls `SavedCurricula::addTo`.
5. `Catalog/SavedCurricula::addTo` — reads all proposals and publications (`Snapshots::all`), keeps only the ones this
   user may see (`AccessScope::viewChecker`), and turns them into catalog lines.
6. `Catalog/CatalogExplorer` — adds totals, applies the filters, groups subjects by year and semester.
7. `resources/views/curriculum/shared/catalog/index.blade.php` → `curricula.blade.php` (one curriculum, or the list:
   20 per page, `curriculaPage`), `subjects.blade.php` (12 subject lines per page), `comparison.blade.php`,
   `history.blade.php`. Both tabs share the URL's `page` number; `CatalogPageFactory::keepPageInRange` keeps it on a
   real page of the list on screen.
8. `public/js/catalog/catalog-page.js` — filters and tabs; asks the server for new HTML without reloading the page.

### B. Save a new curriculum (manual entry, or PDF import)

*In plain words:* the Chair fills in the editor; the server checks the input, checks the Chair may create curricula
for that program, and saves it as a **draft proposal**. Nothing goes to the CAIS tables yet.

**Manual entry**

1. `GET /curricula/create` → `Chair/EntryController::create` → `PageFactory::manual` → screen
   `curriculum/shared/entry/manual.blade.php`.
2. `public/js/entry/entry-page.js` — the editor (section 6). Submitting posts to `POST /curricula/manual`.
   - **Unsaved changes** (`entry/unsaved-changes.js`): any typed or changed field (not search/filter boxes) and any
     add/remove/move marks the form as changed. Then a link inside the app asks *Leave without saving?* (**Leave
     page** / **Cancel**), and closing the tab, reloading or Back shows the browser's own "Leave site?" dialog. A
     successful **Save unfinished draft** or submit clears the flag.
3. `Http/Requests/Curriculum/EntryRequest` — checks the input; `submission()` packs it into
   `Data/Curriculum/ChecklistSubmission`.
4. `Chair/EntryController::storeManual` → `Services/Curriculum/Import/EntryService::saveManual`.
5. `Import/ImportStore::saveManual` — checks the rows (`Validation/ChecklistRows`) and builds the record.
   `ManualDraftIdentity` makes sure a retried form does not create a second copy.
6. `Draft/ProposalStore::stage` — checks the Chair may create for this program (`AccessScope::canCreate`), then saves
   the record as a **draft proposal** in `curriculum_proposals` and writes a change-log line.
7. The browser is sent to `/?curriculum=<id>`.

**PDF import** is the same from step 3 on, with two steps before it:

1. `GET /curricula/import` → `EntryController::import` → screen `curriculum/chair/entry/import.blade.php`.
2. Uploading posts to `POST /curricula/extract` → `EntryController::extract` → `EntryService::extract` →
   `ImportStore::preview`. That checks the filename (`Validation/Filename`: it must name the chosen program and major;
   with **No major / track**, a filename that names one of the program's majors is refused), rejects duplicate PDFs, reads the PDF
   (`Import/ProgramOfStudyExtractor`) and keeps the PDF privately. The Chair corrects the rows, then saves with
   `POST /curricula/imports` → `EntryController::storeImport` → `EntryService::saveImport` → `ImportStore::save` →
   `ProposalStore::stage`.

The PDF reader is the hardest file in the project (a PDF is text placed at positions on a page, not a table). Leave it
for last. Five of its rules, from real checklists:

- A code whose number wraps to the next line (`SOCSCI` / `1110`) starts a new subject when it begins with two capitals.
  Lowercase letters after that are allowed, because scanned text layers print `SOCSCi` or `SOCSCl`.
- A subject prints only one total. A line with its own code and its own total starts a new subject when the subject
  above already has its total, whatever the code looks like (`Math Elective` / `3`). Without this, the line was joined
  to the subject above it (`MATH 3411 Math Elective 3`, Lec `3 3`, Lab `0 0`).
- A semester subtotal line never prints a subject code. A line with a code is a subject even when its title contains
  "Total" (`HM 3120` / `CBMEC 2100` Operations Management and Total Quality Management). Without this, the subject was
  dropped and its units were recorded as a second subtotal for that semester.
- Units in parentheses, such as `(3)`, are read as the number with a review note. They are usually non-credit units
  that the printed semester total leaves out, so the subtotal check accepts a total with or without them.
- A laboratory-only (or lecture-only) subject may print its empty unit cell as blank or a dash. That cell is read as
  `0` only when the other cell equals the printed total (Lec blank, Lab 3, Total 3 → Lec 0). If they do not add up,
  the cell stays blank for the Chair to fix. The source rows keep the printed cells.

The entry form warns "0 units entered" only when a subject's **total** is 0. A subject with 0 lecture units and some
laboratory units (or the reverse) is normal and gets no warning.

### C. Submit, then approve (or return)

*In plain words:* every button (Submit, Approve, Return) sends an **action** name to one address. One service checks
"is this move allowed from the current status, by this person?", changes the status, and remembers it in the history.

1. `resources/views/curriculum/shared/approval/partials/actions.blade.php` — the Submit button (Chair) and OLOI's
   decision buttons. Each is a form posting to `POST /curricula/{id}/approval` with an `action`: `submit`,
   `approve-oloi`, `approve`, `return-draft` or `return-ched`.
2. `Http/Requests/Curriculum/ApprovalRequest` — action, confirmation, remarks (required for both returns).
3. `Shared/ApprovalActionController::store` → `Services/Curriculum/Approval/ApprovalService::transition`. Inside one
   transaction it:
   - finds the record (`Catalog/Snapshots::find`) and locks it, so two people can't change it at the same moment;
   - checks the user may do this action (`AccessScope::canSubmit` for the Chair; the `curricula.approve` /
     `curricula.return` permissions for OLOI);
   - checks the move is allowed. OLOI's moves are a small table, `ApprovalService::DECISIONS`:

     ```php
     public const DECISIONS = [
         // action         => [allowed from,                                   goes to,          return reason]
         'approve-oloi'    => [[ApprovalStatus::SUBMITTED], ApprovalStatus::AWAITING_CHED, null],
         'approve'         => [[ApprovalStatus::SUBMITTED, ApprovalStatus::AWAITING_CHED], ApprovalStatus::APPROVED, null],
         'return-draft'    => [[ApprovalStatus::SUBMITTED], ApprovalStatus::RETURNED, ApprovalStatus::RETURN_DRAFT_CORRECTIONS],
         // … 'return-ched' …
     ];
     ```

   - writes the new status (and return reason) and adds a line to the record's `approval_history`;
   - adds a line to the change log, in the same transaction.
4. **Only on `approve`** (approved by OLOI and CHED): it gives the record the next version number and calls
   `Publication/Publisher::publish`. That checks the version numbering (`Publisher::checkRevision`) and creates the
   `tbl_curriculum`, `curriculum_versions` (status 0) and `tbl_subjects` rows, plus the `curriculum_publications` row.
   An older publication (already in CAIS) skips `publish()`; its `tbl_curriculum.approved_date` is stamped instead.
   Either way `approved_date` is today's date in the Philippines (`config('curriculum.timezone')`).
   Either way, `ApprovalService` then sets that curriculum's `curriculum_versions.status` to 1 in the same transaction.
5. Where OLOI finds submitted curricula: `GET /curricula/approvals` → `Oloi/ApprovalQueueController::index` →
   `Approval/ApprovalListService::listing` → `curriculum/oloi/approval/index.blade.php`. Chairs follow theirs at
   `/curricula/approval-status` (`Chair/ApprovalStatusController`).

### D. Edit an approved curriculum (makes the next version)

*In plain words:* editing an approved curriculum never changes it. It makes a **new proposal in the same series**,
which goes through approval and becomes the next version.

*Who may:* a Chair edits draft or returned curricula of their programs. Editing an **approved** one needs the extra
permission `curricula.revise-approved` (`AccessScope::canEdit`), which no role has by default and the Access page cannot
give yet (section 8). So today nobody starts a V2 unless that permission is given to a user by hand.

1. `GET /curricula/{id}/edit` → `Shared/RevisionController::edit` → `Revision/RevisionService::editingRecord`. If the
   series already has an open proposal, you are sent to that one instead (one open proposal per series).
2. The same editor opens (`PageFactory::revision`), but the form posts to `POST /curricula/{id}/revisions`.
3. `Http/Requests/Curriculum/RevisionRequest` → `RevisionController::revise` → `RevisionService::save`. It locks the
   row and checks `AccessScope::canEdit`. From an approved version, it refuses if the series already has an open
   proposal or a newer approved version, then stores a **new proposal** (`revision_of` = the approved one). The same
   method also saves corrections to a draft or returned proposal: it updates **that row**, and refuses a save from an
   out-of-date window (`expectedRevision`, the proposal's `edit_count`). A returned curriculum needs a content change
   before it can be submitted again; a save that only changes semester notes does not count.
4. From here it is walkthrough C again. Approval gives it the next version (V2, V3…).

### E. Download the PDFs (and enter OAD details)

*In plain words:* the server fills a Blade template with the curriculum, turns that HTML into a PDF (with the Dompdf
library), and sends the file.

1. The buttons are in `resources/views/curriculum/shared/catalog/curricula.blade.php`. They only show when
   `@can('download-curriculum', …)` allows it (approved, not a proposal, user has `curricula.download`: Super Admin,
   OAD Admin, OLOI Approver, or the program's Chair), or, for the version sent to CHED,
   `@can('download-ched-submission', …)` (Waiting for CHED; the same users). The OLOI Viewer downloads nothing.
2. **Program of Study:** two versions from one layout (`Export/ProgramOfStudyVersion`):
   - Final Version: `GET /curricula/{id}/download` → `Shared/CatalogController::downloadProgramOfStudy`;
   - For Submission to CHED: `GET /curricula/{id}/download/ched-submission` → `CatalogController::downloadChedSubmission`;
   - both → `Services/Curriculum/Export/ProgramOfStudyPdf::make` → view `catalog/program-of-study-pdf.blade.php`
     (one `program-of-study-table.blade.php` per semester, with its NOTE row); letterhead, Libre Franklin font and
     footer (form code, Page X of Y) by `Export/ProgramOfStudyPageFrame`.
3. **OAD Checklist:** `GET /curricula/{id}/download/oad-checklist` → `CatalogController::downloadOadChecklist` →
   `Export/OadChecklistPdf::make`:
   - `Export/OadChecklistRows::build` turns the subjects into year/semester tables and totals (NSTP prints as `[3]`
     and is left out of the totals);
   - view `catalog/oad-checklist-pdf.blade.php`;
   - `Export/OadPageFrame` draws the footer on every page and the Name / Prepared by block on page 1.
4. All PDFs share `Export/PdfSupport` (find the record, check access with the right Gate, set up Dompdf, build the
   filename).
5. **OAD details (OAD Admin):** the form `catalog/partials/oad-details.blade.php` → `PUT /curricula/{id}/oad-details` →
   `OadAdmin/OadDetailsController::update` → `Publication/OadDetailsService::save` → `curriculum_oad_details`.
   Open while Waiting for CHED (the BOR number prints on the version for CHED) and on approved versions.
6. **The CHED date (OLOI):** the final approval (`ApprovalService::transition`, action `approve`) saves the date CHED
   noted the contents in `curriculum_oad_details.ched_noted_on`; the Final Version prints it.

Full rules: `MD/23_Approved_PDF_Downloads.md`.

### F. Sign in (the module's own login)

*In plain words:* with `CURRICULUM_OWN_LOGIN=true`, people sign in with an email and a password from the Super Admin,
and someone with a temporary password must choose their own first. With the switch off, these routes answer 404 and
the CAIS session decides who is signed in.

1. `routes/web.php` — the `OwnLoginOnly` group: `GET /login` → `Account/LoginController::create` → screen
   `curriculum/shared/account/login.blade.php` (a page without the sidebar).
2. `POST /login` → `Http/Requests/Curriculum/LoginRequest` (5 tries a minute per email and address, limiter
   `curriculum-login`) → `LoginRequest::authenticate`: `User::findByEmail` (ignores capitals), then the password. A
   wrong email and a wrong password get the same message; "deactivated" shows only after a correct password.
3. `LoginController::store` signs in, starts a fresh session, writes a line with `Services/Curriculum/Access/AuthLog`
   (`storage/logs/auth-YYYY-MM-DD.log`, never a password) and opens the page the person wanted.
4. On every module page after that, three door checks run before `can:access-curricula` (section 4.2):
   `CurriculumAuthenticated` (signs out a deactivated account), `OwnLoginSession` (ends a session whose password was
   changed elsewhere) and `EnsurePasswordChanged` (a temporary password → `/account/password`).
5. Change password: `PUT /account/password` → `Account/PasswordController::update` →
   `Access/AccountManager::changeOwnPassword`.
6. The Super Admin's account tools on Manage access: `POST /curricula/access/users`,
   `PUT /curricula/access/{user}/password` and `PUT /curricula/access/{user}/status` → `SuperAdmin/AccountController`
   → `AccountManager::create`, `resetPassword`, `setActive`. Roles stay with `SuperAdmin/AccessController` →
   `Access/AccessManager`.

Full rules: `MD/32_Login_and_Accounts.md`.

---

# Part 6 — Tests

## 10. Tests: how the code checks itself

A **test** is a small program that uses the app and checks the result. If someone breaks a rule later, a test fails
and tells them before users notice.

**Run them** (do this after every change):

```powershell
& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact   # PHP tests
npm test                                                                      # JavaScript tests
```

(The plain `php` command on this computer is PHP 8.3, which this project refuses. Use the Herd PHP 8.4 path above.)

**Where they are**

| Folder | What kind |
|---|---|
| `tests/Feature/` | Whole requests: "post this form as this user, then check the reply and the database" |
| `tests/Unit/` | One class on its own, or rules about the code itself (for example, no hand-typed statuses) |
| `tests/js/` | The JavaScript helpers, run with Node |
| `tests/Fixtures/` | Shared fake data (fictional curricula) |
| `tests/Concerns/` | Shared test helpers (`OwnLogin` switches the module's own login on for one test) |

**Tests never touch the real database.** `tests/TestCase.php` points every real connection at a file that does not
exist (so a test that forgets the copy fails loudly), builds an empty, in-memory copy of the tables for every single
test, switches the module's own login off (login tests switch it on with `Tests\Concerns\OwnLogin`), and signs in as a
Chair who is assigned every program. A test adds only the rows it needs.

**Reading a real test** (`tests/Feature/CurriculumRateLimitTest.php`):

```php
public function test_pdf_extract_limit_is_counted_per_user_not_per_ip(): void
{
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->postJson('/curricula/extract', [])->assertUnprocessable();   // 5 tries: input is invalid (422)
    }
    $this->postJson('/curricula/extract', [])->assertStatus(429);           // the 6th: too many (429)

    // Same IP (every test request comes from 127.0.0.1), different Chair: not blocked.
    $this->actingAs($this->secondChair());
    $this->postJson('/curricula/extract', [])->assertUnprocessable();
}
```

Every test has the same three parts: **set up** (sign in, add rows), **act** (send a request or call a method),
**check** (`assert…`). The name says what should be true, as a sentence.

**A JavaScript test** (`tests/js/stepper.test.js`) checks one function with plain values:

```js
test('the bottom bar floats only while its own place is below the screen', () => {
    assert.equal(barFloats(1400, 900), true, 'long step: the bar floats over the content');
    assert.equal(barFloats(652, 900), false, 'short step: the bar sits under the content');
});
```

**The habit this project follows: write the test first.** Write a test for the new behaviour, run it, and watch it
**fail** (that proves it really tests the change). Then change the code until it passes, then run the whole suite.

---

# Part 7 — Changing things

## 11. Making a change safely

1. **Find the starting point.** Use the table in section 12, or open the page, find the request in the browser's
   **Network** tab (F12), and look up its URL in `routes/web.php`.
2. **Follow the path** route → controller → service, like the walkthroughs.
3. **Write or update a test** for what should change, and watch it fail.
4. **Make the change** in the right layer: input rules in the Form Request, "who may" in `AccessScope`, business rules
   in the service, looks in Blade/CSS.
5. **Run all tests** (section 10). If you changed CSS, run `npm run build`.
6. **Update the docs** that describe the behaviour (`MD/…`, `docs/…`, this guide).

Rules of the project (from `CLAUDE.md` and `MD/guidelines/`):

- Never run `php artisan cache:clear` without asking: the cache holds PDF import previews.
- Never run `migrate:fresh` or any migration on the real database without asking.
- Record-level permission checks go in `AccessScope` only.
- JavaScript is plain ES modules in `public/js/`. No Livewire, Alpine.js or jQuery.
- PHP style is PSR-12 (`vendor/bin/pint` formats it).

## 12. Where to change common things

| Task | Start here |
|---|---|
| Subject table on the catalog page | `resources/views/curriculum/shared/catalog/checklist-table.blade.php` |
| Catalog filters | `Data/Curriculum/CatalogPageQuery`, `Validation/CatalogQueryValidator`, `Catalog/CatalogExplorer`, `public/js/catalog/catalog-state.js` |
| Editor behaviour | `public/js/entry/entry-page.js` (and the helpers next to it) |
| Editor steps and the Save / Back / Next bar | `public/js/entry/stepper.js`, `entry/partials/stepper-nav.blade.php`, `stepper-footer.blade.php` |
| Effective year box and save rule | `Validation/EffectiveYear`, `entry/partials/effective-year.blade.php`, `public/js/entry/effective-year.js` |
| Course code, units, row rules | `Validation/ChecklistRows`, `ChecklistUnits`, `CourseIdentity`, plus the matching `public/js/entry/` helper (`course-code.js`, `checklist.js`) |
| PEOs and outcomes | `Validation/ProgramOutcomes`, `public/js/entry/program-outcomes.js`, `MD/24_Program_Outcomes.md` |
| Live preview beside the editors | `Import/EntryPreview`, `Shared/EntryPreviewController`, `public/js/entry/live-preview.js`, `MD/24_Program_Outcomes.md` ("Live preview") |
| Curriculum map | `Validation/CurriculumMap`, `public/js/entry/curriculum-map.js`, `MD/25_Curriculum_Map.md` |
| Approval rules | `Approval/ApprovalService`, `Http/Requests/Curriculum/ApprovalRequest` |
| Approval and status lists | `Approval/ApprovalListService`, `resources/views/curriculum/shared/approval/index.blade.php` |
| Who may see or change a curriculum | `Access/AccessScope` (rules), `Access/Roles` (permissions) |
| PDF reading | `Import/ProgramOfStudyExtractor`, then `ImportStore::preview` |
| Program of Study PDF | `Export/ProgramOfStudyPdf`, `Export/ProgramOfStudyPageFrame`, `catalog/program-of-study-pdf.blade.php`, `catalog/program-of-study-table.blade.php` |
| OAD Checklist PDF | `Export/OadChecklistPdf`, `Export/OadChecklistRows`, `Export/OadPageFrame`, `catalog/oad-checklist-pdf.blade.php` |
| Admin tools on a curriculum | The "Admin tools" panel in `catalog/curricula.blade.php`, which includes `catalog/partials/oad-details.blade.php`, `version-controls.blade.php`, `remove-button.blade.php` |
| Layout and navigation | `resources/views/components/curriculum/workspace.blade.php` |
| Colours and shared styles | `resources/css/app.css` (see `docs/design-reference.md`) |
| A success message after saving | `Http/Controllers/Curriculum/RespondsAfterSaving` (messages are flashed as `curriculum-success`) |

## 13. When something breaks

| Problem | Start here | Then look at |
|---|---|---|
| A URL gives 404 or 403 | `routes/web.php` | The route's `can:` guard, then `AccessScope` |
| The page shows the wrong content | The page factory method | `$screen` and that Blade view |
| A button does nothing | Browser console and Network tab (F12) | `public/js/app.js`, then the page's script |
| "The page scripts could not be loaded" | The failed request in the Network tab | `index.blade.php` (`curriculum-js-base`), `View/Components/Curriculum/Scripts` |
| "The request could not be completed" | `storage/logs/laravel.log` (newest entry at the bottom) | The service named in the error |
| "Your session expired" (419) | Reload the page | The CSRF token in `index.blade.php` |
| Every page sends you to Change password | Expected while you have a temporary password | `EnsurePasswordChanged`, `users.must_change_password` |
| Signed out on your next click | Your password was changed or reset elsewhere, or the account was deactivated | `OwnLoginSession`, `CurriculumAuthenticated`, `storage/logs/auth-*.log` |
| Wrong program or major choices | `Reference/ProgramManifest` (`entryOptions`) | `database/imports/clsu-programs.json`; the editor loads majors from `GET /curricula/majors` |
| PDF filename rejected | `Validation/Filename` | The selected program and major (with No major / track, a filename naming a major is refused) |
| PDF rows wrong | `Import/ProgramOfStudyExtractor` | The PDF's real layout |
| Save fails | The error in the reply, then the log | `EntryService` → `ImportStore` → `ProposalStore` |
| Approval fails | The validation message | `ApprovalService::transition`, then `Publisher` |
| A removed curriculum is still in MySQL | That is expected | `removed_at` and `curriculum_versions.status` (section 2) |

A habit that always works: find the exact request in the browser's Network tab → find its URL in `routes/web.php` →
follow the controller method into the service → read the error.

---

# Part 8 — Reference

## 14. Folder map

```text
app/
  Console/Commands/          PlanProgramImport, PruneCurriculumImportDrafts, MakeCurriculumSuperAdmin,
                             SetCurriculumPassword, MakeCurriculumTestAccounts
  Data/Curriculum/           DTOs: small typed boxes that carry values between classes (CurriculumRecord, ChecklistSubmission, PageData, …)
  Factories/Curriculum/      Page factories: gather everything a screen needs
  Http/
    Controllers/Curriculum/  SuperAdmin/, OadAdmin/, Oloi/, Chair/ = one role's work; Shared/ = used by several roles;
                             Account/ = signing in and your own password
    Middleware/              Door checks (CurriculumAuthenticated, OwnLoginSession, EnsurePasswordChanged, OwnLoginOnly)
    Requests/Curriculum/     Form Requests: input rules only
    Resources/Curriculum/    ModuleResponse: the JSON reply shape
  Models/
    Cais/                    Tables on the CAIS connection (tbl_* host tables, proposals, publications, OAD details, change log)
    Curriculum/              The module's own tables (assignments, working drafts)
  Policies/                  CurriculumPolicy: forwards to AccessScope
  Providers/                 Start-up settings: Gates, rate limits, pagination (AppServiceProvider); Policy registration (AuthServiceProvider)
  Services/Curriculum/
    Access/                  Roles, AccessScope (all record-level permission rules), AccessManager (roles),
                             AccountManager (accounts of the own login), AuthLog (sign-in records)
    Approval/                Submit/approve/return, statuses, remarks, review resets, the approval lists, semester comments
    Catalog/                 Loading, filtering and comparing curricula for the main page
    ChangeLog/               The change log: writing a line, the edit summary, the page/PDF data
    Draft/                   Proposals (ProposalStore) and unfinished working drafts
    Export/                  The PDFs (Program of Study, OAD Checklist, change log)
    Import/                  Manual entry, PDF import, live preview
    Publication/             Writing an approved curriculum into the CAIS tables (Publisher); OAD details
    Reference/               Programs, majors, mappings
    Revision/                Editing approved curricula, version numbers, removal
    Validation/              Shared content rules (rows, units, prerequisites, outcomes, curriculum map, IDs)
  View/Components/           Classes behind some Blade components (Curriculum/Scripts, Ui/Forms/SearchableSelect)
config/curriculum*.php       Module settings (section 15)
database/
  imports/                   The program manifest and BSIT reference data used by tests
  migrations/                The module's own tables
  migrations/cais/           Tables on the CAIS connection
  seeders/                   CurriculumRoleSeeder (roles and permissions), local reference data
public/js/                   Browser code, by screen: catalog/, entry/, approval/, programs/, access/, shared/
public/fonts/, public/images/  PDF fonts and the CLSU letterhead and seal
resources/css/app.css        Styles (Tailwind plus shared classes and colours)
resources/views/
  index.blade.php            The page shell every screen uses
  curriculum/{chair,oloi,shared,super-admin}/   Screens, grouped like the controllers
  components/                Blade components: curriculum/ (<x-curriculum.status>, …) and ui/{forms,notifications}/
  vendor/pagination/         This app's pagination templates (numbered, previous-next)
routes/web.php               Every URL of the module
tests/                       Feature/, Unit/, js/, Fixtures/ (section 10)
```

## 15. Settings, rate limits, migrations, commands

**Settings** (`config/`; the values come from the `.env` file):

| File | What it controls |
|---|---|
| `curriculum.php` | The CAIS database connection, `temporary_removal_enabled` (the Remove button), and `timezone` (`Asia/Manila`, fixed, not from `.env`): what "today" is and how times are shown. Times are still saved in UTC (`config/app.php`) |
| `curriculum_access.php` | Which connection holds users, roles and assignments, and the module's own login switch |
| `curriculum_imports.php` | PDF limits (150 pages, 2,048 KB) |
| `curriculum_publication.php` | `enabled` (may approval write to the CAIS tables?) and the college and program → `course_id`/`major_id` mappings (all 9 colleges and 54 programs since Dec 9, 2026; saving, importing and approving need them) |
| `curriculum_reference.php` | Local reference data rules (temporary values, not confirmed CAIS meanings) |

After changing `.env`, a cached config can still hold old values. **Never run `php artisan cache:clear`** without
asking: the cache holds PDF import previews.

**Signing in on your own computer.** The same as on a server: with the module's own login on
(`CURRICULUM_OWN_LOGIN=true`, MD/32), guests go to `/login`. The old local role switcher (`/local/roles`) was removed
on Dec 9, 2026; test accounts come from `curriculum:make-test-accounts` (MD/32). The accounts live in their own
database (`curriculum_access`, MD/32 "Where accounts are stored").

**Rate limits:** PDF extraction 5 per minute, saves 30 per minute, live preview 120 per minute (all in
`AppServiceProvider`, counted per signed-in user, with the IP only as a fallback, because many Chairs share one campus
IP); PDF downloads 20 per minute (`throttle:20,1` on the routes, also per user); the login form 5 per minute per email
and address (`curriculum-login`, MD/32).

**Migrations** are versioned changes to the database structure (new tables, new columns). `database/migrations/`
holds the module's own tables; `database/migrations/cais/` holds the CAIS ones, run with
`php artisan migrate --database=cais_migrations --path=database/migrations/cais`. **Ask before running any migration
on the real database.**

**Commands:** `PlanProgramImport` (preview program mapping work), `PruneCurriculumImportDrafts` (delete expired PDF
previews; never touches saved curricula), `curriculum:make-super-admin <email>` (the first Super Admin, MD/31),
`curriculum:set-password <email>` (a temporary password for the module's own login, asked without echo, MD/32),
`curriculum:make-test-accounts` (the test accounts on a developer's computer only, MD/32).

## 16. Not finished yet (CAIS integration)

This module will be merged into the university's CAIS system. These parts still wait for decisions from CAIS:

| Decision | Files | Still needs confirmation |
|---|---|---|
| Signed-in user | `CurriculumAuthenticated`, `Models/User`, `config/auth.php` | How CAIS supplies the logged-in user (until then, the module's own login can stand in: `MD/32`) |
| Roles and permissions | `AppServiceProvider`, `AccessScope`, `CurriculumPolicy`, `Roles`, `config/curriculum_access.php` | The real CAIS role/permission names |
| Database connections | `config/database.php`, `config/curriculum.php` | The target connections and schema |
| College/program/major IDs | `config/curriculum_publication.php`, `ProgramMappings` | Filled in on Dec 9, 2026 from the module's `admissions` copy (MD/27); check them against the real CAIS database before going live |
| Stored PDFs | `ImportStore`, `config/filesystems.php` | Where PDFs live and how long they are kept |
| What CAIS reads after approval | `Publisher`, `Models/Cais/`, `database/migrations/cais/` | The host's scheduling/checklist queries; old subject IDs must never be reused |
| Host layout | `index.blade.php`, the workspace component, `View/Components/Curriculum/Scripts` | The mount path and shared layout |

Also open: a restore screen for removed curricula, and whether some
roles need the Bootstrap design (the CAIS standard mentions it; this module uses Tailwind).

## 17. Cheat sheet: Laravel, PHP and JavaScript words

**Laravel**

| Term | In plain words |
|---|---|
| Route | Connects a URL + verb to a controller method (`routes/web.php`) |
| Middleware | A check that runs before the controller and can stop the request |
| Form Request | A class that only checks the input (`rules()`) |
| Controller | Receives the request and hands the work on |
| Service | A class that does one job (save, approve, publish…) |
| Page factory | Gathers the data a screen needs |
| DTO | A small typed box that carries values between classes |
| Model (Eloquent) | A PHP class for one database table |
| Migration | A versioned change to the database structure |
| Seeder | Code that fills in starting data (for example roles) |
| Gate / Policy | Laravel's "is this allowed?" checks; here they all forward to `AccessScope` |
| Dependency injection | Ask for a class in a constructor or method parameter, and Laravel creates it and hands it to you |
| Service provider | Code that runs at start-up to set things up (`AppServiceProvider`) |
| Transaction | Several database changes saved together, or not at all |
| Idempotent | Repeating the same request does not create a second copy |
| CSRF token | A hidden value that proves a form came from this site |
| Flash message | A message stored for exactly one next page ("Draft saved") |
| `config('x.y')` | Read a setting from `config/x.php` |
| `route('name')` | Build the URL of a named route |
| `abort(403)` / `abort_unless($ok, 403)` | Stop with that HTTP status |

**Reading PHP**

| Syntax | Meaning |
|---|---|
| `$object->method()` | Call a method on an object |
| `ClassName::method()` | Call a class-level method (Eloquent queries often start this way) |
| `self::NAME`, `ClassName::NAME` | A constant: a fixed value defined in the class |
| `use App\…\X;` | Lets this file write `X` instead of the full name |
| `use SomeTrait;` (inside a class) | Copies in ready-made methods from a trait |
| `?string` | A string or `null` |
| `int\|array` | One of these types |
| `$a ?? $b` | `$a` if it is set and not null, otherwise `$b` |
| `$a ?: $b` | `$a` unless it is "empty-like" (`null`, `''`, `0`, `'0'`, `false` or `[]`), otherwise `$b` |
| `$user?->name` | `null` instead of an error if `$user` is null |
| `fn ($x) => $x * 2` | A short function (arrow function) |
| `[...$array, 'key' => 1]` | A new array with `$array`'s values plus one more |
| `private readonly X $x` in a constructor | Declares and fills a property in one go; it can't be changed afterwards |
| `match ($x) { 'a' => 1, default => 2 }` | A stricter, shorter `switch` |
| `/** … */` above a method | A docblock: the one-line explanation every public method here has |

**Reading JavaScript**

| Syntax | Meaning |
|---|---|
| `export function f()` / `import {f} from './x.js'` | Share a function between files (ES modules) |
| `const` / `let` | A fixed / changeable variable |
| `async` / `await` | Wait for something slow (like a request) without freezing the page |
| `try { … } catch (error) { … }` | Run code, and handle the error if it fails |
| `element.dataset.step` | Reads the HTML attribute `data-step` |
| `document.querySelector('[data-step-next]')` | Finds the first element with that attribute |
| `a?.b` | `undefined` instead of an error if `a` is missing |
| `{...state, page: 1}` | A copy of `state` with `page` changed |
