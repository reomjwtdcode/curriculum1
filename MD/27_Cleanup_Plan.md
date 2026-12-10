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

## Step 3 — Give important fields their own columns ✅ DONE (Nov 16; migration applied to the local CAIS DB)
Add real columns (`status`, `version`, `series_id`, `program_key`) to the proposal/publication tables
so the database can filter. Keep JSON only for subject rows and details.
**Done when:** the approval list uses `WHERE status = 'submitted'` instead of a PHP loop.

### Step 3 results
Decisions (developer OK, Nov 16): also switch the simple series/version lookups to the columns; keep the four
fields inside `source_record` as well for now, synced automatically in one place (a model `saving` event).

**What changed**
- New migration `database/migrations/cais/2026_11_16_000001_add_filter_columns_to_curriculum_records.php`
  adds `status` (default `draft`), `version` (nullable), `series_id`, `program_key` to both `curriculum_publications`
  and `curriculum_proposals`, with indexes on `status`, `(course_id, series_id)` and `program_key`. It then
  **fills them from each row's existing `source_record` JSON** in batches of 200
  (`series_id` falls back to the row's `record_id`; missing status → `draft`). `down()` drops only these columns.
- `App\Models\Cais\Concerns\SyncsRecordColumns` (used by `CurriculumPublication` and `CurriculumProposal`) is the
  **one place** that sets the columns: a `saving` event copies them from `source_record` before every insert/update,
  so they can never disagree after an Eloquent save (setting a column directly is overwritten by the JSON value).
  Raw `DB::table()` / `Model::query()->update()` calls skip model events; none exist for these tables.
- `ApprovalListService::listing()` filters with `WHERE status = ? AND program_key IN (...)` in SQL. It loads the other
  rows only for the programs (`course_id`s) in the result, which it still needs to hide replaced legacy drafts and to
  collect remarks from older versions.
- `Snapshots::all(?status, ?programKeys, ?courseIds)` takes optional SQL filters; `Snapshots::find()` reads the
  `status` column. The replaced-draft chain walk still reads the JSON (its `series_id` check treats "missing" differently).
- `ApprovalService` (next version: `WHERE series_id = ?`), `VersionService` (duplicate version: one `exists()` query),
  `RemovalService` (versions of a series: `WHERE series_id = ?`) use the columns.
- Tests: the new migration runs in `TestCase`, `CurriculumPublicationTest` and `CurriculumAccessTest`. Its simplified
  `curriculum_publications` table got the `course_id` column the real table requires.
  New `CurriculumRecordColumnsTest`: save → columns match JSON (proposal and publication, including a direct column
  change being overwritten); migration backfill of old rows, plus rollback; approval list runs `"status" = ?` and
  still hides a replaced draft.
- Docs: `docs/curriculum-erd.md`, `MD/Codebase_Explained.md`.

**Result:** 185 passed, 0 failed, 2 skipped.

**Applied to the developer's local CAIS database on Nov 16** (developer approved; their backup predates Step 2).
Previewed with `--pretend` first (only this migration was pending), then run with PHP 8.4:
`php artisan migrate --database=cais_migrations --path=database/migrations/cais` (642 ms).
Read-only check afterwards: `curriculum_publications` 41 rows, `curriculum_proposals` 8 rows, **0 rows** where the
columns differ from `source_record`. Other environments (e.g. production CAIS) still need the same migration.

**Later:** remove the duplicate JSON fields — see Step 7.

## Step 4 — One rule for "which programs can this chair see?"
`AccessScope::assigned()` uses the chair's department key live; `ApprovalListService::listing()` (line ~219)
uses `ProgramAssignment` rows saved at assignment time. They can disagree.
**Done when:** a new program added to a department shows up on both the catalog and Approval Status pages.

### Step 4 results ✅ DONE (Nov 16)
**What was wrong:** three places decided "which programs can this chair see?". The catalog (`AccessScope::assigned()`)
read the chair's department live, but the Approval Status list and `ProgramRequestService::colleges()` read the
`ProgramAssignment` rows saved when the chair was assigned. A program added to the department later showed in the
catalog but not on Approval Status. The new test failed on exactly that line before the fix.

**What changed**
- `AccessScope::assigned()` is the one rule (its logic is unchanged):
  department chairs → the program's departments in the inventory, live;
  chairs without a department → their explicit `ProgramAssignment` rows.
- New `AccessScope::programKeys(User)` lists every program the rule allows (one query for the assignment rows).
- `ApprovalListService::listing()` uses `programKeys()` instead of the saved rows.
- `ProgramRequestService::colleges()` uses `assigned()` (same result for chairs without a department; live for
  department chairs).
- `AccessManager` still writes `ProgramAssignment` rows; for department chairs they are only a snapshot for the admin
  access page (comment added).
- New `tests/Feature/CurriculumChairScopeTest.php`:
  - a fictional program added to the chair's department in an in-memory copy of the inventory (the real
    `clsu-programs.json` is untouched) shows on both the catalog and Approval Status;
  - a department chair can still open the program request they created (see below).
- Docs: `MD/19_Department_Program_Relationships.md`.

**Result:** 187 passed, 0 failed, 2 skipped.

