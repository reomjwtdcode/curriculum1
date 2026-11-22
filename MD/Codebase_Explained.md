# How the Curriculum Module Works

This is the one developer guide for the module.

- **Part 1 (sections 1–5) is the "start here" part.** Read it first: what the app does, the words it uses, and five walkthroughs that follow one click through the exact files.
- **Part 2 (sections 6–12) is reference.** Look things up there when you need them.
- Feature rules live in `MD/19`, `MD/23`–`MD/26`. The database tables are drawn in `docs/curriculum-erd.md`. What changed and when is recorded in `MD/27_Cleanup_Plan.md`, not here.

You do not need to memorize this codebase. Follow one action from start to end; the other actions reuse the same parts.

---

# Part 1 — Start here

## 1. What the module does

CLSU departments write curricula (the list of subjects a student takes, year by year). This module lets them enter a curriculum, send it for review, get it approved, and download the official forms.

| Role | What they do here |
|---|---|
| **Department Chair** | Enters curricula (typed in, or read from a PDF) for the programs assigned to them, edits them, submits them for review, downloads both PDFs. |
| **OLOI** | Reviews submitted curricula: approves them (alone, waiting for CHED, or together with CHED) or returns them with remarks and a reason. Records CHED's decision, because CHED is not a user. Sees every curriculum. Does **not** download PDFs. |
| **Admin (= OAD, Office of Admissions)** | Manages who has access, fixes version numbers, resets reviews, enters the BOR Resolution No. and form code for the OAD Checklist, downloads both PDFs. |

## 2. The life of a curriculum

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
          └──────────┘   and is copied into the CAIS tables
                │        (tbl_curriculum, tbl_subjects, curriculum_versions)
                │
                │ Later, the Chair edits this approved curriculum
                ▼
   a NEW proposal in the same SERIES ──► draft → submitted → (awaiting_ched) → approved = V2
   (V1 stays untouched as history)
