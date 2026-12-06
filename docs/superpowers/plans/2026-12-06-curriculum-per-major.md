# Curriculum per Major Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** CAIS picks a student's curriculum by program **and major**. For programs whose students choose a major
later, the Super Admin names the major that students without a major follow.

**Architecture:** `curriculum_versions` gains `major_id`, filled from `curriculum_publications` and written by
`Publisher`. A new table, `curriculum_undecided_majors`, holds one major per program. A new service,
`EffectiveCurricula`, holds the four-step rule. The CAIS reader uses it for "Active". A Super Admin page sets the
undecided major.

**Tech Stack:** Laravel 10, PHP 8.4 (Herd), Blade + Tailwind, PHPUnit with in-memory SQLite.

**Spec:** `docs/superpowers/specs/2026-12-06-curriculum-per-major-design.md`

## Global Constraints

- Run PHP as `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan ...` (the `php` on PATH is 8.3).
- Full suite: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`. It takes about 4 minutes;
  write long output to a file and read its tail.
- PSR-12. Run Pint on changed PHP files: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" vendor/bin/pint <files>`.
- No Livewire, Alpine.js or jQuery. The new page is a plain form and needs no JavaScript.
- Never change CAIS-owned `tbl_*` tables. `curriculum_versions` and `curriculum_undecided_majors` are this module's.
- Record-level access checks belong only in `AccessScope`. This plan adds none; the page uses the route gate
  `can:curricula.manage-version`.
- **No commits.** CLAUDE.md: commit only when the developer asks, directly on `main`. Work in the main checkout. The
  "commit" step of each task is replaced by a ledger line.
- **Do not run the new migration on the local `admissions` database** (or any real database) without the
  developer's OK. Task 7 stops and asks.
- Never guess course or major IDs from names. Use the `major_id` saved with each record.
- Keep `cais` IDs out of code: tests use the fictional IDs from `TestCase::mapProgramsToFictionalTestIds()` or their
  own inserted rows.

## Review Focus

1. A student whose declared major has nothing usable, while another major of the program is usable: no
   curriculum, never the other major (Task 3 test `test_a_major_with_nothing_usable_gets_nothing`).
2. The undecided major's only curriculum is later Reset to Draft or deleted (status 0): the page says
   "Nothing usable yet" and `forStudent(course, null)` returns null (Task 5 test
   `test_page_says_nothing_usable_when_the_chosen_major_has_no_usable_curriculum`).
3. Removed publications must not make a program "have two majors" or offer a removed major (Task 5 test
   `test_removed_curricula_do_not_count_as_majors`).
4. One program with both a no-major curriculum and major curricula: each group has its own Active curriculum
   (Task 4 test `test_effective_selection_is_scoped_to_each_major`).
5. Bad input on the page (a major of another program, a major with no curriculum, a non-numeric value, an
   unknown program) is refused with a message and nothing is saved (Task 5 tests).

---

### Task 1: Migration, model and test schemas

**Files:**
- Create: `database/migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php`
- Create: `app/Models/Cais/UndecidedMajor.php`
- Modify: `app/Models/Cais/CurriculumVersion.php` (add `major_id` to `$fillable`)
- Modify: `tests/TestCase.php` (`createCaisTables()`: run the new migration last)
- Modify: `tests/Feature/CurriculumPublicationTest.php` (`setUp()`: run the new migration last)
- Modify: `tests/Feature/CaisCatalogTest.php` (`setUp()`: run the new migration after the 10_12 migration)
- Modify: `tests/Feature/CurriculumAccessTest.php` (its hand-built `curriculum_versions` gets a nullable
  `bigInteger('major_id')`)
