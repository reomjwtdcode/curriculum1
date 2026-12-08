# Remove Program Requests and "Students without a major" Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Delete the program request feature and the "Students without a major" page, with their code, tests, docs and database tables, without changing anything else the module does.

**Architecture:** Pure removal. Program requests were mixed into the program list (`ProgramManifest::reference()`), access (`AccessScope`) and CAIS mapping (`ProgramMappings`); those branches go and the inventory-only paths stay as they are. The undecided-major page and `EffectiveCurricula::forStudent()` go; `newestUsable()`/`key()` stay for the catalog. Two new migrations drop the three tables.

**Tech Stack:** Laravel 10, PHP 8.4 (Herd), Blade, Tailwind, native ES modules, PHPUnit, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-08-remove-program-requests-and-undecided-majors-design.md`

## Global Constraints

- PHP commands use `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan ...` (the `php` on PATH is 8.3).
- Full PHP suite: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`. JS: `npm test`.
- PSR-12; run `vendor/bin/pint` on changed PHP files (not on migrations already applied).
- **No commits** unless the developer asks (CLAUDE.md). Where a task would commit, stop instead.
- **No migration on a real database and no `cache:clear`** without asking the developer first.
- Record-level checks stay in `AccessScope` only.
- Stay: `curriculum_versions.major_id`, `EffectiveCurricula::newestUsable()` and `key()`, the permissions
  `curricula.create`, `curricula.return`, `curricula.manage-access`, `curricula.manage-version`, every old migration
  file, and everything under `docs/superpowers/` except this plan and its spec.
- The MD/27 "Later" item "Assign a student's curriculum from their ID number" **stays**, marked undecided.
- Every doc that describes removed behaviour is updated in the same task (CLAUDE.md).

## Review Focus

1. A Chair (no department) with a leftover `program-…` row in `curriculum_program_assignments`: pages load, the key
   grants nothing, no error. Test in Task 1.
2. A saved curriculum whose program is a removed requested program (`program_key` = `program-…`): the catalog still
   loads for the Super Admin and shows it as "Unassigned program". Test in Task 1.