```

The approval stages and return reasons are described in [28_Approval_Stages.md](28_Approval_Stages.md).

Two things that often confuse people:

- **Approved is not the same as active.** Approval publishes a version with `curriculum_versions.status = 0`. Choosing which version a program actually *uses* (status `1`) is a separate decision this module does not make yet.
- **Removing does not delete.** "Remove" sets `removed_at` and hides the curriculum. The rows stay in the database.

## 3. The words this app uses

Learn these first; most of the code is built around them.

| Word | Meaning | Where it lives |
|---|---|---|
| **Curriculum record** (or just *record*) | One curriculum, as a PHP array: program, label, effective year, status, subjects, outcomes… Its ID looks like `manual-<hash>` or `import-<hash>`. | `source_record` JSON column + a few real columns; `Data/Curriculum/CurriculumRecord` is the typed version (used by `AccessScope` and `Publisher::checkRevision`; move other services to it only when changing them) |
| **Proposal** | A record that is not approved yet (draft, submitted, returned or awaiting_ched). | `curriculum_proposals`, model `Models/Cais/CurriculumProposal` |
| **Publication** | An approved, official version. | `curriculum_publications`, model `Models/Cais/CurriculumPublication` |
| **Series** | All versions of the same curriculum (V1, V2, V3…). They share a `series_id`. | column `series_id` |
| **Version** | The number of an approved curriculum in its series. Proposals have none; approval gives the next number. | column `version` |
| **Official version** | A version that counts for numbering and "is this the latest?": approved, or approved and later reset to draft by Admin (it keeps its number). | `ApprovalStatus::isOfficialVersion()`, `CurriculumPublication::officialVersions()` |
| **Status** | `draft`, `submitted`, `returned`, `awaiting_ched` (curricula only: approved by OLOI, waiting for CHED) or `approved`. Program requests use the other four. In code, always write the constants `ApprovalStatus::DRAFT` etc.; a test fails if anyone types the words by hand. Display names: `ApprovalStatus::LABELS`. |
| **Return reason** | Why OLOI returned a curriculum: `draft_corrections` or `ched_corrections`. Saved as `return_reason` on the record (while returned) and on the history entry. | `ApprovalStatus::RETURN_REASONS`, `returnReasonText()` | `Services/Curriculum/Approval/ApprovalStatus`; column `status` (shown as `approval_status` in record arrays) |
| **Active** | The version a program actually uses (`curriculum_versions.status = 1`). Not set by this module yet. | `curriculum_versions` |
| **Removed** | Hidden from the app, but kept in the database. Ask for visible rows with `->notRemoved()`. | column `removed_at`; `Models/Cais/Concerns/CanBeRemoved` |
| **Snapshot / `source_record`** | The full JSON copy of a record stored on its row. | JSON column |
| **Catalog** | The list the main page shows, built fresh on every request from the saved records the user may see. Not a table. | `Services/Curriculum/Catalog/` |
| **Subject row** | One line of the curriculum. Its `entry_type` is **Checklist course** (a normal subject), **Elective slot** (a placeholder like `ITELEC 4___`) or **Elective option** (one of the choices for a slot; does not count toward totals). | inside the record's `subjects` |
| **Working draft** | An *unfinished* entry form saved so the Chair can continue later. Not a proposal yet. | `curriculum_working_drafts`, model `Models/Curriculum/WorkingDraft` |
| **Program request** | A Chair's request to add a new program that is not in the list yet; OLOI reviews it. | `curriculum_program_requests`, model `Models/Curriculum/RequestedProgram` |
| **Manifest** | The supplied list of colleges, departments, programs and majors. | `database/imports/clsu-programs.json`, read by `Reference/ProgramManifest` |
| **Mapping** | Which real CAIS `course_id` / `major_id` a manifest program belongs to. | `config/curriculum_publication.php`, `Reference/ProgramMappings` |
| **CAIS host tables** | The university system's own tables (`tbl_curriculum`, `tbl_subjects`, `tbl_course`, `tbl_major`). We write to them only when a curriculum is approved. | `Models/Cais/` |
| **Program of Study** | The first PDF: outcomes, curriculum map and the subject tables (OVPAA/CHED format). | `Export/ProgramOfStudyPdf` |
| **OAD Checklist** | The second PDF: the Office of Admissions grade checklist. | `Export/OadChecklistPdf` |
| **OAD details** | The BOR Resolution No. and form code that Admin enters for the OAD Checklist. | `curriculum_oad_details`, model `Models/Cais/OadDetail` |
| **Semester comment** | The Department Chair's optional comment on one semester, written only while OLOI has returned the curriculum. Hidden after final approval; not on the Program of Study or OAD Checklist. See [30_Semester_Comments.md](30_Semester_Comments.md). | `curriculum_semester_comments`, model `Models/Cais/SemesterComment`, `Approval/SemesterComments` |
| **Change log** | The logsheet of a curriculum series: one line per change, with who and when. Written by the services, never edited. Page and PDF. See [29_Change_Log.md](29_Change_Log.md). | `curriculum_change_log`, model `Models/Cais/ChangeLogEntry`, `Services/Curriculum/ChangeLog/` |
| **AccessScope** | The one class that answers "may this user see/edit/download *this* curriculum?" | `Services/Curriculum/Access/AccessScope` |

> **Careful with the word "checklist".** In most of the code it means *the list of subject rows* (`ChecklistRows`, `checklist-table.blade.php`). The one exception is the **OAD Checklist** PDF, whose classes all start with `Oad`.

## 4. How one click travels

Every action goes through the same layers. Not every action uses every layer.

```text
Browser (Blade HTML + JavaScript in public/js/)
   │  sends a request to a URL
   ▼
routes/web.php ............ which controller method handles this URL, and a coarse role check ("can:…")
   ▼
Form Request .............. is the input valid? (app/Http/Requests/Curriculum/)
   ▼
Controller ................ hands the work to a factory or service, then replies (app/Http/Controllers/Curriculum/{Admin,Chair,Oloi,Shared}/)
   ▼
Page factory or Service ... prepares a page (app/Factories/) or does the work (app/Services/Curriculum/)
   │                        Record-level permission checks happen here, through AccessScope.
   ▼
Model ..................... reads and writes database rows (app/Models/)
   ▼
