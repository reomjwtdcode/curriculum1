# 27 — Cleanup Plan

Goal: make the module easier to understand and faster **before** adding new features.
Work one step at a time. Run `php artisan test --compact` before and after each step.
Explain changes in simple terms; the developer is a fresh graduate and wants to understand each change.

---

## Background (from the Nov 16, 2026 code review)

- **Two storage modes** (removed in 2d). The `CURRICULUM_DATABASE_CATALOG` switch chose between JSON files
  (`storage/app/curriculum-imports/records/*.json`) and database rows
  (`curriculum_proposals`, `curriculum_publications` on the CAIS connection).
  The developer ran **database mode**; that is now the only mode.
- **Every save wrote twice in database mode** (fixed in 2c). `ImportStore::saveManual()` / `save()` wrote a JSON file,
  then `EntryService::stageProposalIfEnabled()` → `ProposalStore::stage()` → `Publisher::plan()`
  read that file back and copied it into `curriculum_proposals.source_record`.
  Later edits/approvals changed only the database row, so the JSON file went stale.
- **File mode is partly broken already.** `RevisionService::find()` aborts 404 without the flag,
  and `Snapshots::find()` / `ApprovalService` read only the database.
- **Tests mostly tested file mode** (fixed in 2b). `phpunit.xml` used to force `CURRICULUM_DATABASE_CATALOG=false`,
  and only `CurriculumPublicationTest` (27 tests) turned the database on.
- **Keep the uploaded PDFs.** `storage/app/curriculum-imports/sources/*.pdf` are still needed
  (`Publisher::plan()` checks their checksum, and downloads use them). Only the `records/*.json` step goes away.

Files that had file-mode branches (`config('curriculum_publication.catalog')` or `curriculum-imports/records`),
all cleaned up in 2c/2d:
- `app/Services/Curriculum/Import/ImportStore.php` (saveManual/save in 2c; preview, appendToCatalog in 2d)
- `app/Services/Curriculum/Import/EntryService.php` (stageProposalIfEnabled removed in 2c)
- `app/Services/Curriculum/Publication/Publisher.php` (no longer reads JSON files; 2d)
- `app/Console/Commands/PublishCurriculum.php` (the old `curriculum:publish` command; deleted in 2d)
- `app/Services/Curriculum/Revision/RemovalService.php`, `VersionService.php`, `RevisionService.php`,
  `app/Services/Curriculum/Approval/ReviewManagement.php`, and `curricula.blade.php` (2d)

---

## Step 1 — Save the tests to git ✅ DONE (Nov 16)
Removed the `/tests/*` rules from `.gitignore` and committed all tests.

## Step 2 — Use the database only

### 2a. Baseline test run ✅ DONE (Nov 16)
Result: **174 passed, 2 failed, 5 skipped.** Both failures are known and not app bugs:
- `CurriculumMapTest::test_map_is_saved_idempotently_and_exported_between_outcomes_and_checklist`:
  the test is outdated. The PDF now begins with "Program of Study for CHED Notation"
  (`resources/views/curriculum/shared/catalog/pdf.blade.php` line 62), so `strpos($text, 'Program of Study')`
  finds the heading first. Fix the test to look for the section heading instead.
- `CurriculumScriptsTest::test_chair_workspaces_share_scoped_navigation_and_a_single_mobile_menu`:
  `/curricula/drafts` (`PageFactory::workingDrafts`) queries `curriculum_proposals` on the real CAIS
  connection even in tests. It only passes when MySQL is running. Tests should not touch the real database.

### 2b. Switch the tests to database mode ✅ DONE (Nov 16)
1. Find out how `CurriculumPublicationTest` sets up the CAIS tables for tests
   (in-memory SQLite or similar). Reuse that setup for all tests (e.g. move it into `tests/TestCase.php`).
2. Change `phpunit.xml` to `CURRICULUM_DATABASE_CATALOG=true` (and publication enabled if needed).
3. Run the full suite. **Do not fix anything yet.** Write the list of failing tests and the reason for each
   into this file under "2b results".
4. Make sure no test connects to the developer's real MySQL database.

#### 2b results