3. An old bookmark to `/curricula/programs` or `/curricula/undecided-majors`: 404, not 500. Tests in Tasks 1 and 2.
4. The drop migration on a database where the tables never existed (the test server's new accounts database): runs
   without error. Test in Task 3.
5. OLOI's curriculum submit/approve/return confirmations after the program-request branch leaves
   `approval-actions.js`: the existing curriculum cases in `tests/js/approval-actions.test.js` still pass (Task 1).

---

### Task 1: Remove program requests

**Files:**
- Delete: `app/Http/Controllers/Curriculum/Shared/ProgramController.php`, `app/Http/Requests/Curriculum/ProgramRequest.php`,
  `app/Data/Curriculum/ProgramSubmission.php`, `app/Factories/Curriculum/ProgramPageFactory.php`,
  `app/Services/Curriculum/Reference/ProgramRequestService.php`, `app/Models/Curriculum/RequestedProgram.php`,
  `app/Models/Curriculum/ProgramMajor.php`, `resources/views/curriculum/shared/programs/` (whole folder),
  `public/js/programs/` (whole folder), `tests/Feature/CurriculumProgramRequestTest.php`,
  `tests/Feature/RequestedProgramOwnershipTest.php`, `tests/js/programs.test.js`
- Modify: `routes/web.php` (import line 16; routes at lines 108–116 and 123–129), `app/Services/Curriculum/Reference/ProgramManifest.php`,
  `app/Services/Curriculum/Access/AccessScope.php`, `app/Services/Curriculum/Reference/ProgramMappings.php`,
  `app/Services/Curriculum/Reference/LocalReferenceSeeder.php`, `resources/views/components/curriculum/workspace.blade.php`,
  `resources/views/index.blade.php`, `public/js/app.js`, `public/js/approval/approval-actions.js`,
  `resources/css/app.css` (`.program-request-metadata`, 3 rules), `tests/TestCase.php`,
  `tests/Feature/CurriculumAccessTest.php`, `tests/Feature/CurriculumChairScopeTest.php`,
  `tests/Feature/CurriculumPublicationTest.php`, `tests/js/approval-actions.test.js`
- Docs: `MD/19_Department_Program_Relationships.md`, `MD/31_Roles_and_Permissions.md`, `MD/Codebase_Explained.md`,
  `docs/curriculum-module.md`, `DESIGN.md`, `MD/guidelines/02-coding-standards.md`
- Test: `tests/Feature/RemovedFeaturesTest.php` (new)

**Interfaces:**
- Produces: `ProgramManifest::reference(): array` returns inventory programs plus their base programs only;
  `ProgramManifest::requestedProgramEntries()` no longer exists. `AccessScope::assignedUsing(User $user, string $program, ?Collection $assignments): bool`
  (the `$requested` parameter is gone). `RemovedFeaturesTest` with a private `user(string $role): User` helper
  (factory user + `assignRole`), which Task 2 reuses.

- [ ] **Step 1: Record the baseline**

Run the full PHP suite and `npm test`; write the pass/skip counts down. Save the routes:
`& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan route:list --json > <scratchpad>\routes-before.json`

- [ ] **Step 2: Write the failing tests** in `tests/Feature/RemovedFeaturesTest.php`

```php
public function test_program_request_routes_are_gone(): void
{
    foreach (['curricula.programs', 'curricula.programs.show', 'curricula.programs.review', 'curricula.programs.department',
        'curricula.programs.create', 'curricula.programs.store', 'curricula.programs.update'] as $name) {
        $this->assertFalse(Route::has($name), $name);
    }
    $this->actingAs($this->user(Roles::SUPER_ADMIN))->get('/curricula/programs')->assertNotFound();
}

public function test_the_menu_has_no_program_requests(): void
{
    $this->actingAs($this->user(Roles::SUPER_ADMIN))->get(route('curricula.access'))->assertOk()->assertDontSee('Program requests');
    $this->actingAs($this->user(Roles::CHAIR))->get(route('curricula.approval-status'))->assertOk()->assertDontSee('Program requests');
}

public function test_a_leftover_requested_program_assignment_grants_nothing(): void
{
    $chair = $this->user(Roles::CHAIR); // no department: uses assignment rows
    ProgramAssignment::create(['user_id' => $chair->id, 'program_key' => 'program-00000000-0000-0000-0000-000000000001']);
    $scope = app(AccessScope::class);
    $this->assertFalse($scope->assigned($chair, 'program-00000000-0000-0000-0000-000000000001'));
    $this->assertNotContains('program-00000000-0000-0000-0000-000000000001', $scope->programKeys($chair));
    $this->actingAs($chair)->get(route('curricula.approval-status'))->assertOk();
}

public function test_a_curriculum_saved_under_a_requested_program_still_shows_in_the_catalog(): void
{
    // Insert one CurriculumPublication (same shape as other tests that create publication rows) whose
    // record()['program_id'] is 'program-00000000-0000-0000-0000-000000000001' and whose name is
    // 'Removed Request Curriculum'.
    $this->actingAs($this->user(Roles::SUPER_ADMIN))->get('/?scope=all')
        ->assertOk()->assertSee('Removed Request Curriculum')->assertSee('Unassigned program');
}
```

- [ ] **Step 3: Run them and see the first two fail**

Run: `... artisan test --compact --filter=RemovedFeaturesTest`
Expected: `test_program_request_routes_are_gone` and `test_the_menu_has_no_program_requests` FAIL. The other two may already
pass; they guard the removal.

- [ ] **Step 4: Delete the program-request files** listed under "Delete" above.

- [ ] **Step 5: Remove the routes** (the 7 routes and the `ProgramController` import in `routes/web.php`). The comment
"Creating and editing curricula and program requests." becomes "Creating and editing curricula.".

- [ ] **Step 6: Simplify the code that used requested programs**
- `ProgramManifest`: delete `requestedProgramEntries()` and the `array_push(...)` line in `reference()`; the
  `inventoryPrograms()` docblock drops "and approved program requests"; remove the `RequestedProgram` import.
- `AccessScope`: delete `requestedEntries()`, `requestedEntriesFor()`, the `$requested` parameter of `assignedUsing()`,
  `canViewUsing()` and their callers, the `program-` branches (lines 118–120 and 129–134 become the inventory-only form:
  `$entry = collect($manifest->inventoryPrograms())->firstWhere('id', $program)`, then the specialty fallback without the
  `str_starts_with` guard), and the `program_request_id` branch (lines 138–140). Remove the `ProgramRequestService` import;
  the class comment and the `assigned()` docblock stop mentioning requested programs.
- `ProgramMappings::program()`: delete the `program_request_id` branch and the `RequestedProgram` import (and `DB` if unused).
- `LocalReferenceSeeder::run()`: delete the `array_filter` line that skips `program_request_id`.

- [ ] **Step 7: Remove the front-end pieces**
- `workspace.blade.php`: delete the `programs` menu entry.
- `index.blade.php`: `default => ['catalog', 'Curriculum explorer']`; delete the `curriculum.shared.programs.` branch that
  sets `$browserModule = 'programs'`.
- `public/js/app.js`: delete the `screen === "programs"` branch.
- `approval-actions.js`: delete the `form.dataset.programRequest` block in `confirmationMessage()`; the comments that
  mention program requests (lines ~58 and ~67) now talk about curricula only.
- `resources/css/app.css`: delete the three `.program-request-metadata` rules.

- [ ] **Step 8: Update the tests that touched program requests**
- `tests/TestCase.php` and `CurriculumAccessTest.php`: drop the four migrations `2026_10_21_000005`, `2026_10_21_000006`,
  `2026_10_22_000001`, `2026_11_23_000001` from the setup lists. In `TestCase`, the comment "Needs the role fixture: the
  manifest also reads approved program requests." loses its second half.
- `CurriculumChairScopeTest`: delete `test_department_chair_sees_their_own_program_request_and_its_curricula` and its
  now-unused imports.
- `CurriculumPublicationTest`: delete `test_approved_program_accepts_a_no_major_no_electives_curriculum_and_requires_separate_review`.
- `tests/js/approval-actions.test.js`: delete the program-request cases (the three `/… program/i` rows of the
  confirmation table, the `action === 'return'` program flag, and `program request approve has no date field and still
  confirms`); the file-top comment says `chedDate: undefined = the form has no CHED date field`.

- [ ] **Step 9: Update the docs** listed under "Docs": `MD/19` "Requested programs" section becomes one dated line
("Removed Dec 8, 2026: programs come only from `database/imports/clsu-programs.json`; a developer adds new ones");
`MD/31`, `MD/Codebase_Explained.md`, `docs/curriculum-module.md`, `DESIGN.md`: remove program-request descriptions
(dated history lines may stay, marked removed); `02-coding-standards.md` naming example `RequestedProgram` → `CurriculumProposal`.

- [ ] **Step 10: Run the tests and see them pass**

Run: `... artisan test --compact --filter=RemovedFeaturesTest`, then the full PHP suite, then `npm test`.
Expected: all pass. The suite count drops by the deleted tests (9 + 14 + 2 PHP, plus the removed cases) and rises by 4.

- [ ] **Step 11: Stop.** No commit (CLAUDE.md); report to the developer.

### Task 2: Remove "Students without a major"

**Files:**
- Delete: `app/Http/Controllers/Curriculum/SuperAdmin/UndecidedMajorController.php`,
  `app/Http/Requests/Curriculum/UndecidedMajorRequest.php`, `app/Models/Cais/UndecidedMajor.php`,
  `app/Services/Curriculum/Catalog/UndecidedMajors.php`, `resources/views/curriculum/super-admin/undecided-majors/`,
  `tests/Feature/UndecidedMajorsTest.php`
- Modify: `routes/web.php` (import line 21; lines 75–80), `app/Factories/Curriculum/PageFactory.php` (import, constructor
  parameter, `undecidedMajors()`), `app/Services/Curriculum/Catalog/EffectiveCurricula.php`,
  `app/Services/Curriculum/Access/Roles.php` (Super Admin description), `workspace.blade.php`, `index.blade.php`,
  `tests/Feature/EffectiveCurriculaTest.php`, `tests/Feature/RemovedFeaturesTest.php`
- Docs: `MD/26_Admin_Curriculum_Management.md`, `MD/31_Roles_and_Permissions.md`, `MD/Codebase_Explained.md`,
  `docs/curriculum-module.md`, `docs/curriculum-erd.md`, `AGENTS.md`

**Interfaces:**
- Consumes: `RemovedFeaturesTest::user()` from Task 1.
- Produces: `EffectiveCurricula` with only `key(int $courseId, ?int $majorId): string` and `newestUsable(): array`.

- [ ] **Step 1: Write the failing tests** in `RemovedFeaturesTest`

```php
public function test_students_without_a_major_is_gone(): void
{
    $this->assertFalse(Route::has('curricula.undecided-majors'));
    $this->assertFalse(Route::has('curricula.undecided-majors.update'));
    $this->assertFalse(method_exists(EffectiveCurricula::class, 'forStudent'));
    $admin = $this->user(Roles::SUPER_ADMIN);
    $this->actingAs($admin)->get('/curricula/undecided-majors')->assertNotFound();
    // The menu label and the Super Admin's role description on the access page.
    $this->actingAs($admin)->get(route('curricula.access'))->assertOk()
        ->assertDontSee('Students without a major')->assertDontSee('students without a major');
}
```

- [ ] **Step 2: Run it and see it fail**

Run: `... artisan test --compact --filter=test_students_without_a_major_is_gone`. Expected: FAIL (the route exists).

- [ ] **Step 3: Delete the files** listed under "Delete"; remove the routes, the import, the menu entry, the two
`index.blade.php` mentions (the `match` arm and the `'curriculum.super-admin.undecided-majors.index'` item in the
`static` list), and `PageFactory::undecidedMajors()` with its `UndecidedMajors` constructor parameter and import.

- [ ] **Step 4: Trim `EffectiveCurricula`**: delete `forStudent()` and the `UndecidedMajor` import. Class docblock:
"Marks the newest usable curriculum per program and major (highest `tbl_curriculum.id` among `curriculum_versions` rows
with status 1), for the catalog's current-curriculum marker (`CaisCatalogReader`). CAIS picks each student's curriculum
itself, from the year in the student's ID number (Dec 8, 2026; docs/curriculum-erd.md)."
In `Publisher.php` line ~125, the comment names CAIS's own picking instead of `EffectiveCurricula`.