- Test: `tests/Feature/EffectiveCurriculaTest.php` (new; uses TestCase's CAIS database, connection `cais_test`)

**Interfaces:**
- Produces: column `curriculum_versions.major_id` (nullable bigInteger), index
  `cv_course_major_status_curriculum_index (course_id, major_id, status, curriculum_id)`. Table
  `curriculum_undecided_majors (id, course_id bigInteger unique, major_id bigInteger, set_by string(64) nullable,
  timestamps)`. Model `App\Models\Cais\UndecidedMajor extends CaisModel` (table `curriculum_undecided_majors`,
  fillable `course_id, major_id, set_by`, casts both IDs to `integer`).

- [ ] **Step 1: Write the failing test** in `tests/Feature/EffectiveCurriculaTest.php`:

```php
public function test_migration_copies_each_curriculum_major_from_its_publication(): void
{
    // TestCase already inserts fictional tbl_course (1001+) and tbl_major (5001+) rows for every manifest
    // program; do not insert them again. Insert two tbl_curriculum rows (ids 1, 2), their curriculum_versions
    // rows for course 1001 with major_id NULL, and curriculum_publications rows (course 1001, which the
    // publications foreign key needs): curriculum 1 with major_id 5001, curriculum 2 with major_id NULL.
    $migration = require database_path('migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php');
    $migration->down();
    $migration->up();
    $this->assertSame(5001, (int) DB::table('curriculum_versions')->where('curriculum_id', 1)->value('major_id'));
    $this->assertNull(DB::table('curriculum_versions')->where('curriculum_id', 2)->value('major_id'));
    $this->assertTrue(Schema::hasTable('curriculum_undecided_majors'));
}

public function test_migration_rolls_back_cleanly(): void
{
    $migration = require database_path('migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php');
    $migration->down();
    $this->assertFalse(Schema::hasColumn('curriculum_versions', 'major_id'));
    $this->assertFalse(Schema::hasTable('curriculum_undecided_majors'));
}
```

The CAIS test connection is TestCase's `cais_test`: use `DB::connection(config('curriculum.connection'))` or set the
default connection the way other CAIS tests do. The `down()` then `up()` in the first test makes the backfill run
against rows that already exist.

- [ ] **Step 2: Run it to make sure it fails**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=EffectiveCurriculaTest`
Expected: FAIL (the migration file does not exist).

- [ ] **Step 3: Write the migration and model**

`up()`:
- add the column and the index;
- create `curriculum_undecided_majors`;
- backfill only `if (Schema::hasTable('curriculum_publications'))`: for each publication with a `curriculum_id`, set
  `curriculum_versions.major_id` from its `major_id`.

`down()`, in this order:
- drop the table;
- drop the index in its own `Schema::table` call;
- drop the column in another call. SQLite needs index and column dropped separately; this was checked to work
  natively without doctrine/dbal.

Add a docblock: what the migration does, plus "Other databases need this migration before the code that uses it
runs there" (same wording as 2026_11_24_000002). Then add the migration call to the four test setups listed under
Files.

- [ ] **Step 4: Run the test and the suites that build CAIS tables**

Run: `... artisan test --compact --filter="EffectiveCurriculaTest|CaisCatalogTest|CurriculumPublicationTest|CurriculumAccessTest"`
Expected: PASS.

- [ ] **Step 5: Ledger line** (no commit, see Global Constraints).

---

### Task 2: Publisher saves the major on the version row

**Files:**
- Modify: `app/Services/Curriculum/Publication/Publisher.php` (the `CurriculumVersion::query()->create([...])` call,
  around line 124)
- Test: `tests/Feature/CurriculumPublicationTest.php`

**Interfaces:**
- Consumes: column `curriculum_versions.major_id` (Task 1).
- Produces: every newly published curriculum's version row carries `major_id = $plan->majorId`.

- [ ] **Step 1: Write the failing test**

```php
public function test_publishing_a_major_curriculum_saves_its_major_on_the_version_row(): void
{
    $this->withCredentials();
    DB::table('tbl_major')->insert(['major_id' => 77, 'course_id' => 10]);
    config(['curriculum_publication.programs.bachelor-of-science-in-biology-microbiology' => ['course_id' => 10, 'major_id' => 77]]);
    $id = $this->record('major-version', ['program_id' => 'bachelor-of-science-in-biology-microbiology']);
    $curriculumId = app(Publisher::class)->publish($this->fixture($id));
    $this->assertSame(77, (int) CurriculumVersion::where('curriculum_id', $curriculumId)->value('major_id'));
}
```

Also assert, in the same test or a sibling, that a no-major publication (`self::PROGRAM`) leaves `major_id` null.
If `publish()` needs `retainRemoved: true` or another argument for this fixture, copy what
`test_ched_approval_makes_an_older_publication_usable` does.

- [ ] **Step 2: Run it to make sure it fails**

Run: `... artisan test --compact --filter=test_publishing_a_major_curriculum_saves_its_major_on_the_version_row`
Expected: FAIL (`major_id` is null).

- [ ] **Step 3: Add `'major_id' => $plan->majorId` to the version create call.**

- [ ] **Step 4: Run** `--filter=CurriculumPublicationTest`. Expected: PASS.

- [ ] **Step 5: Ledger line.**

---

### Task 3: `EffectiveCurricula`, the rule

**Files:**
- Create: `app/Services/Curriculum/Catalog/EffectiveCurricula.php`
- Test: `tests/Feature/EffectiveCurriculaTest.php`

**Interfaces:**
- Consumes: `curriculum_versions.major_id`, `UndecidedMajor` (Task 1).
- Produces:
  - `EffectiveCurricula::key(int $courseId, ?int $majorId): string` returns `"{course}:{major}"`, with `-` for no
    major.
  - `EffectiveCurricula::newestUsable(): array<string, int>` returns key ⇒ highest `tbl_curriculum.id` among that
    group's `status = 1` version rows (join `tbl_curriculum`, as the reader does today).
  - `EffectiveCurricula::forStudent(int $courseId, ?int $majorId): ?int` follows the spec's steps 1–4.
  - All three use `DB::connection(config('curriculum.connection'))` and `config('curriculum.version_table')`.

- [ ] **Step 1: Write the failing tests.** Use a helper `usable(int $curriculumId, int $courseId, ?int $majorId,
  int $status = 1)` that inserts the `tbl_curriculum` and `curriculum_versions` rows. `curriculum_versions` has no
  foreign keys, so the course and major numbers below only need to be consistent within each test.

| Test | Rows | Assertion |
|---|---|---|
| `test_each_major_gets_its_own_curriculum` | 1 (1001, 5001), 2 (1001, 5002) | `forStudent(1001, 5001) === 1`, `forStudent(1001, 5002) === 2` |
| `test_the_newest_usable_version_of_a_major_wins` | 1 and 3 (1001, 5001), 2 (1001, 5001, status 0) | `forStudent(1001, 5001) === 3`; with 3 set to status 0 → `1` |
| `test_a_major_with_nothing_usable_gets_nothing` | 1 (1001, 5001); 2 (1001, 5002, status 0) | `forStudent(1001, 5002) === null` |
| `test_a_curriculum_without_a_major_serves_every_student` | 4 (1002, null) | `forStudent(1002, null) === 4`, `forStudent(1002, 5009) === 4` |
| `test_students_without_a_major_follow_the_chosen_major` | 1 (1001, 5001), 2 (1001, 5002); `UndecidedMajor` 1001 ⇒ 5002 | `forStudent(1001, null) === 2` |
| `test_students_without_a_major_get_nothing_when_none_is_chosen` | 1 (1001, 5001) | `forStudent(1001, null) === null` |
| `test_newest_usable_is_grouped_by_program_and_major` | 1 (1001, 5001), 2 (1001, 5002), 4 (1002, null) | `newestUsable() === ['1001:5001' => 1, '1001:5002' => 2, '1002:-' => 4]` (order-insensitive) |

- [ ] **Step 2: Run them to make sure they fail**

Run: `... artisan test --compact --filter=EffectiveCurriculaTest`. Expected: FAIL (class not found).

- [ ] **Step 3: Implement `EffectiveCurricula`.** `forStudent` reads `newestUsable()` and returns the first hit of:
  - `key(course, major)` when `major !== null`;
  - `key(course, null)`;
  - when `major === null` and an `UndecidedMajor` row exists for the course, `key(course, thatMajor)`;
  - otherwise `null`.

  Add a class docblock that states the rule and points at `docs/curriculum-erd.md`.

- [ ] **Step 4: Run** `--filter=EffectiveCurriculaTest`. Expected: PASS.

- [ ] **Step 5: Ledger line.**

---

### Task 4: The CAIS reader marks Active per major

**Files:**
- Modify: `app/Services/Curriculum/Catalog/CaisCatalogReader.php` (lines 47–74: missing-column check, `$effective`,
  `$isActive`)
- Modify: `resources/views/curriculum/shared/catalog/curricula.blade.php:384`
- Test: `tests/Feature/CaisCatalogTest.php`

**Interfaces:**
- Consumes: `EffectiveCurricula::newestUsable()` and `EffectiveCurricula::key()` (Task 3).

- [ ] **Step 1: Write the failing tests**

```php
public function test_effective_selection_is_scoped_to_each_major(): void
{
    $this->seedVersions(); // course 10, curricula 1-3, no major; 3 is the Active one today
    $db = DB::connection('catalog_test');
    // Two more curricula of course 10 for majors 1 and 2: ids 4 (major 1) and 5 (major 2), both status 1,
    // each with one tbl_subjects row.
    $data = app(CaisCatalogReader::class)->load();
    $active = array_values(array_column(array_filter($data['curricula'], fn ($row) => $row['is_active']), 'id'));
    sort($active);
    $this->assertSame(['legacy:3:10', 'legacy:4:10', 'legacy:5:10'], $active);
}

public function test_missing_major_migration_is_reported(): void
{
    (require database_path('migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php'))->down();
    $data = app(CaisCatalogReader::class)->load();
    $this->assertSame('unmapped', $data['status']);
    $this->assertStringContainsString('major migration', $data['message']);
}
```

Look at `seedVersions()` (line 112) for the row shapes and IDs it already uses, and pick free IDs.

- [ ] **Step 2: Run them to make sure they fail**

Run: `... artisan test --compact --filter=CaisCatalogTest`. Expected: the two new tests FAIL; the others pass.

- [ ] **Step 3: Implement**
  - After the status-column check, add the same kind of check for `major_id`. The message reads: "Apply the CAIS
    major migration before database curricula can be displayed."
  - Replace the inline `$effective` query with `app(EffectiveCurricula::class)->newestUsable()`, or inject it in
    the constructor.
  - Compute `$isActive` against `$effective[EffectiveCurricula::key((int) $row->course_id, $mapping?->major_id === null ? null : (int) $mapping->major_id)]`.
  - The comment at lines 55–56 stays true; add "per program and major".
  - In `curricula.blade.php:384`, change the text to
    `'Newest usable curriculum per program and major.'`.
  - Grep `tests/` for the old text and update any assertion.

- [ ] **Step 4: Run** `--filter="CaisCatalogTest|CatalogExplorerViewTest|CurriculaTabPaginationTest"`. Expected: PASS.

- [ ] **Step 5: Ledger line.**

---

### Task 5: "Students without a major" page

**Files:**
- Create: `app/Services/Curriculum/Catalog/UndecidedMajors.php`
- Create: `app/Http/Controllers/Curriculum/SuperAdmin/UndecidedMajorController.php`
- Create: `app/Http/Requests/Curriculum/UndecidedMajorRequest.php`
- Create: `resources/views/curriculum/super-admin/undecided-majors/index.blade.php`
- Modify:
  - `routes/web.php` (inside the `curricula.` group, next to the Super Admin access routes, before any
    `{curriculum}` route);
  - `app/Factories/Curriculum/PageFactory.php` (new method `undecidedMajors(): PageData`);
  - `resources/views/index.blade.php` (`$workspacePage` entry
    `'curriculum.super-admin.undecided-majors.index' => ['undecided-majors', 'Students without a major']`, and
    add this screen to the `'static'` browser-module list);
  - `resources/views/components/curriculum/workspace.blade.php` (nav item: key `undecided-majors`, label
    "Students without a major", visible when `$user?->can('curricula.manage-version')`).
- Test: `tests/Feature/UndecidedMajorsTest.php` (new)

**Interfaces:**
- Consumes: `EffectiveCurricula::forStudent()` (Task 3), `UndecidedMajor` (Task 1), `Snapshots::all()`,
  `ProgramManifest::reference()['programs']` (`id`, `base_program_name`, `major_name`).
- Produces:
  - `UndecidedMajors::programs(): list<array{course_id: int, program: string, majors: array<int, string>, chosen: ?int, gets: ?string}>`.
    It covers each `course_id` whose live records (`Snapshots::all()`: publications not removed plus open
    proposals) carry two or more distinct non-null `major_id`s.
    - `program` is the manifest's `base_program_name`.
    - `majors` maps `major_id` ⇒ the manifest's `major_name`.
    - `chosen` is the saved `UndecidedMajor.major_id`.
    - `gets` describes `forStudent(course, null)`: `"{major name}, Version {n}"` from the publication with that
      `curriculum_id`, or `null`.
    - Rows are sorted by `program`.
  - `UndecidedMajors::set(User $actor, int $courseId, ?int $majorId): void`. Null deletes the row. Otherwise it
    `updateOrCreate`s on `course_id` with `set_by = (string) $actor->getKey()`.
    - It throws `ValidationException` on `major_id` when the course is not in `programs()`. Message: "This program
      has no curricula for more than one major."
    - It throws `ValidationException` on `major_id` when the major is not in that row's `majors`, or
      `Major::whereKey($majorId)->where('course_id', $courseId)->doesntExist()`. Message: "Choose one of this
      program's majors."
  - Routes:
    - `GET /curricula/undecided-majors`, name `curricula.undecided-majors`, `can:curricula.manage-version`;
    - `PUT /curricula/undecided-majors/{course}`, name `curricula.undecided-majors.update`, `whereNumber('course')`,
      `can:curricula.manage-version`, `throttle:curriculum-save`.
  - `UndecidedMajorRequest::rules()` is `['major_id' => ['nullable', 'integer', 'min:1']]`. An empty select value
    means "None".

- [ ] **Step 1: Write the failing tests.** Records for two Biology majors come from the fictional mapping
  (`config('curriculum_publication.programs')['bachelor-of-science-in-biology-microbiology']` and `…-zoology`):
  insert `curriculum_publications` rows or create proposals the way existing tests do. For users, copy
  `userWithRole()` from `CurriculumPublicationTest`.

| Test | Assertion |
|---|---|
| `test_super_admin_sees_programs_with_two_or_more_majors` | GET 200; sees "Bachelor of Science in Biology", "Microbiology", "Zoology"; a program with one major is not listed |
| `test_only_the_super_admin_may_open_or_save_the_page` | OAD Admin and OLOI Approver get 403 on GET and PUT |
| `test_super_admin_sets_and_clears_the_undecided_major` | PUT with a Zoology `major_id` redirects (303) with the success message, and the row is saved with `set_by`; PUT with `major_id` empty deletes it |
| `test_a_major_of_another_program_is_refused` | PUT with a BSBA major ID onto Biology's course: session error on `major_id`, no row |
| `test_a_major_without_a_curriculum_is_refused` | Biology major with no record (the fictional ID mapped to `bachelor-of-science-in-biology-botany`): error, no row |
| `test_an_unknown_program_is_refused` | PUT to a course with one or no majors: error, no row |
| `test_page_shows_what_undecided_students_get` | Zoology chosen and usable (`curriculum_versions.status = 1`, `major_id` set): page shows "Zoology, Version 1" |
| `test_page_says_nothing_usable_when_the_chosen_major_has_no_usable_curriculum` | Zoology chosen, its version status 0: page shows "Nothing usable yet" |
| `test_removed_curricula_do_not_count_as_majors` | one of the two majors' publications has `removed_at` set: Biology is not listed |

- [ ] **Step 2: Run them to make sure they fail**

Run: `... artisan test --compact --filter=UndecidedMajorsTest`. Expected: FAIL (route not defined).

- [ ] **Step 3: Implement the service, request, controller, routes, page and nav item**

- Controller:
  - `index(PageFactory $pages): View` returns `view('index', $pages->undecidedMajors()->viewData())`;
  - `update(UndecidedMajorRequest $request, int $course, UndecidedMajors $majors): RedirectResponse` calls
    `set()`, then `savedRedirect(route('curricula.undecided-majors'), 'Saved. Students without a major follow the chosen major.')`.
  - Use the message "Saved. Students without a major get no curriculum." when cleared.
- View: follow `curriculum/super-admin/access/index.blade.php`.
  - Header: `x-ui.layout.page-header`, title "Students without a major", description "For programs whose students
    choose a major later, pick the major whose curriculum they follow until they choose."
  - The success and error alerts.
  - One `panel` per program, holding:
    - a `<select name="major_id">` whose first option is `""` "None: students without a major get no curriculum",
      then the majors, with `chosen` selected;
    - a line "Students without a major get: {gets}", or "Nothing usable yet";
    - a Save button.
  - Empty state when the list is empty: "No program has curricula for more than one major."
- Run Pint on the new PHP files.

- [ ] **Step 4: Run** `--filter="UndecidedMajorsTest|RoleSplitTest|WorkspaceScopeLabelTest|CurriculumPageLayoutTest"`.
  Expected: PASS. If a page-layout test lists every nav item or screen, add the new one there.

- [ ] **Step 5: Ledger line.**

---

### Task 6: Docs

**Files:**
- Modify:
  - `docs/curriculum-erd.md` (the rule paragraph near line 185 and "Reading the diagram"; the
    `curriculum_versions` entity gets `bigint major_id "Nullable; from the publication"`; add the
    `curriculum_undecided_majors` entity; constraints list: the new index; a new "Picking a student's curriculum"
    section with the SQL below);
  - `MD/28_Approval_Stages.md` (the "usable" bullet: CAIS picks per program and major);
  - `MD/26_Admin_Curriculum_Management.md` (new "Students without a major" condition section and sequence);
  - `MD/31_Roles_and_Permissions.md` (Super Admin: "Students without a major" page under `curricula.manage-version`);
  - `MD/Codebase_Explained.md` ("Active" glossary row: per program and major; the table list gains
    `curriculum_undecided_majors`; the services list gains `EffectiveCurricula` and `UndecidedMajors`);
  - `docs/curriculum-module.md` (new "December 6 curriculum per major" section at the top, like the usable
    section);
  - `AGENTS.md` line 13 ("major-aware database selection remain pending"): selection is now per program and major,
    see `docs/curriculum-erd.md`.

- [ ] **Step 1: Write the SQL section in `docs/curriculum-erd.md` exactly as follows:**

````markdown
## Picking a student's curriculum (for CAIS, Dec 6, 2026)

Pass the student's `tbl_profile.course_id` as `:course` and `tbl_profile.major_id` as `:major` (NULL when the
student has no major yet). Students already on an earlier version stay on it; this query picks the curriculum for
students who are not yet on one.

```sql
SELECT COALESCE(
    -- 1. The student's own major.
    (SELECT MAX(c.id) FROM curriculum_versions v JOIN tbl_curriculum c ON c.id = v.curriculum_id
      WHERE v.course_id = :course AND v.status = 1 AND :major IS NOT NULL AND v.major_id = :major),
    -- 2. A curriculum saved without a major (programs without majors, or one curriculum with majors inside, like BSIT).
    (SELECT MAX(c.id) FROM curriculum_versions v JOIN tbl_curriculum c ON c.id = v.curriculum_id
      WHERE v.course_id = :course AND v.status = 1 AND v.major_id IS NULL),
    -- 3. No major yet: the major the Super Admin chose for undecided students.
    (SELECT MAX(c.id) FROM curriculum_versions v JOIN tbl_curriculum c ON c.id = v.curriculum_id
       JOIN curriculum_undecided_majors u ON u.course_id = v.course_id AND u.major_id = v.major_id
      WHERE v.course_id = :course AND v.status = 1 AND :major IS NULL)
) AS curriculum_id; -- NULL: no curriculum (step 4).
```

The module's `App\Services\Curriculum\Catalog\EffectiveCurricula::forStudent()` follows the same rule and is tested.
````

- [ ] **Step 2: Update the other listed docs.** Say what changed, the date (Dec 6, 2026) and where the rule
  lives. Do not restate the whole design.

- [ ] **Step 3: Check that nothing still says the old rule.**
  Run: `rg -n "per program" MD docs AGENTS.md` and review each hit. Expected: none still says CAIS picks only per
  program, apart from history notes marked with their date.

- [ ] **Step 4: Ledger line.**

---

### Task 7: Full suite, then ask before migrating the local database

- [ ] **Step 1: Run the full suite** to a file and read its tail.
  Expected: everything passes (the last run before this plan was 451 passed, 2 skipped, plus the new tests).
- [ ] **Step 2: Final whole-change review** (executing-plans "Final Review"), fix pass if needed, suite again.
- [ ] **Step 3: Stop and ask the developer** before running, on the local `admissions` database:
  `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan migrate --database=cais_migrations --path=database/migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php`.
  Back up first with the scratchpad `backup.php` into `storage/app/backups/2026-12-06-before-major-migration/`.
  After the developer's OK and the run, check:
  - the 6 Biology and BSBA version rows carry their majors (`major_id` 13/14/16 and 2/3/4);
  - every other row is NULL;
  - `curriculum_undecided_majors` exists and is empty.
- [ ] **Step 4:** Add a short "Curriculum per major ✅ (Dec 6)" note to `MD/27_Cleanup_Plan.md`'s open items only
  if it lists the majors problem; otherwise skip.