**Checked: can a department chair still see a program request they created?**
- **The request itself: yes.** They can open their request page (tested with an approved request). Their college comes from their department
  (`colleges()` = their department's college), the same as before.
- **Curricula for the approved program: no (until Nov 23).** A requested program belonged to a college, not to a
  department. The rule for department chairs only looked at departments, so after approval the chair could not see or
  create curricula for the program they requested. This was already true before Step 4; both pages agreed on it.
  Since Nov 23 the program belongs to the requesting chair's department (answer below), and the test expects access.

**Question for the project lead** (asked Nov 16):
> "When a department chair requests a new program and OLOI approves it, which department should own that program?
> Should it automatically belong to the department of the chair who requested it, should the chair (or OLOI) pick
> the department when making the request, or should it stay with the whole college so every chair in that college
> can work on it?"

✅ **Answered Nov 23, 2026, and built:** the program belongs to the **requesting chair's department**, so the next
chair of that department inherits it, and Admin can change the department on the program request page. Migration
`2026_11_23_000001_add_department_to_program_requests.php` adds and fills `department_key`. Rules and files:
`MD/19_Department_Program_Relationships.md` ("Requested programs"); tests: `RequestedProgramOwnershipTest`, and the
`CurriculumChairScopeTest` check above now expects access. Design and plan:
`docs/superpowers/specs/2026-11-23-requested-program-ownership-design.md`,
`docs/superpowers/plans/2026-11-23-requested-program-ownership.md`.

## Step 5 — Speed up the catalog page (5a, hotspot fixes, 5f, 5e done Nov 17; 5g done Nov 22; 5b–5d only if needed)
Every request loads all curricula and subjects, then filters in PHP with nested loops
(`ImportStore::appendToCatalog`, `CatalogExplorer::decorate`, `filterCurricula`).
**Done when:** the catalog loads only the current page of results from the database.

### Plan agreed on Nov 16–17
- **5a** benchmark first, alone, with 100 / 300 / 1000 curricula (~60 subjects each). ✅
- **5e** next (load only the records being looked at: one curriculum, two compared, PDF download, URL checks).
  Needs no new table.
- **5b–5d** only if the numbers still need it, decided together after 5e:
  - 5b: a subjects table holding **only the parent record ID** (plus the subject's own fields) and a `JOIN` to the
    record for status/version/program. Do **not** copy those parent fields into the subject rows.
  - 5c: Subjects tab pages from SQL. 5d: Curricula tab from SQL.
- Decisions already made for 5b–5d: **paginate the Curricula tab** (20 per page, like Approval Status);
  "similar spellings" stays a PHP check on SQL-narrowed candidates; hiding replaced drafts uses a light query of
  related rows.

### 5a results (benchmark) and the hotspot fixes
**How it was measured:** a scratchpad PHPUnit test (not committed) seeds the in-memory SQLite test database with
fictional curricula (series of 1–3 versions, mixed statuses, ~10% open proposals, 60 subjects each) and times 8 pages
as a chair: median of 3 runs after a warm-up (1 run at 1000). The real MySQL server will differ; the trend matters.

**Profiling found the cost was PHP, not the database:** at 300 curricula, reading all rows and decoding the JSON
took 6 ms; `CatalogExplorer::decorate()` took 7.6 s of the 7.9 s request. Three spots did work that grows with
(records × records) or (records × subjects):
1. `CatalogExplorer::decorate()`: unit totals scanned **all subjects once per curriculum**
   (`collect($checklist)->where(...)->sum()`). Now one pass with the same `+` arithmetic.
2. `ImportStore::appendToCatalog()`: `proposal_id` searched **all records once per curriculum**. Now one pass that
   remembers the first proposal per series (same result).
3. `canView()` / `canCompare()` ran **one assignment query per record** (~2 per curriculum per page).
   New `AccessScope::viewChecker()` / `compareChecker()` apply the same rule with the rows loaded once per list
   (no stored cache, so nothing can go stale).

Tests added: `CurriculumExplorerTest::test_unit_totals_and_counts_match_the_per_curriculum_calculation` (new totals
equal the old calculation, including decimals, blanks, elective options and empty curricula) and
`CurriculumChairScopeTest::test_list_checkers_give_the_same_answers_as_the_single_record_checks` (~720 comparisons
across department chair, program-list chair, OLOI, admin and guest). Suite: **189 passed, 2 skipped.**

| Page | 100 before → after | 300 before → after | 1000 before → after |
|---|---|---|---|
| Curricula tab | 1.10 s → 0.38 s | 8.0 s → 1.07 s | 68.5 s → 4.1 s |
| Subjects tab p1 | 1.08 s → 0.37 s | 7.6 s → 1.02 s | 76.9 s → 4.0 s |
| Subjects keyword | 1.09 s → 0.34 s | 7.6 s → 0.89 s | 79.8 s → 3.1 s |
| Open one curriculum | 1.08 s → 0.31 s | 8.3 s → 0.93 s | 80.3 s → 3.2 s |
| Compare two | 1.38 s → 0.36 s | 7.7 s → 0.98 s | 85.5 s → 3.1 s |
| Subject history | 1.40 s → 0.38 s | 8.4 s → 1.18 s | 90.4 s → 4.2 s |
| PDF download | 1.73 s → 0.96 s | 8.5 s → 1.34 s | 88.7 s → 2.8 s |

Memory did not change (27 MB at 100, ~100 MB at 300, **260–340 MB at 1000**). At 1000 the "before" run hit the
512 MB test limit the first time it was attempted; the measurement lifted the limit to finish.

**What is left:** the remaining time and memory grow in a straight line with the catalog size, because every page
still builds and decorates every subject (60,000 at 1000 curricula). That is exactly what 5e (single-record pages)
and 5b–5d (list pages) would remove. The developer's local database has 49 curricula today.

### Re-plan and 5f results (Nov 17, later)
**Expected size (developer):** low hundreds of curricula. So the order is **5f → 5e → 5g**, and 5b–5d (a subjects
table and SQL paging) only if the numbers still need it.

**Re-measured first** (same method as 5a, after the day's changes; copies of the real BSIT curriculum, 68 lines each,
median of 3; in-memory SQLite, so a trend, not server times). At 300 curricula: Curricula tab 2.05 s, Subjects tab
1.73 s, open one curriculum 1.57 s, compare 1.64 s, Program of Study PDF 2.33 s, OLOI queue 0.05 s (already pages in
SQL), 338 MB. Profiling showed the cost was PHP repeating work, not the database (reading the rows took 7 ms):

| Step (300 curricula) | Before | Cause |
|---|---|---|
| `Snapshots::active()` | 168 ms | decoded every record's JSON |
| `record()` for every row | 154 ms | decoded the same JSON again (≈0.5 ms per full curriculum) |
| `viewChecker` | 120 ms | asked the same permissions for every record (≈0.15 ms each) |
| `filterSubjects` | 541 ms | sorted all 20,000 lines, rebuilding two key arrays per comparison, even with no filter |

**5f — four fixes, no behaviour change:**
1. `record()` remembers its result, keyed on the raw JSON and the four column fields, and rebuilds when any of them
   changes (`StoresRecordFieldsInColumns`). Test `RecordCacheTest`: every change shows up; editing the returned array
   doesn't leak into the next call.
2. `AccessScope::viewChecker`/`compareChecker` ask each permission once per list (`permissionAnswers()`), and
   `compareChecker` checks the Chair role once. The existing list-vs-single comparison test (`CurriculumChairScopeTest`,
   ~720 checks) still passes; the permission-name guard test now also reads `$can('…')`.
3. A status filter no longer re-runs all of `decorate()`: only "latest version" depends on which curricula are left, so
   it moved to `CatalogExplorer::markLatest()` (also called by `decorate()`). Test `MarkLatestTest`: same result as a
   second `decorate()` for every status.
4. Build only what the shown view needs:
   - `filterSubjects()` = `matchingSubjects()` (filter) + `sortSubjects()` (each line's key built once; test
     `SortSubjectsTest`: identical order to the old comparator on 400 lines with ties). The Curricula tab only needs
     which curricula matched, so only the Subjects tab sorts. Paging still runs on every tab, so the page number in the
     URL state is unchanged.
   - The opened curriculum's lines are picked out once (checklist and curriculum map); with nothing open, or no
     history asked for, the helpers get an empty list and return the same empty result without scanning every line.

**After 5f (300 curricula):** Curricula tab **0.93 s** (was 2.05), Subjects tab **1.07 s** (1.73), open one curriculum
**0.79 s** (1.57), compare **0.87 s** (1.64), Program of Study PDF **1.61 s** (2.33). Loading went 783 → 324 ms.
At 100 curricula every catalog page is now under 0.33 s. Suite: 264 passed, 2 skipped.

### 5e results (Nov 17)
**Finding while planning:** the opened-curriculum page always shows the total curriculum count (tab bar), and compare
lists every comparable curriculum in its dropdowns. Names, owners and "replaced draft" details live in the saved JSON,
so even a count means reading every record. Those pages therefore still **load** every record; what they can skip is
preparing and filtering every subject line. PDFs need only their own curriculum.
- **5e-1, PDFs load one series:** `CatalogRepository::loadSeriesOf($id)` runs the same code as `load()` on just that
  curriculum's series (`Snapshots::all(seriesIds: …)`, `SavedCurricula::addTo(…, $seriesIds)`). "Newer version" notes
  and remarks only look within a series, so the result is identical. `PdfSupport::approvedRecord()` uses it.
  - A separate method (not a `load()` parameter), because test fixtures override `load()`.
  - The series lookup runs inside the same `try` as the rest, so a database failure still gives 503 (found while
    testing: it first gave 500).
  - Test `PdfLoadsOneSeriesTest`: only that series is loaded; the record and its subject lines are **identical** to
    the whole-catalog way; 404 (unknown or not assigned), 403 (OLOI) and 503 unchanged.
- **5e-2, opened curriculum and compare prepare only their own subject lines:** `CatalogExplorer::decorate()` split into
  `decorateCurricula()` (every curriculum: names, counts, totals) and `decorateSubjects($data, $onlyCurriculumIds)`;
  `decorate()` is still both, so other callers are unchanged. `CatalogPageFactory::make()` prepares all curricula,
  checks the URL (it reads only raw subject fields, so a filter left in the URL still validates), then prepares subject
  lines only for the curricula on screen (`curriculaOnScreen()`: the opened one, or the two compared; all for lists).
  - **Accepted difference (developer, Nov 17):** with a curriculum open, a stale `page` in the URL state is no longer
    clamped to the hidden Subjects tab's page count; the Subjects tab still clamps it.
  - **Proof:** a throwaway test saved the rendered page (HTML and JSON, Chair and Admin) for 12 URLs before the change:
    lists, Subjects tab with filters and paging, history, opened curricula with filters in the URL, and compare. After
    the change all **48 snapshots were byte-for-byte identical** (security tokens blanked out).

**After 5e (300 curricula):** open one curriculum **0.45 s** (0.79 after 5f; 1.57 before), compare **0.46 s** (0.87;
1.64), Program of Study PDF **0.88 s** (1.61; 2.33), OAD Checklist PDF 0.52 s. The PDFs no longer grow with the
catalog: 0.97 s at 100 and 0.88 s at 300. Lists unchanged (Curricula tab 0.85 s, Subjects tab 1.02 s).
Suite: 268 passed, 2 skipped.

### 5g results (Nov 22): the Curricula tab shows 20 per page
- **What changed:** `CatalogPageFactory` cuts the filtered, sorted curricula into pages of 20 (`curriculaPage`, a
  `LengthAwarePaginator`). `curricula.blade.php` draws only that page and shows the numbered pagination bar inside the
  catalog card (new `.catalog-card-pagination` strip). `filteredCurricula` stays the full list, so the "N records"
  heading still counts every match.
- **No JavaScript change:** the catalog script already turns any `?page=` link into an in-page update. It already
  resets to page 1 on a filter, sort or tab change, and keeps the page when a curriculum is opened and closed. Both tabs
  share the URL's `page` number.
- **Page number check fixed:** the Curricula tab used to check `page` against the *Subjects* tab's page count
  (12 lines per page). Now `keepPageInRange()` checks it against the list on screen: curricula on the Curricula tab,
  subject lines elsewhere (unchanged for Subjects and compare). `page=99` shows the last real page.
- **With a curriculum open, the page number is kept as it is.** Only that curriculum's lines are prepared then
  (Step 5e), so checking the page against the list would have reset it to 1, and going back would land on page 1.
  Before this step it was checked against the opened curriculum's subject lines, which had the same effect.
- **What it does not do:** every curriculum is still loaded and prepared (the tab count, dropdowns and URL checks need
  them). This makes the page shorter and lighter to render, not the loading faster. SQL paging is 5b–5d, only if needed.
- **Tests:** new `tests/Feature/CurriculaTabPaginationTest.php`, written first (45 fictional curricula):
  - page 1 shows 20 rows, "Showing 1–20 of 45" and "45 records";
  - page 2 continues in the chosen order (21–40), and only those rows are drawn in the table;
  - "Z to A" starts page 1 at the end of the list;
  - `page=99` shows page 3 (41–45);
  - a filter matching 3 shows them with no pagination bar;
  - opening a curriculum at `page=3` keeps page 3.
  - The rendered-rows check was proven to fail when the view drew every row.
  - Full suite: 317 passed, 2 skipped (312 before, plus the 5 new tests). CSS rebuilt (`npm run build`).
- Docs: `MD/Codebase_Explained.md` (walkthrough A), `docs/curriculum-module.md` (Available views),
  `docs/design-reference.md` (November 22).
- **Checked in a browser (Nov 22, Chrome, Admin, 1440px and 375px):** 20 rows and "Showing 1–20 of 25"; Next loads
  page 2 in place (`page=2` in the URL); opening a curriculum from page 2 and clicking "All curricula" returns to
  page 2; on a phone the bar shows Previous / Next and "Page 1 of 2". No console errors.

**Next:** Step 5 is done unless the numbers need 5b–5d (decide together if the catalog grows well past the low hundreds).

## Step 6 — Clean up names and repeats ✅ DONE (Nov 17)
- Pagination template naming (Nov 17): renamed `tailwind.blade.php` to `numbered.blade.php` and
  `simple-tailwind.blade.php` to `previous-next.blade.php` under `resources/views/vendor/pagination/`.
  `AppServiceProvider` explicitly registers both defaults, preserving existing `links()` calls and markup.
- ✅ Split `ImportStore` (it saves, validates, and builds the catalog). Done Nov 17, code moved without changes:
  - `Validation/ChecklistRows` now holds the row checks: `validate()` (was `validateRows()`),
    `validateUnfinished()` (was `validateUnfinishedRows()`) and the `FIELDS` constant.
  - `Catalog/SavedCurricula::addTo()` (was `ImportStore::appendToCatalog()`) builds catalog lines from saved records.
  - `ImportStore` keeps only saving: the PDF preview, `save()`, `saveManual()` and the metadata rules.
  - Both new classes are injected through constructors (Step 8 item 4), as are their users: `ImportStore`,
    `Publisher`, `ProposalStore`, `RevisionService` and `CatalogRepository`. Tests: 189 passed, 2 skipped (unchanged).
- ✅ Rename `Models\Curriculum\ProgramRequest` (clashes with the form request of the same name). Done Nov 17:
  the model is now `Models\Curriculum\RequestedProgram`, and the form check keeps the name `Http\Requests\Curriculum\ProgramRequest`.
  The table (`curriculum_program_requests`), the `program_request_id` columns, `ProgramRequestService` and the URLs are
  unchanged, so no migration was needed. Variables that held the model under the name `$request` are now `$requestedProgram`.
  Tests: 189 passed, 2 skipped (unchanged).
- ✅ Define the curriculum ID pattern once instead of 14 regex copies. Done Nov 17:
  - `Validation/CurriculumId` holds `PATTERN` (for routes) and `REGEX` (for `preg_match()` and `'regex:'` rules).
  - The curriculum module's route group in `routes/web.php` applies `->where(['curriculum' => CurriculumId::PATTERN])`
    once, replacing 7 per-route copies. `Route::pattern` was **not** used on purpose: it would apply app-wide, and
    this module will be merged into CAIS.
  - The 7 code copies (`ReviewManagement`, `VersionService`, `RemovalService` ×2, `RemovalRequest`,
    `ReviewManagementRequest`, `Publisher`) use the constant. `Publisher` changed from `^…$` to the stricter `\A…\z`
    like the others (no visible effect).
  - Checked that all 7 `{curriculum}` routes still carry the pattern. Tests: 189 passed, 2 skipped (unchanged).
- ✅ Use one flash key for success messages instead of `curriculum-imported` for everything. Done Nov 17:
  - Every success message now uses `curriculum-success`, replacing `curriculum-imported` (6 controllers),
    `access-saved` (`AccessController`) and `program-message` (`ProgramController` ×2).
  - The only error flash, `curriculum-removal-error`, is now `curriculum-error`.
  - The `curriculum-` prefix avoids clashes with other CAIS modules after the merge. Each page keeps its own
    message box and styling; only the key changed.
  - Tests check the key on all three pages: the catalog (`CurriculumRemovalTest`), access (`CurriculumAccessTest`)
    and program requests (`CurriculumProgramRequestTest`).
  - New test `test_failed_html_removal_shows_the_error_on_the_catalog` covers the error path, which had no test before.
  - Tests: 190 passed, 2 skipped.

## Step 7 — Remove the duplicate JSON fields ✅ DONE (Nov 17; migration applied to the local CAIS DB)
Since Step 3, `approval_status`, `version`, `series_id` and `program_id` exist both in `source_record` and as columns,
kept equal by `SyncsRecordColumns`. About 146 reads in 25 files still use the JSON copies.
Move those reads to the columns (gradually; Step 5 moves the catalog), then make the columns the source of truth:
write them directly, stop storing the four fields in `source_record`, and remove or invert the `saving` sync.
**Done when:** the four fields are stored only in columns and no code reads them from `source_record`.

### Step 7 results (code done Nov 17; migration applied to the developer's local CAIS database on Nov 17)
**Applied Nov 17, 2026** at the developer's request, in the same run as
`2026_11_17_000002_create_curriculum_oad_details` (batch 6):
`php artisan migrate --database=cais_migrations --path=database/migrations/cais` (254 ms).
- Afterwards, the 26 live publications read back with status, version and program from the columns.
- Rollback, if ever needed: `down()` writes the four fields back into `source_record` from the columns.
The approach changed from the plan above: instead of editing ~146 array reads, the change sits at the one place
rows are read. That also removed the dependency on Step 5. The other ~135 reads work on arrays and needed no changes.
- **Reading:** `App\Models\Cais\Concerns\StoresRecordFieldsInColumns` (replaces `SyncsRecordColumns`) gives both
  models `record()`. It returns `source_record` plus `approval_status`, `version` and `program_id` from the
  columns. `series_id` is added only when it differs from the row's own `record_id`, so a curriculum that starts its
  own series keeps the old shape (`Publisher` rejected a V1 record with any `series_id`; since Nov 22 only one that
  names another curriculum's series, see Step 8 item 3). All ~33 `->source_record` reads in
  app code and 2 views now use `record()`; only writes still use `source_record`.
- **Writing:** unchanged for callers. On save, any of the four fields present in the array moves into its column
  and is removed from the JSON. A missing field leaves its column unchanged, so a save that does not mention the
  status cannot reset it. The columns are now the source of truth: setting one directly is kept.
- **Status can never be null** (developer's rule): a null `approval_status` in the array, or `$model->status = null`,
  throws a `LogicException` and nothing is saved. New rows without a status still default to `draft`.
- **Migration** `database/migrations/cais/2026_11_17_000001_remove_column_fields_from_source_record.php`:
  - It checks every row first. If any row's JSON differs from its columns, it changes nothing and lists the record IDs.
  - Then it removes the four fields from `source_record`. `down()` writes them back from the columns.
  - The code works before and after the migration: `record()` ignores leftover JSON copies, and the next save of a
    row removes them anyway.
- **Tests:** `CurriculumRecordColumnsTest` was rewritten. It now covers:
  - the JSON has no copies after a save, and `record()` adds the fields back;
  - a save without the status keeps it;
  - null status rejected three ways: through the array, directly on the column, and on a new row;
  - the migration up/down;
  - the migration refusing mismatched rows.

  Tests that read raw `->source_record` now use `record()`. `assertSameRecord()` in `TestCase` compares records
  strictly but ignores top-level key order, because `record()` adds the four fields at the end.
  Result: 194 passed, 2 skipped.
- **Docs:** `docs/curriculum-erd.md`, `MD/Codebase_Explained.md`.

---

## Step 8 — Close the gaps with the CAIS Technical Standard ✅ DONE (item 3 continues only when a service is changed anyway)
Checked against `MD/guidelines/CAIS_Technical_Standard.md` on Nov 16. Already met: Laravel 10/MySQL, page factories,
`ModuleResponse` API Resource, public ES-module JS, promise-based `fetch`, no Livewire, tests, query binding,
safe file uploads, `$fillable` on models. Gaps, in order:

1. **Auth in Services, fewer *duplicate* checks.** The CAIS standard says role logic belongs in Services and
   redundant route checks should be reduced. But `MD/guidelines/04-security-and-validation.md` (formerly `06-security-guide.md`) also requires role middleware
   on protected/admin routes. Both are satisfied like this:
   - **Routes keep one coarse role/permission guard** per route group (for example `can:curricula.manage-access`
     on admin routes). Do not remove these.
   - **Record-level checks** (this program, this owner, this status) live only in `AccessScope`, called from the
     service. Remove copies of the same record check that are repeated in controllers or in several services.
   Prove nothing got looser with the existing access tests (`CurriculumAccessTest`) for every role.

   ✅ **Item 1 done Nov 17.** Route guards are unchanged. Repeated record checks were removed:
   - **Revision save:** `RevisionController::revise()` no longer calls `Gate::authorize('edit-curriculum')`.
     `RevisionService::save()` checks `canEdit` once, on the locked row.
   - **Create (`canCreate`):**
     - `EntryRequest::metadata()` and `ImportRequest::submission()` no longer check it.
     - Every save is checked once in `ProposalStore::stage()`, and working drafts in `WorkingDraftStore`.
     - The PDF preview had no service check at all (it relied on the form request), so `ImportStore::preview()`
       now checks once, before the PDF is read or stored. `AccessScope` is constructor-injected.
   - **Hidden third copy:** `ProgramManifest::selectionRules()` used to accept only the chair's assigned programs,
     so an unassigned program got 422 "The selected program is invalid." before any access check.
     - It now checks only that the program/major exists (developer's choice, Option 1). A tampered request now
       gets 403 from the service.
     - The dropdowns still list only the chair's programs (`entryOptions()`, unchanged; also used read-only by
       `GET /curricula/majors`).
   - **`EntryService`** now passes HTTP errors through (`HttpExceptionInterface`, like `ValidationException`),
     so that 403 is not turned into the generic "could not be saved". This also lets `ProposalStore`'s existing
     409 ("This curriculum was deleted") reach the user, instead of the generic message.
   - **Side effect:** the access check now runs after input validation. A refused user who also sends invalid
     input sees the 422 first. They still cannot save.
   - **Not repeats, so kept:**
     - `RevisionService`'s check on the series' open proposal, and `ProposalStore`'s check on an already-saved
       retry, are both about a different record.
     - `ApprovalService` uses `canView` then `canSubmit`.
     - The permission checks in `AccessManager` and `ApprovalListService` protect non-HTTP callers.
   - **Tests:** new `CurriculumRecordAccessTest` covers 5 paths from a chair not assigned to the program:
     manual save, PDF extract, PDF import save, revision save and working-draft save. Each asserts exactly 403,
     no proposal row, no working draft, and nothing written to `curriculum-imports/sources` or `drafts`.
     - Written first: import save and revision save already gave 403. Manual save and extract gave 422 because of
       the hidden copy.
     - `CurriculumAccessTest` now expects 403 (not 422) for a draft in a program outside the chair's department.
     - `NativeCurriculumTest`'s partial mock of `ImportStore` now runs the real constructor.
     - Result: 199 passed, 2 skipped.
2. **Policies, not only Gates.** Gates live as closures in `AppServiceProvider` and there are no Policies, because
   records were arrays. Now that records are rows (Step 3), add a `CurriculumPolicy` for `CurriculumProposal` /
   `CurriculumPublication` (view, edit, submit, download) that calls `AccessScope`. Register it in `AuthServiceProvider`.

   ✅ **Item 2 done Nov 17.**
   - **`app/Policies/CurriculumPolicy.php`:**
     - Its `view`, `edit`, `submit` and `download` take a `CurriculumProposal`/`CurriculumPublication` model
       (read through `record()`) or a record array, and only forward to `AccessScope`.
     - It is registered for both models in `AuthServiceProvider`.
   - **The three record Gates** in `AppServiceProvider` (`edit-curriculum`, `submit-curriculum`,
     `download-curriculum`) are no longer closures. They point to the Policy methods
     (`Gate::define('edit-curriculum', [CurriculumPolicy::class, 'edit'])`).
     - Blade's `@can('edit-curriculum', [$record])` on catalog arrays is unchanged.
     - Making the views use models belongs to item 3.
   - **The coarse Gates stay closures:** `access-curricula`, `import-curricula` and `manage-curriculum-drafts`
     are about the user, not a record.
   - **Calls switched to the model form:** `RevisionService::editingRecord()` (two calls) now uses
     `Gate::forUser($actor)->authorize('edit', $model)`.
     - `ChecklistPdf` keeps the named Gate, because it works on a catalog array, not a model.
   - **Tests:** new `CurriculumPolicyTest`:
     - 5 roles: admin, OLOI, department chair, program-list chair, chair with revise permission.
     - 16 real proposal/publication rows: two programs, four statuses, mixed owners.
     - It asserts that the Policy (model form) and the named Gates (array form) give exactly `AccessScope`'s
       answer for view/edit/submit/download: 644 checks, with both allowed and refused answers present.
     - Guests are refused.
     - Full suite: 200 passed, 2 skipped.
3. **DTOs instead of plain arrays.** DTOs exist in `app/Data/Curriculum`, but curriculum records still move between
   layers as `array $record`. Introduce a typed record DTO (or use the models from Step 3) for service method
   parameters and return values. Do this gradually, one service at a time.

   🔶 **Item 3, first slice done Nov 17** (the rest is gradual, one service at a time):
   - **New DTO `app/Data/Curriculum/CurriculumRecord.php`:**
     - Typed, read-only fields: `id`, `programId`, `status`, `version`, `seriesId`, `isProposal`,
       `proposalOwnerId` and `removedAt`. All other fields stay in `data`.
     - Built with `fromArray()`, `fromModel()` (through `record()`) or `from()` (either form); `toArray()` turns
       it back. Its defaults match the old array reads (missing status = `draft`, missing series = own ID, empty
       `removed_at` = not removed).
   - **First service: `AccessScope`.** Its record methods (`canView`, `canEdit`, `canSubmit`, `canDownload`,
     `canCompare`, `viewChecker`, `compareChecker`) accept `CurriculumRecord|array` and read typed properties.
     - No caller had to change.
     - The owner rule is now one private method (`ownsProposal`) instead of two copies.
     - A record with no program is "assigned to no one". Before, it would have caused a PHP type error.
   - **`CurriculumPolicy`** passes a `CurriculumRecord` built from the model.
   - **Tests:**
     - New `tests/Unit/CurriculumRecordTest.php`: round-trip, defaults, type conversion, `from()`.
     - `CurriculumChairScopeTest` and `CurriculumPolicyTest` now also check that the DTO and the array give the
       same answer for every role and record.
     - Full suite: 204 passed, 2 skipped.
   - **Next slices** (each separately): `Remarks::collect`, `ProposalStore::validateSubmission`,
     `Publisher::plan`/`checkRevision`. Blade views and catalog arrays come after Step 5's remaining work.

   ✅ **Item 3, second slice done Nov 22, and the item closed** (developer's choice):
   - **Why only `checkRevision`:**
     - `Remarks::collect` and `ProposalStore::validateSubmission` mostly read fields the DTO does not type: approval
       history, remarks, subjects, outcomes and the map. Converting them would only turn `$record['x']` into
       `$record->data['x']`.
     - `Remarks::collect` also builds the Admin review token, which must stay byte-for-byte identical.
     - `Publisher::plan` stays on arrays: its validator must see a missing field as missing, and the DTO fills in
       defaults.
     - **Rule from now on:** move a service to `CurriculumRecord` only when it is being changed anyway (like the long
       lines in item 5).
   - **`Publisher::checkRevision`** now takes `CurriculumRecord|array`. It reads `version`, `seriesId`, `programId`
     and `id` as typed fields; `revision_of`, `approved_proposal`, `base_version` and `source` come from `data`. Its
     only caller, `publish()`, still passes the array. Two long lines were wrapped.
   - **One behaviour change (option A, developer, Nov 22):** a new curriculum (V1) whose `series_id` is its **own**
     ID is now accepted. Before, any `series_id` key was refused. The DTO cannot tell "no `series_id`" apart from
     "`series_id` = own ID"; both mean "starts its own series", which is also how `record()` reads saved rows. A V1
     that names **another** curriculum's series, or has `revision_of`, is still refused.
   - **Tests:** new `tests/Feature/PublisherRevisionRulesTest.php`. None of `checkRevision`'s five refusal messages
     had a test before.
     - Each rule is checked next to the closest accepted record:
       - a V1 claiming another series, or naming a parent;
       - a revision with an unknown parent, no series, another series, another program, a skipped version or a
         changed source;
       - a version that already exists in the series;
       - an approved proposal with the wrong next version;
       - an approved proposal with another program, a changed source, an older base version or another series.
     - The 5 rule tests passed against the old code as well (same rules). The option-A test failed before the
       change and passes after it.
     - Full suite: 323 passed, 2 skipped (317 before, plus the 6 new tests).
4. ✅ **SOLID / dependency injection** (done Nov 17, Step 10 item 5c). Replace `app(SomeService::class)` calls (about 111) with constructor injection,
   one class at a time. This makes classes testable and shows their dependencies at the top.
5. ✅ **PSR-12 line length** (done Nov 17, Step 10 item 5e). About 48 lines exceed 160 characters (PSR-12 soft limit is 120). Run `vendor/bin/pint`,
   then wrap remaining long lines by hand. Do this last so it doesn't create noisy diffs during other steps.
6. **Rate limiting by user, not only IP.** `curriculum-extract` and `curriculum-save` limit by `$request->ip()`.
   On a campus network many users share one IP. Limit by user ID when signed in, IP as fallback.

   ✅ **Item 6 done Nov 22.**
   - **What was wrong:** two Chairs on the same campus IP shared one limit. If one Chair extracted 5 PDFs in a
     minute, the other Chair's first extraction got "Too many requests".
   - **What changed:** `curriculum-extract` (5 per minute) and `curriculum-save` (30 per minute) in
     `AppServiceProvider` now count by `$request->user()?->getKey() ?? $request->ip()`, the same rule as
     `curriculum-preview`. The limits, routes and error message are unchanged.
   - Every route using these limiters is behind sign-in, so the IP fallback only matters if that ever changes.
   - The `throttle:20,1` download limits needed no change: when a limit is given as numbers, Laravel already
     counts per signed-in user.
   - **Tests:** new `tests/Feature/CurriculumRateLimitTest.php`.
     - Written first. For both PDF extract and save, one Chair uses up the limit and gets 429, and a second Chair
       on the same IP still gets through. Before the fix, the second Chair got 429.
     - A request with no signed-in user is counted by its IP. This already passed before the fix and guards the
       fallback.
     - Full suite: 312 passed, 2 skipped (309 before, plus the 3 new tests).
   - Docs: `MD/Codebase_Explained.md` (rate limits line).

### Questions for the project lead (from the standard)
- The standard says **Bootstrap for RIC/RA** and **Tailwind for Students/Faculty**. This module's users are
  Department Chairs, OLOI, and Admin. Which design applies to them? (The module currently uses Tailwind only.)
  (Developer's understanding, Nov 17: no RIC users are expected, so this mainly concerns RA, if any.)
  ✅ **Answered Nov 23, 2026:** Tailwind for Chairs, OLOI and Admin. Nothing changes; the module already uses Tailwind only.
- The standard's **Migrations** section is empty. Are there CAIS rules for migration naming, connections,
  or rollbacks? (This module has two migration folders: `database/migrations` and `database/migrations/cais`.)

---

## Step 9 — Match the CAIS directory conventions ✅ DONE (Nov 17, Step 10 item 5; item 4 Nov 25)
On Nov 17 the guidelines gained conventions taken from the old CLSU-CAIS prototype's folder layout (only where
they agree with the Technical Standard): role folders, `tbl_` host-table models, grouped routes, grouped Blade
components and method docblocks. New code follows them already; these items bring the existing code in line.
Do each item separately, with the full test suite before and after.

1. ✅ **Group the routes in `routes/web.php`.** (`04-security-and-validation.md`, "Route groups")
   - Today it is one flat list with long inline middleware and fully qualified class names
     (`\App\Http\Controllers\Curriculum\Admin\ReviewManagementController`).
   - Import every controller at the top.
   - Group routes with `Route::middleware([...])->prefix('curricula')->name('curricula.')->group(...)`, with
     sub-groups for routes that share a guard (for example the admin `can:curricula.manage-*` routes).
   - **Must not change:** URLs, route names, the guard on each route, and its `throttle:` limiter.
   - Check with `php artisan route:list` before and after; the two lists must match.
2. ✅ **Move shared Blade components into type folders.** (`05-frontend-ui.md`, "Components and partials")
   - Today the 7 components sit directly in `resources/views/components/`.
   - Generic UI goes under `ui/{buttons,forms,data-display,layout,notifications}/`. Module-specific pieces go
     under `curriculum/`: `curriculum-status` → `curriculum/status`, `curriculum-workspace` →
     `curriculum/workspace`, and so on.
   - Moving a file changes its tag (`<x-curriculum-status>` → `<x-curriculum.status>`), so update every usage in
     the same change and search for the old tag names afterwards.
   - Check the class-based components in `app/View/Components/` too.
3. ✅ **Add the missing method docblocks.** (`02-coding-standards.md`, "Formatting")
   - Every public method on controllers, services, models and DTOs gets a one-line docblock.
   - Do it one folder at a time (controllers, then each `Services/Curriculum/{Domain}`, then models and `Data`).
     Combine it with Step 8 item 5 (Pint/line length) where they touch the same files, so the diffs stay small.
   - Comments only; no behaviour changes.
4. ✅ **Role folders after the role split.** (Nov 25; `02-coding-standards.md`, "Directory layout")
   - The Nov 25 role split (`MD/31_Roles_and_Permissions.md`) turned `ADMIN` into two roles, so `Admin/` no longer
     said whose files it held, and some files sat under a role that no longer matched who uses them.
   - New `Controllers/Curriculum/SuperAdmin/`: `AccessController` and `VersionController` (from `Admin/`), and
     `RemovalController` (from `Shared/`: only `curricula.remove` reaches it, which only one role ever had).
   - `Admin/` renamed `OadAdmin/`: `OadDetailsController`, `ReviewManagementController`.
   - View `curriculum/admin/access/index.blade.php` → `curriculum/super-admin/access/index.blade.php` (screen name
     `curriculum.super-admin.access.index` in `PageFactory::access()` and `views/index.blade.php`). The OAD Admin
     has no page of its own, so there is no `oad-admin/` views folder.
   - `Oloi/` stays and covers both OLOI roles (the OLOI Viewer has no screens of its own).
   - New rule in the guideline: a file goes in the folder of the role whose job it is; the Super Admin also doing
     that work does not make it `Shared`.
   - Stale "Admin" comments in `routes/web.php` and the moved controllers now name the role.
   - **Unchanged:** every URL, route name, guard and throttle. `route:list` before and after: the same 42 routes;
     only the six controller class names differ.

## Step 10 — Make the codebase easier to understand (from the Nov 17, 2026 review)
The Nov 17 review found the code safe but inconsistent, and the developer guide out of date. Items, in the agreed
order; each is explained to the developer and approved before it starts:
1. ✅ **Rewrite the developer guide** (`MD/Codebase_Explained.md`). Done Nov 17.
2. ✅ **Renames so names tell the truth:** `ChecklistPdf` → Program of Study names; the two `ApprovalController`
   classes (`Oloi\` queue vs `Shared\` action); move `OadDetailsService` out of `Export/`. Done Nov 17.
3. ✅ **One status list and one shared lookup:** a status list instead of ~100 hand-typed
   `'approved'`/`'draft'`/`'submitted'`/`'returned'` strings; a model query for "this record, not removed"
   (repeated in 8 services); one rule for "official versions of a series" (3c). Done Nov 17.
4. ✅ **One reply helper and one permission rule:** the copy-pasted "JSON or redirect" block in 4 controllers
   (and mixed 302/303 redirects); `hasPermissionTo` (throws when a permission is not seeded) vs `checkPermissionTo`.
   Done Nov 17.
5. ✅ Then the remaining Step 8 and Step 9 items. Done Nov 17 (results below).

### Item 1 results (Nov 17)
- `MD/Codebase_Explained.md` went from ~1,100 lines to ~400, in two parts:
  - **Part 1, start here:** who uses the module, a picture of a curriculum's life (draft → submitted →
    returned/approved → next version), a glossary of the module's own words (proposal, publication, series,
    version, active, removed, working draft, OAD details…), how one click travels, and five walkthroughs with the
    exact files in order (open the catalog, save a curriculum, submit/approve, edit → next version, PDFs).
  - **Part 2, reference:** folder map, access rules, where to change things, when something breaks, settings,
    commands, tests, CAIS integration, general Laravel/PHP terms.
- **Removed:** dated change notes (Oct 22, Nov 2, Nov 9, Oct 24) and stale descriptions:
  - JSON file storage (removed Nov 16);
  - the class `CatalogPage` (now `CatalogPageQuery`);
  - view and JS files that no longer exist (`curriculum/explorer.blade.php`, `explorer.js`, `entry.js`);
  - "publish when database catalog mode is enabled" (saves now create proposals; publication happens on approval).
  The previous text is in git history (`git show 7d45fd5:MD/Codebase_Explained.md`).
- Kept and re-checked against the code: the integration table, where-to-change and troubleshooting tables, the
  access rules, the pagination and OAD notes.
- `AGENTS.md` now points to section 5 (walkthrough B) instead of the old sections 9 and 10.
- Documentation only; no code changed.

### Item 2 results (Nov 17) — names only, no behaviour change
Done as three separate steps, each followed by the full suite and a `route:list` comparison.
- **2a, Program of Study names:**
  - `Export/ChecklistPdf` → `Export/ProgramOfStudyPdf`; `Export/PdfPageFrame` → `Export/ProgramOfStudyPageFrame`.
  - Views: `catalog/pdf` → `catalog/program-of-study-pdf`, `catalog/pdf-table` → `catalog/program-of-study-table`,
    `catalog/oad-pdf` → `catalog/oad-checklist-pdf`.
  - `CatalogController::download()` → `downloadProgramOfStudy()`.
  - Route names `curricula.download` → `curricula.download.program-of-study` and `curricula.download.oad` →
    `curricula.download.oad-checklist`. **URLs unchanged** (`/curricula/{id}/download`, `…/download/oad-checklist`).
  - `MD/23_Approved_Checklist_Downloads.md` → `MD/23_Approved_PDF_Downloads.md`; links updated in MD/24–26, the guide,
    `docs/curriculum-module.md` and `docs/design-reference.md`.
  - Also fixed a stale sentence in `docs/curriculum-module.md` ("All existing roles can download"; OLOI cannot since Nov 17).
- **2b, approval controllers:** `Oloi\ApprovalController` → `Oloi\ApprovalQueueController` (OLOI's queue) and
  `Shared\ApprovalController` → `Shared\ApprovalActionController` (submit/approve/return). The `as OloiApprovalController`
  alias in `routes/web.php` is gone. Route URLs, names and guards unchanged.
- **2c:** `Export/OadDetailsService` → `Publication/OadDetailsService` (OAD details belong to an approved version;
  `Export/` now only builds PDFs).
- **Checks:** 242 passed, 2 skipped after each step (same as before). `route:list` differed only in the two download
  route names (2a) and the two controller class names (2b). No old name is left in `app/`, `routes/`, `resources/`,
  `tests/` or `config/`. The regenerated BSIT OAD Checklist has exactly the same text as before the renames.
- Older history entries above still use the old names on purpose.
- Not changed: `ImportStore::preview()`'s check for old backup JSON files is deliberate (it keeps old IDs reserved).

### Item 3 results (Nov 17)
Developer's choices: **constants, not an enum** (statuses travel as plain strings in columns, arrays, JSON and Blade;
matches `Roles`), and do 3c after 3a and 3b.
- **3a, one status list:** new `Services/Curriculum/Approval/ApprovalStatus` with `DRAFT`, `SUBMITTED`, `RETURNED`,
  `APPROVED`, `LABELS` (moved from `Catalog/ListService::STATUSES`, same order and wording) and `of($record)`
  (a missing status means draft).
  - About 110 hand-typed statuses in 26 PHP/Blade files now use the constants; the 15 `?? 'draft'` fallbacks use `of()`.
    Program requests use the same constants (same four statuses, same meaning).
  - Blade views import the class with `@use(...)` on their first line.
  - The fallbacks `?? ''` and `?? 'draft'` were both turned into `of()`; for comparisons with approved/returned they
    give the same answer.
  - **Visible changes (approved):** the catalog summary card says "For Approval" (was "For approval"), and the status
    badge shows an unexpected status as-is instead of "Draft". The badge writes its CSS class names in full so
    Tailwind keeps them.
  - **Guard test** `tests/Unit/NoHandTypedStatusesTest.php` fails if anyone types a status by hand in `app/` or
    `resources/views/` outside `ApprovalStatus`.
- **3b, "not removed":** `Models/Cais/Concerns/CanBeRemoved` adds `->notRemoved()` to `CurriculumPublication` and
  `CurriculumProposal`. All 16 `whereNull('removed_at')` in services use it, and so does `CurriculumProposal::open()`.
- **3c, one "official version" rule:** "approved, or approved then reset to draft (`approval_reset_at`)" was written
  4 times (`ApprovalService` numbering, `Publisher::checkRevision`, `RevisionService::save`, and negated in
  `Snapshots::supersededDrafts`).
  - Now `ApprovalStatus::isOfficialVersion($record)` (works on proposals and publications) and
    `CurriculumPublication::officialVersions($courseId, $seriesId)` (not removed, this series, official).
  - Two copies used to find the series in PHP (`$record['series_id'] ?? $record['id']`) and one in SQL
    (`series_id` column). Same answer: the column is always filled, with the row's own ID for a series' first version.
  - New test: editing an older version is refused while a newer approved **or reset** version exists, and allowed once
    that version is removed. This path had no test before.
- **Tests:** 254 passed, 2 skipped (242 before; +12 new: `ApprovalStatusTest`, `NoHandTypedStatusesTest`,
  `CurriculumStatusBadgeTest`, `NotRemovedScopeTest`, `OfficialVersionsTest`). Existing approval, numbering and
  revision tests pass unchanged.

### Item 4 results (Nov 17)
Developer's choices: 303 for all save redirects, and `can()` as the one permission style.
- **4a, one reply after a save:** trait `app/Http/Controllers/Curriculum/RespondsAfterSaving` with
  `curriculumUrl($id)` (the catalog with that curriculum open, `scope=all`), `saved()` (JSON with `redirect` for
  JavaScript, 303 for forms) and `savedRedirect()` (303 only). Both remember the message under `curriculum-success`.
  - Used by 11 methods: `VersionController`, `OadDetailsController`, `ReviewManagementController`, `RemovalController`,
    `EntryController` (manual and PDF saves), `RevisionController::revise`, `AccessController`,
    `ApprovalActionController`, `ProgramController` (save and transition). Each reply is now 1–3 lines.
  - **Kept on purpose:** removal's error path, and the "back to where you were" links of removal and review
    management. `AccessController`, `ApprovalActionController` and `ProgramController` stay **redirect-only**
    (`savedRedirect`), now 303 instead of 302. Tests post the approval form as JSON and expect a redirect, so making
    them answer JSON would have changed their contract; that was not part of the approved plan.
  - Small differences: the 3 admin JSON replies now also remember the message (like the others did); entry and
    revision JSON replies carry the same text as the flashed message; links always add `scope=all`, which the catalog
    tab already assumed.
- **4b, one permission style:** all 28 `hasPermissionTo()`, 2 `checkPermissionTo()` and 5 `hasAnyPermission()` calls
  are now `can()` / `canAny()`, matching `can:` on routes and `@can` in Blade. None of them crash on a permission
  that is not seeded yet.
  - The two extra permissions moved from the seeder into `Roles::EXTRA_PERMISSIONS`; `Roles::allPermissions()` lists
    every name.
  - Guard test `tests/Unit/PermissionChecksTest.php`: fails on `hasPermissionTo`/`checkPermissionTo`/
    `hasAnyPermission`, and on any `curricula.*` permission name used in routes, Blade or PHP that `Roles` doesn't
    list (so typos are caught at test time instead of silently denying).
  - Cost: `can()` goes through Laravel's Gate, about 0.03 ms more per check (10,000 checks: 1.66 s vs 1.31 s).
  - **Finding for Step 5:** a permission check costs ~0.13 ms by itself, and the catalog repeats the same few checks
    for every record (`AccessScope::viewChecker`). Checking them once per list would save far more than `can()` costs.
- **Tests:** 260 passed, 2 skipped (+6 new: `SavedResponseTest`, `PermissionChecksTest`). The access tests
  (`CurriculumPolicyTest`, `CurriculumChairScopeTest`) give the same answers as before.

### Item 5 results (Nov 17) — remaining Step 8 and Step 9 items, no behaviour change
Done as five separate parts, each followed by the full suite (260 passed, 2 skipped every time; JavaScript 59/59).
- **5a, grouped routes (Step 9.1):** `routes/web.php` imports every controller and groups routes by feature
  (`prefix('curricula')->name('curricula.')`, sub-groups for shared guards and throttles), with short comments.
  A script listing every route's method, URL, name, controller, guards (sorted) and URL patterns gave **identical**
  output before and after (36 routes).
- **5b, component folders (Step 9.2):** `curriculum/` for module pieces (`<x-curriculum.status>`, `.remarks`,
  `.workspace`, `.scripts`) and `ui/forms/` (`field-error`, `searchable-select`), `ui/notifications/`
  (`confirmation-dialog`). Class components moved to `App\View\Components\Curriculum\Scripts` and
  `App\View\Components\Ui\Forms\SearchableSelect`. All tags updated (no old tag left); Tailwind still scans the
  moved files (`@source "../**/*.blade.php"`). Docs and the guideline examples use the new tags.
- **5c, dependency injection (Step 8.4):** 75 `app(X::class)` lookups in 16 services/factories became constructor
  parameters. **Kept on purpose (28):** Form Requests (Laravel builds them specially), the Gate closure in
  `AppServiceProvider`, and the `AccessScope` ↔ `ProgramManifest`/`ProgramRequestService` lookups (they depend on
  each other, which constructors cannot do; commented in both classes). `ProgramManifest` is `scoped`, so injection
  gets the same per-request instance as before.
  - Three tests built a service before swapping in a fake (or built `CatalogRepository`/`ImportStore` with the old
    arguments); they now create the fake first or pass every constructor argument.
- **5d, docblocks (Step 9.3):** every public method on controllers, services, page factories, DTOs and models
  (about 130) has a one-line explanation. Form Requests' standard `rules()`/`authorize()` and framework files
  were left, as the guideline lists only controllers, services, models and DTOs.
- **5e, formatting (Step 8.5):** Pint (`pint.json`, PSR-12) run on `app/`, `routes/`, `tests/` and the seeders, not
  on already-applied migrations. All **50 PHP lines over 160 characters** were wrapped by hand (long messages split
  into joined strings with the same text, long signatures one parameter per line). One four-level nested `?:` in
  `PlanProgramImport` became an equivalent `match (true)`. 281 lines between 121 and 160 characters remain
  (PSR-12's soft limit; wrap them when the code is next touched).

## Local data cleanup ✅ DONE (Dec 6, 2026; developer's local database only)
Approved by the developer on Dec 6. Backup first: `storage/app/backups/2026-12-06-before-cleanup/` (MySQL dump of the
eight curriculum tables, a copy of `curriculum-access.sqlite`, and a zip of `curriculum-imports/records` and `sources`).
Done with one-off scripts (not committed), each database pass in one transaction after a dry run.

**Deleted**
- 13 CAIS curricula with no module record (`tbl_curriculum` ids 1–13, Oct 19–20, left by the old `curriculum:publish`
  tests; duplicates such as Agriculture ×4 and BSIT ×3), with their version and subject rows.
- All 18 withdrawn (removed) curricula, fully: 15 publications and 3 proposals, their 15 CAIS curricula, 65 change-log
  lines and 1 semester note. Also the 2 official proposal rows that had become two of those publications (BSIT).
  - Mostly tests and wrong uploads ("FOODTECH TEST W ELECTIVES", "BSAC-/BABA-Marketing Mngt", a "BSFT_2024" under
    Fashion Designing), plus Agribusiness, Hospitality, Biology–Botany, Textile and Fashion Technology.
  - 5 of them were earlier versions of the live BSIT and Food Tech curricula. Accepted side effects: 19 lines left
    those two change logs, and the editor no longer locks subject codes based on those withdrawn versions
    (`RevisionService::approvedSubjects()` finds no approved parent).
- The test program request "Bachelor of Science in Test Test Test".
- 11 PDFs used only by withdrawn curricula and the 50 JSON backups in `curriculum-imports/records/` (from before Nov 16).
- Totals: 28 CAIS curricula (53 before, 25 after) and 1,519 subject rows.

**Result:** 25 publications, each with exactly one CAIS curriculum (1,333 subject rows); no withdrawn records, no
orphan rows, no broken links. The catalog still shows the same 41 curricula. Nothing else in the local CAIS copy
points at subjects (schedules, grades and loads are empty).

**Switched on** (same day, with the "usable after OLOI and CHED approval" change, MD/28): the 4 approved curricula
(BSA, BSMA, BS Entrepreneurship V2, BSIT V2) now have `curriculum_versions.status = 1`. Curricula approved before
that change cannot be approved again, so any other database holding them needs the same one-time update:
```sql
UPDATE curriculum_versions SET status = 1, updated_at = NOW()
WHERE curriculum_id IN (SELECT curriculum_id FROM curriculum_publications
                        WHERE removed_at IS NULL AND status = 'approved');
```

**October curricula fixed in place** (same day, approved by the developer). Backup first:
`storage/app/backups/2026-12-06-before-unit-fix/` (same three parts as above). One transaction, after a dry run:
- 14 of the 19 October "_2024" curricula held unit cells today's import refuses. The PDFs' own text layer prints
  them (re-reading the PDFs gives the same values). Fixed, without changing any subject's total:
  - 213 empty-cell marks (`<>`, `-`) became 0 where the other cell equals the total;
  - 11 cells in brackets, such as `(3)`, became the number (BSBA bridging subjects, Chemistry Correlation 1–2);
  - 19 rows with both cells empty (elective slots, Thesis, Practicum, DVM Integrated Course Review) became
    lecture = total, laboratory 0 (the PDF gives no split; CAIS stores only the total);
  - 2 typos: Fisheries PATHFit 3 lecture 3 → 2 (total 2), DVM VMICR 2200 laboratory 4 → 1 (total 4);
  - 13 junk titles (`<>`, `____`) became "Statistics/Track/GE Elective N" and "Free Elective N", also in
    `tbl_subjects.description`.
- 20 old-format names (`BSCHEM_2024`, `BSIT__2024`, …) became "Updated Curriculum of BACHELOR OF … [Major in …]",
  also in `tbl_curriculum.code`. Names already close to that format were left as they are (developer's call).
- Each curriculum got one "Edits saved" change-log line by "Data cleanup (Dec 6, 2026)".
- Result: all 41 live curricula pass today's unit rules; status, versions and the 4 usable curricula are unchanged.

**All Draft curricula approved (local only)** (same day, approved by the developer, for testing the LMS pull). Backup
first: `storage/app/backups/2026-12-06-before-approve-all/`. A one-off script ran each through `ApprovalService` (the
same checks, change-log lines and CAIS copy as the buttons): submitted by the local Department Chair (given every
program for the run, then put back to its IT department), approved "by OLOI and CHED" by the local OLOI Approver, with
CHED noted on **August 9, 2024** for all (the developer's date).
- 35 approved, 0 failed: 19 imported curricula and 16 proposals (now official versions, copied into CAIS with their
  majors). Not approved: the old Draft v1 of BSIT and of Entrepreneurship, whose v2 was already approved.
- Result: 39 of 41 live curricula are Approved and usable (`curriculum_versions.status = 1`); 17 version rows carry
  a major. "Students without a major" lists Biology, BSBA, BS Math, BSEd and BTLEd, none chosen yet.
- The cloud test server is unchanged (it also lacks the Dec 6 major migration).

**Not changed, for a later decision:** BS Civil Engineering has no curriculum (imported Dec 7; see "Earlier Civil
Engineering copy deleted" below). 16 rows in newer imports (BTLEd HE and
AFA, BPEd, BSABE, BSEd Math) print a total that differs from lecture + laboratory.

## BS Management Accounting fixed in place ✅ DONE (Dec 7, 2026; developer's local database only)
Approved by the developer on Dec 7. Backup first: `storage/app/backups/2026-12-07-before-bsma-fix/` (same three parts
as Dec 6). One-off script (not committed), one transaction, after a dry run. The curriculum stays approved Version 1.
- Cause: it was imported on Nov 30, before two PDF reader fixes (`9242f22`, `2c9dccb`). Re-reading its PDF today gives
  the rows below. No other saved curriculum has either error.
- Y1S1: the merged row "FINMA 2100 SOCsCI 1105 / Financial Management The Contemporary World" became two rows,
  `FINMA 2100` Financial Management (same row key) and `SOCSCI 1105` The Contemporary World (3 units, no prerequisite;
  the PDF's `SOCsCI` written as the usual `SOCSCI`).
- Y2S1: the dropped `CBMEC 2100` Operations Management and Total Quality Management (3 units, prerequisite STAT 1200)
  was added after `ACCTG 1100`, as printed. The fake 3-unit Y2S1 total it had left was removed.
- The 3 "Extracted semester units do not match the printed subtotal" notes (pages 1–2) were removed: Y1S1 (23) and
  Y2S1 (20) now match the PDF. The `extraction` copy (the raw Nov 30 reading) is unchanged.
- Same changes in the publication's record and in CAIS: `tbl_subjects` 2654 renamed, 3901 and 3902 added, and the
  publication's `subject_ids` updated (56 rows, in record order).
- One "Edits saved" change-log line by "Data cleanup (Dec 7, 2026)": added SOCSCI 1105 and CBMEC 2100, changed
  FINMA 2100 (catalog code, title).
- Not changed: Y4S2 adds up to 8 against a printed 9, from the Chair's own Nov 30 edit of `ACCTG 4398` units.
- The cloud test server is unchanged.

## Program requests and Students without a major removed ✅ DONE (Dec 8, 2026; migrations applied to the developer's local databases)
Asked for by the developer on Dec 8 (`docs/superpowers/specs/2026-12-08-remove-program-requests-and-undecided-majors-design.md`).
- Why: CAIS picks each student's curriculum itself, from the year in the student's ID number (24-xxxx gets the
  newest curriculum of their program and major whose effective year starts no later than 2024; no major = `null`).
  So the module no longer decides it. Program requests are not needed for now: a developer adds a new program to
  `database/imports/clsu-programs.json`.
- What went: the "Program requests" menu item and pages (`/curricula/programs`, 7 routes), the "+ New program" form,
  OLOI's submit/approve/return of a request, the Super Admin's department picker, and the way an approved request
  joined the program list, the access rules (`AccessScope`) and the CAIS mapping. Also the Super Admin's "Students
  without a major" page (2 routes), `EffectiveCurricula::forStudent()` and its SQL for CAIS in
  `docs/curriculum-erd.md`. `EffectiveCurricula::newestUsable()` stays: the catalog marks the current curriculum
  with it.
- A curriculum or assignment saved under a requested program is left alone: the curriculum still shows in the
  catalog (under "Unassigned program"), and the assignment is not offered. For a Chair without a department, such
  an assignment still opens curricula saved under that exact key; saving the user on Manage access removes it.
- New migrations drop the three tables with their rows; their `down()` brings the tables back empty:
  - `database/migrations/2026_12_08_000001_drop_curriculum_program_requests.php` (module database:
    `curriculum_program_majors`, `curriculum_program_requests`).
  - `database/migrations/cais/2026_12_08_000001_drop_curriculum_undecided_majors.php` (CAIS database).
- How to run them (after a backup to `storage/app/backups/2026-12-08-before-removal/`), first with `--pretend`:
  `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan migrate --pretend --database=curriculum_access --path=database/migrations/2026_12_08_000001_drop_curriculum_program_requests.php`
  and `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan migrate --pretend --database=cais_migrations --path=database/migrations/cais/2026_12_08_000001_drop_curriculum_undecided_majors.php`,
  then the same two commands without `--pretend`. Each `--path` names one file, so the module database's other
  pending migrations (password resets, failed jobs, access tokens) are not run.
- Applied locally on Dec 8, 2026, approved by the developer. Backup first: `storage/app/backups/2026-12-08-before-removal/`
  (`curriculum-access.sqlite`, a checked copy that still holds the one test request; `admissions-curriculum_undecided_majors.sql`,
  the table's layout, 0 rows). The preview showed only the three drops. Removed: 1 program request (the test
  "Bachelor of Science in Data science", submitted), 0 program majors, 0 undecided-major choices.
  `curriculum_versions.major_id` stays. Catalog, approvals, Manage access, drafts and approval status load afterwards.
- The cloud test server needs them too, after its other pending migrations (it also lacks the Dec 6 major
  migration).
- Tests: `tests/Feature/RemovedFeaturesTest.php`, `tests/Feature/RemovedFeatureTablesMigrationTest.php`.

## Earlier Civil Engineering copy deleted ✅ DONE (Dec 9, 2026; developer's local database only)
Asked for by the developer on Dec 9. Backup first: `storage/app/backups/2026-12-09-before-civil-copy-delete/` (MySQL dump
of the eight curriculum tables and the copy's PDF). One-off script (not committed), one transaction, after a dry run.
- The copy: "Updated Curriculum of BACHELOR OF SCIENCE IN CIVIL ENGINEERING" (series `import-d17256a8…`), imported and
  approved on Dec 7, then removed in the app the same day when the Chair re-imported it. It was hidden from the catalog
  but its rows stayed.
- Deleted: CAIS curriculum 78 with its version row and 82 subject rows, publication 78, proposals 35 (the record that
  became publication 78) and 36 (its removed draft revision), 1 OAD details row, 7 change-log lines, and its PDF
  `curriculum-imports/sources/import-d17256a8….pdf`. Nothing kept referred to it.
- Result: the approved "Updated Curriculum of Bachelor of Science in Civil Engineering" (CAIS curriculum 79, Version 1,
  usable) is the program's only curriculum. The catalog still shows 41 curricula; its page and change log load.
- Then (same day, also asked for by the developer) the older Dec 7 draft: proposal 34, removed in the app and never
  approved (its own series, no CAIS rows). Backup first: `storage/app/backups/2026-12-09-before-civil-draft-delete/`
  (same two parts). Deleted after a dry run: the proposal, its 2 change-log lines and its PDF
  `curriculum-imports/sources/import-4be8e946….pdf`. Nothing kept referred to it.
- The cloud test server is unchanged.

## Local accounts work like the server ✅ DONE (Dec 9, 2026; developer's computer, then the cloud test server's login)
Asked for by the developer on Dec 9: "fix our shit locally first", so a developer's computer signs in the way the
server will. Spec: `docs/superpowers/specs/2026-12-09-local-accounts-like-server-design.md`.
- Removed: the local role switcher (`/local/roles`, its controller, page, seeder and the preview bar). An old bookmark
  gives 404; with the module's login off and nobody signed in, every page gives 401, also locally.
- Accounts moved from the SQLite file into their own MySQL database `curriculum` (settings `CURRICULUM_AUTH_DB_*`,
  MD/32). Backup first: `storage/app/backups/2026-12-09-before-accounts-to-mysql/` (the SQLite file, its row counts,
  and the `.env` before the change). The tables were made by the migrations, after a preview, on the new database
  only. One-off copy script (not committed), one transaction, same IDs. Copied and counted on both sides: 5 users,
  5 roles, 15 permissions, 23 role permissions, 5 role links, 1 Chair program row, 0 drafts. The SQLite file is left
  as it was (unused now; delete it once the MySQL accounts have been used for a while).
- Test accounts: `curriculum:make-test-accounts` (MD/32), `APP_ENV=local` only, password in the local `.env`. It
  refreshed the 5 accounts (same IDs, new names "Test: …", the test password) and added 9 college-wide Department
  Chairs, `chair.<college>@curriculum.local.invalid`: 14 accounts.
- Checked by signing in over HTTP: the Super Admin opens Manage access; the Education Chair sees Secondary Education
  but not Civil Engineering and gets 403 on Manage access; the Civil Engineering Chair the other way round.
- Cloud test server, the same evening. The developer ran each command over SSH as the site user `clsu-curriculum`
  (git refuses to work in the site's folder as another user):
  - `git pull`, then a CloudPanel database `curriculum` with its own user;
  - in `.env` (copy kept as `.env.backup`): the `CURRICULUM_AUTH_*` lines, and the duplicate
    `CURRICULUM_OWN_LOGIN=false` and the role-preview lines removed; then `config:clear`;
  - `migrate --database=curriculum_access` after a preview: 15 migrations, account tables only, nothing in `admissions`;
  - `db:seed --class=CurriculumRoleSeeder`; the developer's own account (made in tinker), then
    `curriculum:make-super-admin` and `curriculum:set-password`.
  Sign-in works there as Super Admin; the Dec 4 error is gone. No test accounts there.
- Then the server's curricula and saving: see the next section.
- Tests: `tests/Feature/AccountDatabaseConfigTest.php`, `MakeTestAccountsCommandTest.php`, `LoginTest.php`,
  `CurriculumAccessTest.php`.

## Cloud test server matches the local curricula ✅ DONE (Dec 9, 2026; cloud test server)
Asked for by the developer on Dec 9: the server still had the curricula from before the local cleanups (drafts that
are approved locally, and copies deleted locally). Its `admissions` is a copy of CAIS's structure with no real CAIS
data, so the developer chose to replace the module's curricula there with the local ones. Each command was run by
the developer over SSH as `clsu-curriculum`.
- Checked first, read-only: all 53 server curricula belonged to the module; `tbl_subjects` held only module rows
  (2,852, none of CAIS's own); no schedule, section list or faculty load used them; `tbl_college`, `tbl_department`,
  `tbl_course` and `tbl_major` matched the local ones exactly (same fingerprints).
- Backup first: `~/backups/admissions-2026-12-09-before-copy.sql.gz` on the server (whole `admissions`).
- The Dec 6 and Dec 8 CAIS migrations, after a preview (`--database=cais_migrations --path=database/migrations/cais`).
- The copy: two files made locally in `storage/app/backups/2026-12-09-server-copy/` and uploaded with `scp`
  (checksums compared). One SQL file, one transaction: deletes the module's rows (`tbl_subjects` rows with a
  `curriculum_id`, their `tbl_curriculum` rows, the six `curriculum_*` tables) and inserts the local ones with the
  same IDs. Test-loaded first into a throwaway local database holding old rows and a fake CAIS row (removed after).
  The 40 PDFs the curricula use went into `storage/app/curriculum-imports/sources/`; the old folder was kept as
  `sources-old-2026-12-09`.
- Result, counted on the server: 43 curricula, 2,373 subject rows, 43 publications, 24 proposals, 208 change-log
  lines, 43 OAD details rows, 4 semester comments, all as on the developer's computer. The catalog shows 41 curricula
  and Civil Engineering is Approved.
- Saving switched on: `CAIS_DB_CONNECTION=cais_migrations` in the server's `.env` (a zero-row update confirmed the
  connection can write).
- Side effect, accepted: change-log lines keep the local names of who did what ("Local preview: OLOI Approver",
  "Data cleanup (Dec 6, 2026)"); those accounts do not exist on the server.
- Program IDs (same day, asked for by the developer): saving, importing and approving need each program's CAIS IDs,
  and the server had none (the developer's computer read them from the local-only
  `storage/app/imports/local-reference-mappings.json`). Since the server's college, program and major tables are
  identical, those IDs went into `config/curriculum_publication.php`: 9 colleges and 54 programs and majors, each
  checked to exist (major under its program) with no two entries sharing one. Test:
  `tests/Feature/ProgramMappingConfigTest.php`. They must be checked against the real CAIS database before going
  live. On the server: `git pull`, then `CURRICULUM_PUBLICATION_ENABLED=true`.
- Leftovers on the server that can go once it has been used for a while: `~/backups/curricula-*`,
  `storage/app/curriculum-imports/sources-old-2026-12-09`, `.env.backup`.

## OCR-misread subject codes fixed in place ✅ DONE (Dec 10, 2026; developer's local database only)
Asked for and approved by the developer on Dec 10, after seeing "EN 5CI 1100" under the catalog prefix "EN". Backup
first: `storage/app/backups/2026-12-10-before-code-fix/` (MySQL dump of the eight curriculum tables; no files change).
One-off script (not committed), one transaction, after a dry run. All 13 curricula stay approved Version 1.
- Cause: the PDFs' text layer misreads letters and digits (5 for S, 0 for O, l or ! for I, 8 for B), so the catalog's
  prefix (the letters before the first digit) was wrong. Each correct code is the one the same curriculum, or most
  other curricula, use for that subject.
- 22 codes in 13 curricula:
  - `EN 5CI 1100` (BS Math Computer Application), `ENS 5CI 1100` (BS Math Biomathematics), `EMSC! 1100` (BSABE)
    → `ENSCI 1100`;
  - `S 0CSCl 1105` (BSBA HRM) → `SOCSCI 1105`; `SOCSC 1 2115` (BS Entrepreneurship) → `SOCSCI 2115`;
    `SOCsCI 1110` (BTLEd HE) → `SOCSCI 1110`; `SOCsCI 1165` (BPEd) → `SOCSCI 1105`;
  - `COMSCl 2100` → `COMSCI 2100` (BS Math Biomathematics); `VSCl 4105` → `VSCI 4105` (DVM);
    `5EDSS 1202` → `SEDSS 1202` (BSEd Social Studies); `PATHEIT 4` → `PATHFIT 4` (BSBA Business Economics);
    `PATHFIT` → `PATHFIT 1` (DVM);
  - B read as 8: `ABEN 44008` → `ABEN 4400B`, `CENGR 45008` → `CENGR 4500B`, `MATH 44008` → `MATH 4400B`,
    `VSCI 54008` → `VSCI 5400B`, `Stat 43998` → `Stat 4399B`;
  - spaces and a stray number: `CENGR 44 _4` → `CENGR 44_4`; `AGRIC 4400A/440 1A`, `AGRIC 4400B/ 4401B`,
    `AGRIC 4400C/ 4401C` → `AGRIC 4400A/4401A`, `AGRIC 4400B/4401B`, `AGRIC 4400C/4401C`; `Entrep 3119 2211` →
    `Entrep 3119` (BS Statistics; the PDF prints "2211" alone on the next line).
- 2 prerequisites now name the corrected code: ABEN 4400C Thesis III (`ABEN 44008` → `ABEN 4400B`) and AGRIC 3398B
  Seminar 2 (`AGRIC 4400A/ 4401A` → `AGRIC 4400A/4401A`).
- Same changes in the publication's record, its approved proposal (8 curricula have one; 12 rows) and CAIS
  `tbl_subjects` (22 codes, 2 prerequisites). `record_hash` is left as it was (as `VersionService` does).
- One "Edits saved" change-log line per curriculum by "Data cleanup (Dec 10, 2026)", e.g. "Changed ENSCI 1100
  Science, Technology, and Society (was EN 5CI 1100): Catalog code."
- Result: the catalog's prefix list went from 154 to 144 entries; no live curriculum keeps an old code. Tests pass.
- Same day, asked for by the developer: BS Psychology's `PATHFIT I` → `PATHFIT 1` (its other PATHFIT codes print
  digits, so the "I" is taken as a misread 1), and `PATHFIT 2`'s prerequisite with it. Separate backup first:
  `storage/app/backups/2026-12-10-before-pathfit-fix/`; record and `tbl_subjects` 781 and 788 (no proposal); one
  change-log line. Tests pass.
- Not changed (developer's call): `NSTP I` and `NSTP II` in BS Fisheries stay as printed (that PDF prints both, and
  `NSTP I` as `NSTP II`'s prerequisite). Since the roman-numeral catalog numbers built the same day (see
  `docs/curriculum-module.md`, "December 10 roman-numeral catalog numbers") they read as prefix `NSTP` and number
  `I` / `II`, and the prefix list shows them under `NSTP` (141 prefixes); lower-case codes as
  printed (`Stat`, `Math`, `PATHFit`, …), which the case-sensitive prefix list shows apart from `STAT`, `MATH`, …
  (changed later the same day: all codes in capitals, see "All subject codes in capitals" below);
  elective slot codes (`_______`, `ITELEC 4____`, `Elective 1`, …); title typos ("Thesis Il", "Set Theory and
  Loaic", …). The withdrawn BS Entrepreneurship version (publication 58, proposal 13, `tbl_subjects` 2737) keeps
  `SOCSC 1 2115`.
- The cloud test server is unchanged (it still has the old codes).

## BA Literature accidental reset undone ✅ DONE (Dec 10, 2026; developer's local database only)
Asked for by the developer: BA Literature (publication 17, version 1) was reset from Approved to Draft by mistake
("Test: Super Admin", Dec 10 02:23 UTC); nothing was edited after it. Backup first:
`storage/app/backups/2026-12-10-before-literature-restore/` (same 8 tables). In one transaction: status back to
Approved, and the reset's "approved → draft" history line, `approval_reset_at` and `review_management_history` taken
out, so the record matches the 09:48 backup taken before the reset (Dec 6 approval, CHED date 2024-08-09, kept);
`tbl_curriculum` 17 `approved_date` back to 2026-12-06 and `curriculum_versions` 17 `status` back to 1, as in that
backup. The change log keeps the "Status reset to Draft by Admin" line and gains "Status restored to Approved" by "Data
cleanup (Dec 10, 2026)". Tests pass. BS Fisheries (reset at 01:35 the same day) was left as Draft.

## Misprinted subject prefixes fixed in place ✅ DONE (Dec 10, 2026; developer's local database only)
Asked for and approved by the developer on Dec 10, after seeing `SOOCSCI` and `SOSCI` beside `SOCSCI` in the catalog's
prefix list. Unlike the OCR misreads above, these PDFs print the wrong prefix themselves. Backup first:
`storage/app/backups/2026-12-10-before-prefix-fixes/` (same 8 tables). Same one-off script as the OCR fix, one
transaction, after a dry run. All 6 curricula stay approved Version 1.
- `SOOCSCI 1100` → `SOCSCI 1100` Readings in Philippine History (BTLEd Agri-Fishery Arts; BS Civil Engineering).
- `SOSCI 3106` → `SOCSCI 3106` Philippine Indigenous Communities (BS Agriculture).
- `TAB 2100` → `ITAB 2100` (BS Management Accounting): its own `ACCTG 1210` names `ITAB 2100` as prerequisite, and
  BS Accountancy uses `ITAB 2100`.
- `FLEM 2212` → `ELEM 2212` (BEEd): every other subject there is `ELEM`, and this one's prerequisite is `ELEM 2112`.
- `COM 1100` → `COMM 1100` Purposive Communication (BA Literature), the code every other curriculum uses.
- Same changes in the record, the approved proposal (4 rows in proposals 24, 37, 11 and 19) and CAIS `tbl_subjects`
  (3578, 3910, 719, 2670, 3060, 816). No prerequisite named an old code. One "Edits saved" change-log line per
  curriculum by "Data cleanup (Dec 10, 2026)". The catalog's prefix list went from 141 to 136 entries. Tests pass.
- Not changed: `PHILO 2100` and `PHILO 2105` (BA Social Sciences) are philosophy subjects, not misreads of `PHILI`
  (Rizal); `ENG 3125` (BA Social Sciences) and `FTTEC 1130` (BS Entrepreneurship) stay as printed.
- The cloud test server is unchanged.

## All subject codes in capitals ✅ DONE (Dec 10, 2026; developer's local database only)
Asked for by the developer ("the catalog code should all be capitalized for all of them") after seeing BSIT's
prerequisites written `ComSci 1101`, `Intech 1100`. The PDFs print them that way. Backup first:
`storage/app/backups/2026-12-10-before-capitals/` (same 8 tables). One-off script, one transaction, after a dry run.
- 91 subject codes in 12 curricula: `PATHFit 1–4` → `PATHFIT 1–4` (Fisheries, Chemistry, Food Technology, BEEd, BECEd,
  BSEd Filipino, BSEd Social Studies, BSEd Values Education); a lower-case letter after the number (`CHEM 1200a`,
  `CHEM 4400a/b/c`, `METEOR 4150a/b`); all 43 BS Statistics codes (`Stat 1100` → `STAT 1100`, `Math 1203 (Stat Elec 1)`
  → `MATH 1203 (STAT ELEC 1)`, …); elective slot names (`Elective 1` → `ELECTIVE 1`, `Math Elective 3`, `Stat Elec`,
  `Track Elec`, `GE Elec`).
- 70 prerequisites in 13 curricula: only the codes inside the text, i.e. a catalog prefix used by any live curriculum
  followed by a number (`ComSci 1101` → `COMSCI 1101`, `Stat 3135` → `STAT 3135`, `METEOR 4400a` → `METEOR 4400A`,
  `Math 1100` → `MATH 1100`); words ("None", "Junior standing", "and", "(corequisite)") are left as they are.
- 15 curricula in all; same changes in the record, the approved proposal (45 rows) and CAIS `tbl_subjects` (117 rows);
  one "Edits saved" change-log line per curriculum by "Data cleanup (Dec 10, 2026)". Statuses unchanged (BS Fisheries
  stays Draft). No open working drafts. The catalog's prefix list went from 136 to 124 entries. Tests pass.
- Not changed: removed and withdrawn copies (they keep the printed capitals). BSIT's Operating Systems (COMSCI 2101)
  still names `COMSCI 1210`, a subject BSIT does not have; the PDF prints it so.
- Still open: neither the subject editor nor the PDF import puts codes in capitals, so a new import or edit can bring
  lower-case codes back.

## Cloud fix script for the Dec 10 subject codes ✅ DONE (Dec 10, 2026; run on the cloud test server)
Asked for by the developer. `storage/app/server-fixes/fix-dec10.php` (git-ignored; uploaded by hand) makes on the
cloud test server the same changes as the four Dec 10 code fixes above: the 22 OCR codes and 2 prerequisites, BS
Psychology's `PATHFIT 1` and its prerequisite, the 6 misprinted prefixes, and the capitals (118 codes, 73
prerequisites, 27 curricula). Its list is generated: the difference between the Dec 9 server copy and the local
database afterwards (codes and prerequisites only; nothing else differs except BS Fisheries' status). It finds
curricula by `record_id` and subjects by `row_key` (both the same as in the Dec 9 server copy), runs as a dry run
unless given `--apply`, and with `--apply` first dumps the 8 curriculum tables (`mysqldump --no-tablespaces`, login in
a private temporary file) next to the script. One transaction; any mismatch stops it with nothing changed; a second run
reports everything as "already fixed". One change-log line per curriculum.
- Tested on a scratch copy built from the Dec 9 server copy (`storage/app/backups/2026-12-09-server-copy/`): dry run,
  apply with backup, a second run (191 "already fixed"); the result matched the local database in every subject,
  proposal copy and `tbl_subjects` row. The scratch database was dropped afterwards.
- Found while testing: both BS Mathematics curricula print `COMSCI 2100` for two different subjects, Object Oriented
  Programming (Year 2) and Fundamentals of Data Management Systems (Year 3); since the OCR fix Biomathematics shows it
  the same way as Computer Application. Left as printed.
- The only other difference from the server: BS Fisheries is Draft locally (reset on Dec 10), Approved on the server.
- Run on the server on Dec 10 by the developer as `clsu-curriculum`: dry run (same totals as the test), then `--apply`
  (backup `~/backups/2026-12-10-before-data-fixes/admissions-curriculum-tables-20261210-065338.sql`, 5.02 MB). Ctrl+C
  was pressed while its output was still printing, but a dry run afterwards showed all 191 subjects "already fixed"
  and nothing left, so the whole transaction had been saved. Not part of the script: BSIT is Version 2 on the server
  but Version 1 locally (changed in the app with the Test accounts on Dec 10, older draft removed).

## Dates and times follow Philippine time ✅ DONE (Dec 10, 2026)
Asked for by the developer (a deferred minor from the Nov 24 Program of Study review). The app's clock
(`config/app.php`) is UTC, 8 hours behind the Philippines, so from midnight to 8 a.m. Manila time the app still thought
it was yesterday:
- OLOI's and Admin's **CHED noted date** refused today's date ("The CHED date cannot be in the future."), in the
  server check (`ApprovalRequest`, `OadDetailsRequest`) and in the date picker's `max` (`approval/partials/actions`,
  `catalog/partials/oad-details`).
- The **approved date** written to CAIS (`tbl_curriculum.approved_date`, `ApprovalService` and `Publisher`) was
  yesterday's date.
- **Times shown on pages** were UTC: remarks, approval history, the change log page and PDF, unfinished drafts, and the
  catalog's Last edited date. Some printed "UTC" after the time.

Fix: one fixed setting, `config/curriculum.php` → `'timezone' => 'Asia/Manila'` (not in `.env`), used wherever the app
decides "today" or shows a time. Times are **still saved in UTC**, so nothing stored changes and no migration was
needed; the cloud test server needs only a `git pull`. Switching the whole app to Manila time was not done: saved
times carry no time zone, so every older time would then show 8 hours early. The zone label after times was dropped
(PHP calls Manila time "PST", which reads like US Pacific time), like the change log already did.
- **Tests:** new `tests/Feature/PhilippineTimeTest.php` (remarks, approval history, change log page and PDF, catalog
  date, unfinished drafts) and one new test each in `CurriculumPublicationTest` (CHED date + approved date + picker) and
  `OadDetailsTest` (CHED date + picker), all with the clock at 6:30 p.m. UTC on Dec 10 = 2:30 a.m. Dec 11 in Manila.
  All 7 failed first, showing the UTC date or time. The two existing "date in the future" tests now use tomorrow in
  Manila. Full suite: 460 passed, 2 skipped.
- Docs: MD/23, MD/28, MD/29, `MD/Codebase_Explained.md`, `docs/curriculum-erd.md`.

## Which statuses each office role sees ✅ DONE (Dec 10, 2026; role seeder run locally, not yet on the cloud test server)
Asked for by the developer. Design `docs/superpowers/specs/2026-12-10-status-visibility-by-role-design.md`, plan
`docs/superpowers/plans/2026-12-10-status-visibility-by-role.md`; the rules are in `MD/31_Roles_and_Permissions.md`.
- **OAD Admin** sees only Waiting for CHED and Approved (it still enters the BOR Resolution No. at both).
  **OLOI Approver** and **OLOI Viewer** see everything but Draft (For Revision stays). Super Admin and Chairs unchanged.
- **OAD Admin no longer deletes remarks or resets to Draft**: `curricula.manage-review` removed from its role; the
  Super Admin keeps it.
- How: `Roles::VISIBLE_STATUSES`, applied by `AccessScope::canView` to `curricula.view-all` (so links, compare,
  downloads, OAD details and the change log page follow), and `AccessScope::visibleStatuses()` for the catalog status
  filter and cards and the Curriculum approvals filter. `ApprovalListService` now also drops rows `canView` refuses and
  rejects a status the user cannot see (it skipped `AccessScope` for all-departments roles before). The change log
  leaves out lines about a version the reader cannot open.
- **Tests:** new `tests/Feature/StatusVisibilityTest.php` (6 tests; each failed first). Older tests that encoded the
  old rules were updated: `CurriculumAccessTest` (OAD/OLOI on drafts; OLOI `?status=draft` is now a validation error),
  `ChangeLogTest` (draft logs 403 for OAD/OLOI), `ChedSubmissionDownloadTest` (OLOI on a draft: 404, like any
  curriculum it cannot see), `CurriculumExplorerTest` (cross-program compare as Super Admin: the demo curricula are
  drafts), `CurriculumPublicationTest` (review management as Super Admin), `RoleSplitTest` (OAD permissions).
  Full suite: 466 passed, 2 skipped.
- **Role seeder:** `php artisan db:seed --class=CurriculumRoleSeeder` run on the developer's local `curriculum` accounts
  database on Dec 10, 2026, with the developer's OK: the OAD Admin lost `curricula.manage-review`; the other four roles
  and all 14 accounts unchanged. **Still to do on the cloud test server** (after pulling the code, with the developer's
  OK), so the OAD Admin loses it there too. The status limits work without it.
- Docs: MD/31, MD/26, MD/29, `MD/Codebase_Explained.md`.

## Later (new features, not cleanup)
- Assign a student's curriculum from their ID number (override for shifters/transferees). Not decided (Dec 8, 2026):
  whether this module or CAIS does this; the developer will confirm.
- Prerequisite force-drop
- Transferee subject crediting with department approval