- [ ] **Step 5: Super Admin description** in `Roles::DESCRIPTIONS`: "Manages users and their roles, sets version numbers
and deletes curricula. Can also do everything the OAD Admin and the OLOI Approver can."

- [ ] **Step 6: Update `EffectiveCurriculaTest`**: keep the two migration tests and
`test_newest_usable_is_grouped_by_program_and_major`. Rewrite `test_the_newest_usable_version_of_a_major_wins` on
`newestUsable()`: `assertSame(3, newestUsable()['1001:5001'])`, then after setting curriculum 3 to status 0,
`assertSame(1, newestUsable()['1001:5001'])`. Delete the other five `forStudent()` tests and the `UndecidedMajor` import.

- [ ] **Step 7: Update the docs.** `docs/curriculum-erd.md` "Picking a student's curriculum" becomes: CAIS picks by
the student's ID year (24-xxxx → the newest curriculum of the program and major whose effective year is not later than
2024; no major = `null`); the module supplies `course_id`, `major_id`, `effective_year` and `status` in
`curriculum_versions`; a blank effective year ("Not confirmed") cannot be matched. Delete its SQL, and the
`curriculum_undecided_majors` table from the ERD text. `MD/26` "Students without a major" section, `MD/31`,
`MD/Codebase_Explained.md`, `docs/curriculum-module.md`, `AGENTS.md`: remove or mark removed (Dec 8, 2026).