Reply ..................... a page, a redirect, or JSON (`ModuleResponse`)
```

**Every page uses the same outer file.** Controllers return `view('index', …)`. [index.blade.php](../resources/views/index.blade.php) is the page shell (layout, CSRF token, messages). It includes the actual screen named in `$screen`, e.g. `curriculum.shared.entry.manual` → `resources/views/curriculum/shared/entry/manual.blade.php`. It also writes `data-curriculum-page` on `<body>`, and [public/js/app.js](../public/js/app.js) uses that to load the right JavaScript:

| `data-curriculum-page` | JavaScript loaded |
|---|---|
| `explorer` | `catalog/catalog-page.js` |
| `entry` | `entry/entry-page.js` |
| `approval` | `approval/approval-page.js` |
| `programs` | `programs/program-page.js` |
| `access` | `access/access-page.js` |

All `fetch()` calls go through `public/js/shared/http.js`.

**Sidebar.** Most pages show the sidebar (`components/curriculum/workspace.blade.php`) as a fixed column from 1024 px wide, and as a slide-in drawer behind the **Menu** button on narrower screens (`public/js/shared/sidebar.js`). The editor pages (screens `curriculum.shared.entry.manual` and `curriculum.chair.entry.import`: new curriculum, PDF import, unfinished drafts, revisions) use **focus mode** (Nov 18, 2026): `index.blade.php` passes `focus` to the component, which writes `data-workspace-focus`. The sidebar is then a drawer at every width, so the form and its live preview get the full width.

## 5. Five walkthroughs

Open the files in this order and read **only the method named**. For each step, ask: *what comes in, and what goes out?* Paths are relative to `app/` unless they start with `routes/`, `resources/` or `public/`.

### A. Open the catalog (the main page)

1. `routes/web.php` — `GET /` → `CatalogController::index`.
2. `Http/Controllers/Curriculum/Shared/CatalogController::index` — asks the page factory; replies with a page, or with JSON when the page's JavaScript is refreshing itself.
3. `Factories/Curriculum/PageFactory::catalog` → `CatalogPageFactory::make` — reads the filters from the URL (`CatalogQueryValidator`, `Data/Curriculum/CatalogPageQuery`).
4. `Services/Curriculum/Catalog/CatalogRepository::load` — loads the manifest and calls `SavedCurricula::addTo`.
5. `Catalog/SavedCurricula::addTo` — reads all proposals and publications (`Snapshots::all`), keeps only the ones this user may see (`AccessScope::viewChecker`), and turns them into catalog lines.
6. `Catalog/CatalogExplorer` — adds totals, filters, groups the subjects by year and semester.
7. `resources/views/curriculum/shared/catalog/index.blade.php` → `curricula.blade.php` (one curriculum, or the list: 20 per page, `curriculaPage`), `subjects.blade.php` (12 subject lines per page), `comparison.blade.php`, `history.blade.php`. Both tabs share the URL's `page` number; `CatalogPageFactory::keepPageInRange` keeps it on a real page of the list on screen.
8. `public/js/catalog/catalog-page.js` — filters and tabs; asks the server for new HTML without reloading the page.

### B. Save a new curriculum (manual entry, or PDF import)

**Manual entry**

1. `GET /curricula/create` → `Chair/EntryController::create` → `PageFactory::manual` → screen `curriculum/shared/entry/manual.blade.php`.
2. `public/js/entry/entry-page.js` — the editor: rows, totals (`checklist.js`), prerequisites (`prerequisites.js`), outcomes (`program-outcomes.js`), curriculum map (`curriculum-map.js`), and the live preview panes beside those two (`live-preview.js` → `POST /curricula/preview/components` and `/preview/map`, `Shared/EntryPreviewController` → `Import/EntryPreview`; nothing is saved). Submitting posts to `POST /curricula/manual`.
   - **Unsaved changes** (`entry/unsaved-changes.js`, Nov 18, 2026): any typed or changed field (not search/filter boxes) and any add/remove/move marks the form as changed. Then a link inside the app asks *Leave without saving? Your changes to this curriculum will be lost.* (**Leave page** / **Cancel**, the shared confirmation dialog), and closing the tab, reloading or Back shows the browser's own "Leave site?" dialog. A successful **Save unfinished draft** or submit clears the flag.
3. `Http/Requests/Curriculum/EntryRequest` — checks the input; `submission()` packs it into `Data/Curriculum/ChecklistSubmission`.
4. `Chair/EntryController::storeManual` → `Services/Curriculum/Import/EntryService::saveManual`.
5. `Import/ImportStore::saveManual` — checks the rows (`Validation/ChecklistRows`) and builds the record. `ManualDraftIdentity` makes sure a retried form does not create a second copy.
6. `Draft/ProposalStore::stage` — checks the Chair may create for this program (`AccessScope::canCreate`), then saves the record as a **draft proposal** in `curriculum_proposals`. Nothing is written to the CAIS tables yet.
7. The browser is sent to `/?curriculum=<id>`.

**PDF import** is the same from step 3 on, with two steps before it:

1. `GET /curricula/import` → `EntryController::import` → screen `curriculum/chair/entry/import.blade.php`.
2. Uploading posts to `POST /curricula/extract` → `EntryController::extract` → `EntryService::extract` → `ImportStore::preview`. That checks the filename (`Validation/Filename`), rejects duplicate PDFs, reads the PDF (`Import/ProgramOfStudyExtractor`) and keeps the PDF privately. The Chair corrects the rows, then saves with `POST /curricula/imports` → `EntryController::storeImport` → `EntryService::saveImport` → `ImportStore::save` → `ProposalStore::stage`.

The PDF reader is the hardest file in the project (PDFs are positioned text, not tables). Leave it for last.

### C. Submit, then approve (or return)

1. `resources/views/curriculum/shared/approval/partials/actions.blade.php` — the Submit button (Chair) and OLOI's decision buttons. Each is a form posting to `POST /curricula/{id}/approval` with an `action`: `submit`, `approve-oloi`, `approve`, `return-draft` or `return-ched`.
2. `Http/Requests/Curriculum/ApprovalRequest` — action, confirmation, remarks (required for both returns).
3. `Shared/ApprovalActionController::store` → `Services/Curriculum/Approval/ApprovalService::transition`. Inside one database transaction it:
   - finds the record (`Catalog/Snapshots::find`) and locks it;
   - checks the user may do this action (`AccessScope::canSubmit`; `curricula.approve` / `curricula.return` permissions for OLOI);
   - checks the status move is allowed and that the content is complete. Chair: draft/returned → submitted. OLOI: the moves in `ApprovalService::DECISIONS` (for example `return-draft` only from submitted);
   - writes the new status (and the return reason, if any) and adds a line to `approval_history`;
   - adds a line to the change log (`ChangeLog\ChangeLog::add`), in the same transaction.
4. **Only on `approve` (approved by OLOI and CHED):** it gives the record the next version number and calls `Publication/Publisher::publish`. That creates the `tbl_curriculum`, `curriculum_versions` (status 0) and `tbl_subjects` rows, plus the `curriculum_publications` row. The old proposal row is kept and points to it (`official_record_id`).
5. Where OLOI finds submitted curricula (and, with the "Waiting for CHED" filter, those to follow up with CHED): `GET /curricula/approvals` → `Oloi/ApprovalQueueController::index` → `Approval/ApprovalListService::listing` → `curriculum/oloi/approval/index.blade.php`. Chairs track theirs at `/curricula/approval-status` (`Chair/ApprovalStatusController`).

### D. Edit an approved curriculum (makes the next version)

1. `GET /curricula/{id}/edit` → `Shared/RevisionController::edit` → `Revision/RevisionService::editingRecord`. If the series already has an open proposal, you are sent to that proposal instead (one open proposal per series).
2. The same editor screen as manual entry opens (`PageFactory::revision`), but the form posts to `POST /curricula/{id}/revisions`.
3. `Http/Requests/Curriculum/RevisionRequest` → `RevisionController::revise` → `RevisionService::save`. It locks the row, checks `AccessScope::canEdit`, refuses if someone else saved in the meantime (`expectedRevision`), and stores a **new proposal in the same series**.
4. From here it is walkthrough C again. Approval gives it the next version (V2, V3…). The earlier version is never overwritten.

### E. Download the PDFs (and enter OAD details)

1. The buttons are in `resources/views/curriculum/shared/catalog/curricula.blade.php`. They only show when `@can('download-curriculum', …)` allows it (approved, not a proposal, user is Admin or the program's Chair).
2. **Program of Study:** `GET /curricula/{id}/download` → `Shared/CatalogController::downloadProgramOfStudy` → `Services/Curriculum/Export/ProgramOfStudyPdf::make` → view `catalog/program-of-study-pdf.blade.php`; letterhead and footer drawn by `Export/ProgramOfStudyPageFrame`.
3. **OAD Checklist:** `GET /curricula/{id}/download/oad-checklist` → `CatalogController::downloadOadChecklist` → `Export/OadChecklistPdf::make`:
   - `Export/OadChecklistRows::build` turns the subjects into year/semester tables and totals (NSTP prints as `[3]` and is left out of the totals);
   - view `catalog/oad-checklist-pdf.blade.php`;
   - `Export/OadPageFrame` draws the footer on every page and the Name / Prepared by block at the bottom of page 1.
4. Both PDFs share `Export/PdfSupport` (find the record, check access, set up Dompdf, build the filename).
5. **OAD details (Admin):** the form `catalog/partials/oad-details.blade.php` → `PUT /curricula/{id}/oad-details` → `Admin/OadDetailsController::update` → `Publication/OadDetailsService::save` → `curriculum_oad_details`.

Full rules: `MD/23_Approved_PDF_Downloads.md`.

---

# Part 2 — Reference

## 6. Folder map

```text
app/
  Console/Commands/          PlanProgramImport, PruneCurriculumImportDrafts
  Data/Curriculum/           DTOs: small typed containers (CurriculumRecord, ChecklistSubmission, PageData, …)
  Factories/Curriculum/      Page factories: prepare everything a screen needs
  Http/
    Controllers/Curriculum/  Admin/, Chair/, Oloi/ = screens for one role; Shared/ = used by several roles
    Middleware/              Request checks (CurriculumAuthenticated, ConvertEmptyStringsToNull, …)
    Requests/Curriculum/     Form Requests: input validation only
    Resources/Curriculum/    ModuleResponse: the JSON reply shape
  Models/
    Cais/                    Tables on the CAIS connection (tbl_* host tables, proposals, publications, OAD details)
    Curriculum/              Module tables (assignments, program requests, majors, working drafts)
  Policies/                  CurriculumPolicy: forwards to AccessScope
  Providers/                 Gates, rate limits, pagination defaults (AppServiceProvider); Policy registration (AuthServiceProvider)
  Services/Curriculum/
    Access/                  Roles, AccessScope (all record-level permission rules), AccessManager
    Approval/                Submit/approve/return, remarks, review resets, the approval lists
    Catalog/                 Loading, filtering and comparing curricula for the main page
    Draft/                   Proposals (ProposalStore) and unfinished working drafts
    ChangeLog/               The change log: writing a line (ChangeLog), the edit summary, the page/PDF data
    Export/                  The PDFs (Program of Study, OAD Checklist, change log)
    Import/                  Manual entry and PDF import
    Publication/             Writing an approved curriculum into the CAIS tables (Publisher); OAD details of an approved version
    Reference/               Programs, majors, mappings, program requests
    Revision/                Editing approved curricula, version numbers, removal
    Validation/              Shared content rules (rows, units, prerequisites, outcomes, curriculum map, IDs)
  View/Components/           Classes behind some Blade components (e.g. `Curriculum/Scripts`, `Ui/Forms/SearchableSelect`)