**How to run the tests.** The `php` on PATH (and Herd's `php.bat`) is PHP 8.3, but Composer requires 8.4.
Use `C:\Users\NitroV\.config\herd\bin\php84\php.exe artisan test --compact`.

**What changed**
- `tests/TestCase.php` now gives every test an empty in-memory SQLite CAIS database (`cais_test`):
  the same tables `CurriculumPublicationTest` built, plus the real `curriculum_publications` and
  `curriculum_proposals` migrations. `curriculum.connection` points at it. Tests add their own rows.
- `tests/TestCase.php` also points the real connections (`mysql`, `cais`, `cais_migrations`, `curriculum_access`)
  at a SQLite file that does not exist. Any test that reaches for a real database fails with
  "Database file ... does not exist" instead of touching MySQL or `database/curriculum-access.sqlite`.
  Checked with a probe test, and no swallowed database errors were logged during the run.
- `phpunit.xml`: `CURRICULUM_DATABASE_CATALOG=true`, `CURRICULUM_PUBLICATION_ENABLED=true` (same as the developer's `.env`),
  and `memory_limit=512M`. The extra tables per test pushed the suite past PHP's default 128 MB.
- `CurriculumPublicationTest` and `CurriculumAccessTest` still build their own connections. That still works;
  they can switch to the shared tables when they are touched in 2c/2d.

**Before vs. after**
- File mode with the new `TestCase`: 178 passed, 1 failed (the known `CurriculumMapTest` heading test), 2 skipped.
  The drafts-page test (`CurriculumScriptsTest`) now passes without MySQL.
- Database mode: **160 passed, 19 failed, 2 skipped.**

**The 19 failures, grouped by reason** (nothing fixed yet)

A. *No program mapping in tests (7 tests).* In database mode every save also stages a proposal.
`Publisher::plan()` then rejects it with "Confirm the program and major mapping in curriculum_publication.php first."
because tests configure no `curriculum_publication.programs` entry and no `tbl_course` row
(the developer's `.env` uses local mappings, which only work when `APP_ENV=local`).
HTTP saves return **422**; direct `ImportStore` calls skip staging (see B).
- `CurriculumImportTest` › import save keeps entered outcomes separate from raw pdf extraction
- `NativeCurriculumTest` › manual http save preserves source cells units electives and idempotency
- `NativeCurriculumTest` › manual multiple prerequisites and specific text are saved and displayed
- `NativeCurriculumTest` › manual http save recalculates units instead of trusting the submitted total
- `NativeCurriculumTest` › major choices and pair validation are shared by manual and pdf workflows
- `NativeCurriculumTest` › pdf preview edit review save and duplicate rejection use http
- `NativeCurriculumTest` › pdf prerequisite selection retains original extraction and validates

B. *Test saves through `ImportStore` directly, so only the JSON file is written (8 tests).*
`ImportStore::save()` / `saveManual()` write `records/*.json`, and staging happens one level up in `EntryService`.
In database mode the catalog, removal, and duplicate checks read only `curriculum_publications` / proposals,
so the record "does not exist" there.
- `CurriculumImportTest` › multiple programs and new uploads join one catalog as version one (catalog has 0 of 3)
- `CurriculumImportTest` › save is idempotent and duplicate pdf for a program is rejected (duplicate check reads `Snapshots`, which is empty)
- `CurriculumMajorSelectionTest` › older specialized records still load without… (curriculum is `null`)
- `CurriculumManualEntryTest` › saving repeated elective slots preserves options… (curriculum is `null`)
- `CurriculumManualEntryTest` › retries do not duplicate or overwrite and new forms remain independent (0 of 2)
- `CurriculumManualEntryTest` › manual curricula support filtering history and spelling level… (0 of 1)
- `CurriculumManualEntryTest` › source text is escaped when the saved curriculum is viewed (page doesn't show it)
- `ProgramOutcomesTest` › manual save keeps outcomes and retries do not overwrite them (page doesn't show it)

C. *Test writes a hand-made JSON file into `records/` (3 tests).* `RemovalService` in database mode looks up the
publication row, finds none, and returns **404**.
- `CurriculumRemovalTest` › html confirmation form removes without javascript and redirects
- `CurriculumRemovalTest` › removal is idempotent and preserves private source files
- `CurriculumRemovalTest` › deletion retains catalog filters for forms and json without accepting…

D. *Already known, not related to database mode (1 test).*
- `CurriculumMapTest` › map is saved idempotently and exported between outcomes and checklist (outdated heading check; see 2a)

Total: 7 (A) + 8 (B) + 3 (C) + 1 (D) = 19.

**What this means for 2c/2d.** Groups B and C are tests of the JSON-file path that 2c removes. They need to save
through `EntryService` (or a test helper that stages a proposal) and stop writing `records/*.json` by hand.
Group A needs a test program mapping, for example a shared `TestCase` helper that inserts a `tbl_course` row and
sets `curriculum_publication.programs` like `CurriculumPublicationTest` does.

### 2c. Save new curricula straight to the database ✅ DONE (Nov 16)
Write directly to `curriculum_proposals` instead of writing a JSON file first.
Keep storing uploaded PDFs in `curriculum-imports/sources/`. Existing JSON files stay as a backup; do not delete them.

#### 2c results
Decisions (developer OK, Nov 16): saving always goes to the database, even with the switch off. Fix test
groups A and B now; leave C for 2d and D as its own small fix.

**What changed**
- `ImportStore::saveManual()` / `save()` build the same record as before but write no JSON file. They pass the record
  to `ProposalStore::stage(array $record, User $actor, bool $unfinished)`, which hands it to `Publisher::plan()` as
  the snapshot and saves the `curriculum_proposals` row. Both methods take an optional `$actor` (default: signed-in user).
- `EntryService::stageProposalIfEnabled()` is gone; saving and staging are one step.
- Retries and duplicates check the database (`curriculum_publications`, then `curriculum_proposals`) instead of the file.
  A different import draft token for the same ID is still rejected as "already imported".
- `preview()` also treats an ID used by a removed proposal as taken and picks a replacement ID. Old JSON files still reserve IDs.
- **PDF cleanup rule:** `save()` copies the PDF to `sources/` only if it is not already there. If saving the row fails,
  it deletes the PDF only when this save created it. A PDF that already existed is left alone.
  Tests: `CurriculumImportTest::test_failed_save_deletes_only_the_pdf_this_save_created`,
  `test_failed_save_keeps_a_pdf_that_already_existed`.
- Tests: `TestCase` maps every manifest program to **fictional** test-only `tbl_course`/`tbl_major` IDs
  (group A fixed) and adds `savedRecord()`, `replaceSavedRecord()`, `changeSavedRecord()` to read/change the
  saved database row (group B fixed). Tests assert no file appears in `records/`.
- A new save is a draft proposal: `version` is `null` and `approval_status` is `draft` until OLOI approval sets
  `version` (this was already how database mode worked; tests that expected `1` were updated).

**Result:** 177 passed, 4 failed, 2 skipped. The 4 failures are the expected ones:
- Group C: 3 `CurriculumRemovalTest` tests (hand-written JSON records) → 2d.
- Group D: `CurriculumMapTest` heading check (`strpos($text, 'Program of Study')` finds the CHED heading first).

**Left for 2d** (both done in 2d)
- The old publish console command read `records/<id>.json`. → deleted.
- Rewrite the removal tests (group C) against database rows. → done.

### 2d. Remove the file-mode code and the switch ✅ DONE (Nov 16)
Remove every file-mode branch listed above, then remove `CURRICULUM_DATABASE_CATALOG`
from `config/curriculum_publication.php`, `.env.example`, and `phpunit.xml`. Update docs that mention it.

#### 2d results
Decision (developer OK, Nov 16): option A, delete the `curriculum:publish` console command. Approval in the app
already publishes, and the command only worked by reading `records/<id>.json`.

**What changed**
- `ImportStore::preview()` always checks the database for duplicate PDFs and taken IDs. Old backup JSON files
  still reserve their IDs. `appendToCatalog()` always builds the catalog from database rows.
- `RemovalService`, `VersionService`, `ReviewManagement`: the JSON-file branches are gone (database only).
- `RevisionService::find()` no longer returns 404 when the switch is off; the "Edit curriculum" button in
  `curricula.blade.php` no longer depends on the switch (the `edit-curriculum` permission check stays).
- `Publisher::plan(array $record, ...)` and `Publisher::publish(array $approvedRecord, ...)` take the record itself;
  they never read a file. Callers: `ProposalStore::stage()` and `ApprovalService` (unchanged behavior).
- Deleted `app/Console/Commands/PublishCurriculum.php`.
- Removed `'catalog'` from `config/curriculum_publication.php`, and `CURRICULUM_DATABASE_CATALOG` from
  `.env.example` and `phpunit.xml`. The developer's own `.env` line is now ignored and can be deleted.
- Tests: `CurriculumPublicationTest` keeps fixtures in memory and passes them to `publish()`/`plan()`; the
  tests that ran the console command now call `Publisher` directly and expect a `ValidationException`.
  `CurriculumRemovalTest` creates real proposal rows. `CurriculumMapTest` uses `strrpos` to find the
  "Program of Study" section heading (the document title also contains those words).
- Docs: `docs/curriculum-module.md`, `MD/22_Developer_Start_Here.md`, `MD/Codebase_Explained.md`.

**Result:** 181 passed, 0 failed, 2 skipped (the same 2 skips as the 2a baseline).

**Step 2 is done when:** nothing new is written to `storage/app/curriculum-imports/records/`,
the switch is gone, and all tests pass in database mode. ✅ All three are true as of Nov 16.

---

## Step 3 — Give important fields their own columns
Add real columns (`status`, `version`, `series_id`, `program_key`) to the proposal/publication tables
so the database can filter. Keep JSON only for subject rows and details.
**Done when:** the approval list uses `WHERE status = 'submitted'` instead of a PHP loop.

## Step 4 — One rule for "which programs can this chair see?"
`AccessScope::assigned()` uses the chair's department key live; `ApprovalListService::listing()` (line ~219)
uses `ProgramAssignment` rows saved at assignment time. They can disagree.
**Done when:** a new program added to a department shows up on both the catalog and Approval Status pages.

## Step 5 — Speed up the catalog page
Every request loads all curricula and subjects, then filters in PHP with nested loops
(`ImportStore::appendToCatalog`, `CatalogExplorer::decorate`, `filterCurricula`).
**Done when:** the catalog loads only the current page of results from the database.

## Step 6 — Clean up names and repeats
- Split `ImportStore` (it saves, validates, and builds the catalog).
- Rename `Models\Curriculum\ProgramRequest` (clashes with the form request of the same name).
- Define the curriculum ID pattern once with `Route::pattern` instead of 14 regex copies.
- Use one flash key for success messages instead of `curriculum-imported` for everything.

---

## Later (new features, not cleanup)
- Assign a student's curriculum from their ID number (override for shifters/transferees)
- Prerequisite force-drop
- Transferee subject crediting with department approval
- RIC check for curriculum mismatches (ask the project lead about RIC roles first; see `AGENTS.md`)