- [ ] **Step 8: Run the tests and see them pass**: the filter, then the full PHP suite. Expected: all pass.

- [ ] **Step 9: Stop.** No commit; report.

### Task 3: Drop the three tables

**Files:**
- Create: `database/migrations/2026_12_08_000001_drop_curriculum_program_requests.php`,
  `database/migrations/cais/2026_12_08_000001_drop_curriculum_undecided_majors.php`
- Modify: `tests/TestCase.php` (after line 169, run the new CAIS migration's `up()`), `MD/27_Cleanup_Plan.md`
- Test: `tests/Feature/RemovedFeatureTablesMigrationTest.php` (new)

**Interfaces:**
- Consumes: nothing from Tasks 1–2 (the tests build their own tables from the old migration files).

- [ ] **Step 1: Write the failing tests** in `RemovedFeatureTablesMigrationTest`

```php
public function test_program_request_tables_are_dropped_and_rollback_restores_them(): void
{
    // Fresh in-memory SQLite connection as default; run the old migrations 2014_10_12_000000 (users),
    // 2026_10_21_000005, 2026_10_21_000006, 2026_10_22_000001, 2026_11_23_000001.
    $drop->up();
    $this->assertFalse($schema->hasTable('curriculum_program_requests'));
    $this->assertFalse($schema->hasTable('curriculum_program_majors'));
    $drop->down();
    $this->assertTrue($schema->hasColumns('curriculum_program_requests', ['id', 'user_id', 'college_key', 'name',
        'major_name', 'identity_hash', 'status', 'edit_count', 'returned_edit_count', 'remarks', 'history', 'course_id',
        'major_id', 'mapping_database', 'checklist_structure', 'department_key', 'created_at', 'updated_at']));
    $this->assertTrue($schema->hasColumns('curriculum_program_majors', ['id', 'program_request_id', 'entry_key', 'name',
        'name_key', 'position', 'major_id', 'created_at', 'updated_at', 'deleted_at']));
}

public function test_dropping_program_request_tables_that_never_existed_is_fine(): void
{
    // Fresh connection with only the users table.
    $drop->up();
    $this->assertFalse($schema->hasTable('curriculum_program_requests'));
}

public function test_undecided_majors_table_is_dropped_and_rollback_restores_it(): void
{
    // CAIS test connection: TestCase already ran the drop.
    $this->assertFalse($cais->hasTable('curriculum_undecided_majors'));
    $drop->down();
    $this->assertTrue($cais->hasColumns('curriculum_undecided_majors', ['id', 'course_id', 'major_id', 'set_by', 'created_at', 'updated_at']));
    $drop->up();
    $this->assertFalse($cais->hasTable('curriculum_undecided_majors'));
}
```

Run migrations the way `EffectiveCurriculaTest::migrate()` does (set `database.default` for the call, restore in `finally`).

- [ ] **Step 2: Run them and see them fail** (`--filter=RemovedFeatureTablesMigrationTest`). Expected: FAIL, the
migration files do not exist.

- [ ] **Step 3: Write the two migrations.** `up()`: `Schema::dropIfExists` on `curriculum_program_majors`, then
`curriculum_program_requests` / on `curriculum_undecided_majors`. `down()`: recreate each table **empty**, with the
same columns, types, keys and indexes as the old migrations ended up with (copy from `2026_10_21_000005`,
`2026_10_21_000006`, `2026_10_22_000001`, `2026_11_23_000001` / from `2026_12_06_000001`), without their data-filling
code. A docblock says why (spec link) and that `down()` brings the tables back empty.

- [ ] **Step 4: `TestCase`** runs `cais/2026_12_08_000001_drop_curriculum_undecided_majors.php` right after the Dec 6
migration, so tests match the real CAIS database.

- [ ] **Step 5: Run the tests and see them pass**: the filter, then the full PHP suite (`EffectiveCurriculaTest`'s
migration tests must still pass: the Dec 6 `down()` uses `dropIfExists`).

- [ ] **Step 6: `MD/27_Cleanup_Plan.md`**: a new dated section "Program requests and Students without a major removed
(Dec 8, 2026)": why (CAIS picks by ID year; no requests for now), what went, the new migrations and how to run them
(the commands in Task 4 Step 6), and that the cloud test server needs them after its other pending migrations. The
"Later" item becomes: "Assign a student's curriculum from their ID number (override for shifters/transferees). Not
decided (Dec 8, 2026): whether this module or CAIS does this; the developer will confirm."

- [ ] **Step 7: Stop.** No commit; report.

### Task 4: Final checks, then ask before touching the databases

- [ ] **Step 1:** Full PHP suite and `npm test` pass; compare counts with the Task 1 baseline and explain the difference.
- [ ] **Step 2:** `route:list --json` again; the only difference from `routes-before.json` is the 9 removed route names.
- [ ] **Step 3:** No `RequestedProgram`, `ProgramRequest`, `ProgramMajor`, `ProgramSubmission`, `UndecidedMajor`,
`forStudent`, `program_request` or `programRequest` in `app/`, `routes/`, `resources/`, `public/js/`, `tests/`
(outside the old migrations and the new drop migrations/tests).
- [ ] **Step 4:** `vendor/bin/pint --test` on the changed PHP files; `npm run build`.
- [ ] **Step 5:** Browser (via `/local/roles`): as Super Admin and as Department Chair the menu shows neither item;
catalog, drafts, approval status, approvals and Manage access open; no console errors.
- [ ] **Step 6: Stop and ask the developer** before running anything on their databases. When they say yes:
  1. Back up to `storage/app/backups/2026-12-08-before-removal/` (copy of `database/curriculum-access.sqlite`, dump of
     `curriculum_undecided_majors`).
  2. Preview: `... artisan migrate --pretend --database=curriculum_access --path=database/migrations/2026_12_08_000001_drop_curriculum_program_requests.php`
     and `... artisan migrate --pretend --database=cais_migrations --path=database/migrations/cais`.
  3. Run the same two commands without `--pretend`; confirm the three tables are gone.