config/curriculum*.php       Module settings (see section 10)
database/
  imports/                   The program manifest and BSIT reference data used by tests
  migrations/                Module tables (users, permissions, assignments, drafts, program requests)
  migrations/cais/           Tables on the CAIS connection (versions, publications, proposals, OAD details)
  seeders/                   CurriculumRoleSeeder (roles and permissions), local reference data
public/js/                   Browser code, by screen: catalog/, entry/, approval/, programs/, access/, shared/
public/fonts/, public/images/  PDF fonts (Arimo) and the CLSU letterhead and seal
resources/views/
  index.blade.php            The page shell every screen uses
  curriculum/{admin,chair,oloi,shared}/   Screens, grouped like the controllers
  components/                Shared Blade components: curriculum/ (<x-curriculum.status>, …) and ui/{forms,layout,notifications}/ (<x-ui.forms.field-error>, …)
  vendor/pagination/         This app's pagination templates (numbered, previous-next)
routes/web.php               Every URL of the module
tests/                       Feature/ (whole requests), Unit/ (single classes), js/ (browser helpers), Fixtures/ (shared test data)
```

## 7. Who may do what

There are two layers, and each check happens **once**:

1. **Route guard (coarse):** `routes/web.php` checks the role or permission, e.g. `can:curricula.manage-access`.
2. **Record check (fine):** "may this user act on *this* curriculum or program?" lives only in `Services/Curriculum/Access/AccessScope.php` and runs inside the service. Do not copy these checks into controllers or form requests.

Ways to reach the record rules:
- `App\Policies\CurriculumPolicy` (`view`, `edit`, `submit`, `download`, `manageOadDetails`) only forwards to `AccessScope`. It is registered for `CurriculumProposal` and `CurriculumPublication` in `AuthServiceProvider`. With a model: `$user->can('edit', $publication)`.
- In Blade, records are arrays, so the named Gates `edit-curriculum`, `submit-curriculum`, `download-curriculum` and `manage-oad-details` (in `AppServiceProvider`) call the same Policy methods: `@can('edit-curriculum', [$record])`.

Every permission name is listed in `Services/Curriculum/Access/Roles.php` (per role in `PERMISSIONS`, plus `EXTRA_PERMISSIONS` that no role gets by default). After changing them, run `php artisan db:seed --class=CurriculumRoleSeeder`.

**One way to check a permission:** `$user->can('curricula.approve')` / `$user->canAny([...])` in PHP, `@can('curricula.approve')` in Blade, `can:curricula.approve` on routes. All of them answer "no" (never crash) for a permission that is not in the database yet. Don't use `hasPermissionTo()`: it throws an error in that case. `tests/Unit/PermissionChecksTest.php` enforces this, and fails if code uses a permission name that `Roles` doesn't list (so a typo can't silently deny access).

**After a save, controllers reply with `RespondsAfterSaving`** (`app/Http/Controllers/Curriculum/`): `saved()` gives JSON for JavaScript or a 303 redirect for a form; `savedRedirect()` is for form-only pages; `curriculumUrl($id)` is the link that opens one curriculum. Both remember the success message (`curriculum-success`) for the next page.

Which programs a Chair may touch: `AccessScope::assigned()`. A department chair gets every program of their department (read live from the manifest); other chairs get their explicit list in `curriculum_program_assignments`. Details: `MD/19_Department_Program_Relationships.md`.

## 8. Where to change common things

| Task | Start here |
|---|---|
| Subject table on the catalog page | `resources/views/curriculum/shared/catalog/checklist-table.blade.php` |
| Catalog filters | `Data/Curriculum/CatalogPageQuery`, `Validation/CatalogQueryValidator`, `Catalog/CatalogExplorer`, `public/js/catalog/catalog-state.js` |
| Editor behaviour | `public/js/entry/entry-page.js` (and the helpers next to it) |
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
| Colors and shared styles | `resources/css/app.css` (tokens; see `docs/design-reference.md`) |

## 9. When something breaks

| Problem | Start here | Then look at |
|---|---|---|
| A URL gives 404 or 403 | `routes/web.php` | The route's `can:` guard, then `AccessScope` |
| The page shows the wrong content | The page factory method | `$screen` and that Blade view |
| A button does nothing | Browser console and Network tab | `public/js/app.js`, then the page's JS module |
| "The page scripts could not be loaded" | The failed request in the Network tab | `index.blade.php` (`curriculum-js-base`), `View/Components/Curriculum/Scripts` |
| "The request could not be completed" | `storage/logs/laravel.log` (newest entry) | The service named in the stack trace |
| Wrong program or major choices | `Reference/ProgramManifest` (`entryOptions`) | `database/imports/clsu-programs.json`; the editor loads majors from `GET /curricula/majors` in `public/js/entry/entry-page.js` |
| PDF filename rejected | `Validation/Filename` | The selected program and major |
| PDF rows wrong | `Import/ProgramOfStudyExtractor` | The PDF's real layout |
| Save fails | The error in the reply, then the log | `EntryService` → `ImportStore` → `ProposalStore` |
| Approval fails | The validation message | `ApprovalService::transition`, then `Publisher` |
| A removed curriculum is still in MySQL | That is expected | `removed_at` and `curriculum_versions.status` (see section 2) |

A habit that always works: find the exact request in the browser's Network tab → find its URL in `routes/web.php` → follow the controller method into the service → read the error.

## 10. Settings, storage, commands, tests

**Settings** (`config/`):

| File | What it controls |
|---|---|
| `curriculum.php` | The CAIS database connection used by the module, and `temporary_removal_enabled` (the Remove button) |
| `curriculum_access.php` | The database connection for users, roles and assignments, and the local role preview switch (`/local/roles`, local only) |
| `curriculum_imports.php` | PDF limits (150 pages, 2,048 KB) |
| `curriculum_publication.php` | `enabled` (may approval write to the CAIS tables?) and the program → `course_id`/`major_id` mappings |
| `curriculum_reference.php` | Local reference data rules (temporary `course_type`/`course_status` values, not confirmed CAIS meanings) |

`.env` fills these in. After changing `.env`, a cached config can still hold old values. **Never run `php artisan cache:clear`** without asking: the cache holds PDF import previews.

**Storage:** uploaded PDFs are kept privately under `storage/app/curriculum-imports/sources/`. They are needed later, so don't delete them. Logs are in `storage/logs/`. `storage/fonts/` is Dompdf's working copy of the PDF fonts.

**Rate limits:** PDF extraction 5 per minute, saves 30 per minute and the entry live preview 120 per minute (all defined in `AppServiceProvider`, counted per signed-in user, with the IP only as a fallback, because many Chairs share one campus IP); PDF downloads 20 per minute (`throttle:20,1` on the routes, which Laravel also counts per signed-in user).

**Migrations:** `database/migrations/` holds the module's own tables. `database/migrations/cais/` holds the tables on the CAIS connection, run with `php artisan migrate --database=cais_migrations --path=database/migrations/cais`. **Ask before running any migration on the real database.**

**Commands:** `PlanProgramImport` (preview program mapping work), `PruneCurriculumImportDrafts` (delete expired PDF previews; never touches saved curricula).

**Tests:**

```powershell
& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact
npm test
```

Tests never touch a real database. `tests/TestCase.php` builds an in-memory copy of the tables for every test and signs in as an assigned Chair. `tests/Fixtures/PublishesApprovedCurricula.php` makes an approved curriculum for tests that need one.

## 11. Not finished yet (CAIS integration)

| Decision | Files | Still needs confirmation |
|---|---|---|
| Signed-in user | `CurriculumAuthenticated`, `Models/User`, `config/auth.php` | How CAIS supplies the logged-in user |
| Roles and permissions | `AppServiceProvider`, `AccessScope`, `CurriculumPolicy`, `Roles`, `config/curriculum_access.php` | The real CAIS role/permission names |
| Database connections | `config/database.php`, `config/curriculum.php` | The target connections and schema |
| College/program/major IDs | `config/curriculum_publication.php`, `ProgramMappings` | The official IDs, including majors |
| Stored PDFs | `ImportStore`, `config/filesystems.php` | Where PDFs live and how long they are kept |
| What CAIS reads after approval | `Publisher`, `Models/Cais/`, `database/migrations/cais/` | The host's scheduling/checklist queries; old subject IDs must never be reused |
| Host layout | `index.blade.php`, the workspace component, `View/Components/Curriculum/Scripts` | The mount path and shared layout |

Also open: choosing the **active** curriculum per program, a restore screen for removed curricula, and whether some roles need the Bootstrap design (the CAIS standard mentions it; this module uses Tailwind).

## 12. General terms (Laravel and PHP)

| Term | Meaning |
|---|---|
| Route | Connects a URL + HTTP method (`GET` reads, `POST`/`PUT` saves, `DELETE` removes) to a controller method |
| Middleware | A check that runs before the controller (login, CSRF, `can:` permissions) |
| Form Request | A class that only validates input |
| Controller | Receives the request and hands the work to others |
| Service | A class that does one job (save, approve, publish…) |
| Page factory | Prepares the data a screen needs |
| DTO | A small typed container that carries values between classes |
| Model (Eloquent) | A PHP class for one database table |
| Migration | A versioned database structure change |
| Seeder | Code that fills in starting data (e.g. roles) |
| Gate / Policy | Laravel's permission checks; here they all forward to `AccessScope` |
| Dependency injection | Laravel creates the objects a method or class asks for (`PageFactory $pages` in a method's parameters) |
| Transaction | Several database changes saved together, or not at all |
| Idempotent | Repeating the same request does not create a second copy |
| CSRF token | A hidden value that proves a form came from this site |

Reading PHP:

| Syntax | Meaning |
|---|---|
| `$object->method()` | Call a method on an object |
| `ClassName::method()` | Call a class-level method (Eloquent queries start this way) |
| `use App\…\X;` | Lets this file write `X` instead of the full name |
| `?string` | A string or `null` |
| `$a ?? $b` | `$a` if it is set and not null, otherwise `$b` |
| `...$array` | Spreads another array's values into this one |
| `readonly` | Can't be changed after it is set |
| `abort_unless($ok, 403)` | Stop with HTTP 403 unless `$ok` is true |
