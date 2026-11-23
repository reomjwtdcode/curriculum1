# Requested Program Ownership Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An approved requested program belongs to the requesting chair's department, so every chair of that department can create its curricula, and Admin can change the department.

**Architecture:** A nullable `department_key` column on `curriculum_program_requests` (format `<college>:<department>`, like
`users.curriculum_department_key`). `ProgramManifest` puts that department (role `primary`) into the requested program's
list entries, so the catalog shows it. `AccessScope`'s department-chair rule finds requested programs among those
entries. Admin changes it through a new `PUT /curricula/programs/{program}/department` route on the program request page.

**Tech Stack:** Laravel 10, Blade, Tailwind, PHPUnit (in-memory SQLite fixtures from `tests/TestCase.php`).

**Spec:** `docs/superpowers/specs/2026-11-23-requested-program-ownership-design.md`

## Global Constraints

- PHP 8.4 via Herd for every command: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan ...` (the `php` on PATH is 8.3).
- Record-level access rules live only in `app/Services/Curriculum/Access/AccessScope.php`. Routes keep coarse guards (`can:...`).
- Admin = permission `curricula.manage-access`. Only Admin changes the department; OLOI does not pick it at approval.
- One department per requested program, role `primary`; no supporting departments.
- `department_key` is **not** mass assignable (same rule as `users.curriculum_department_key`): set it as a property. Test fixtures use `forceFill()`.
- Department changes are not written to the request's `history`.
- Do **not** commit (the developer commits, only when asked). Do **not** run any migration on the developer's database without asking.
- PSR-12; one-line docblock on every new public method. Tailwind classes already in use (`panel`, `field-label`, `control`, `button-primary`, `text-muted`).
- Exact UI copy:
  - heading `Owning department`
  - help `Chairs of this department can create curricula for this program once it is approved.`
  - empty state `No department yet`
  - placeholder option `Choose a department`
  - button `Save department`
  - flash `Owning department saved.`
  - validation `Choose a department in this program's college.`
  - approved line with a department: `Approved. Chairs of {department name} can now create curricula for this program.`
  - approved line without one: `Approved. Admin must set the owning department before Department Chairs can create curricula for it.`
- Run the whole suite after each task: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`.

## Review Focus

1. **Unknown department** (a department later removed from `database/imports/clsu-programs.json`, e.g. `agriculture:engineering-science`):
   - nobody gets the program;
   - the catalog entry has `departments` = `[]`;
   - the page shows `No department yet` instead of crashing.
   - Covered in Task 2 (access) and Task 4 (page).
2. **List checks vs single checks:** for a requested program, `viewChecker()`/`compareChecker()` (preloaded) must answer exactly
   like `canView()`/`canCompare()` (lazy). Covered in Task 2.
3. **Majors of a "separate checklist" program:** the major entries (`entry_key`) must inherit the department, otherwise a
   chair can't create the major's curriculum. Covered in Task 2.
4. **Tampered department:** Admin posting a department from another college, or an empty value, gets 422 and nothing
   changes. Covered in Task 4.
5. **Chairs with a program list (no department) must not lose requested programs** in their college. Covered in Task 2.

---

### Task 1: The `department_key` column, filled for existing requests

**Files:**
- Create: `database/migrations/2026_11_23_000001_add_department_to_program_requests.php`
- Modify: `tests/TestCase.php:32-41` (migration list)
- Modify: `tests/Feature/CurriculumAccessTest.php:~33` (its own migration list)
- Create: `tests/Feature/RequestedProgramOwnershipTest.php`

**Interfaces:**
- Produces: column `curriculum_program_requests.department_key` (`string(191)`, nullable). It is read as
  `$requestedProgram->department_key` and is not in `$fillable`.
- Produces (test file): `RequestedProgramOwnershipTest` with private helpers used by later tasks:
  - `departmentChair(string $department): User`: a CHAIR user, assigned with
    `app(AccessManager::class)->assignDepartment($this->admin, $user, Roles::CHAIR, <college>, $department)`, where
    `<college>` is the part of `$department` before the `:`.
  - `requestedProgram(User $author, string $college, ?string $department, string $status = 'approved', array $majors = []): RequestedProgram`:
    - creates the row with `RequestedProgram::create([...])`, using a unique name and `identity_hash`, `history` `[]`,
      `course_id` 1001, `mapping_database` `':memory:'` and `checklist_structure` `'separate'`;
    - sets the department with `forceFill(['department_key' => $department])->save()`;
    - creates one `ProgramMajor` per name (`id` uuid, `program_request_id`, `entry_key` = `programKey().'-major-'.id`, `name`, `position`).
  - `$this->admin`: an ADMIN user, created in `setUp()`.

- [ ] **Step 1: Write the failing test** `test_migration_fills_the_authors_department_only_within_the_requests_college`.
  Arrange:
  - `$chair = departmentChair('agriculture:animal-science')`, and `$listChair = auth()->user()` (no department).
  - Require the migration file, set `config(['database.default' => 'role_fixture'])` and call `down()`. Use `try/finally`
    to restore the old default, like `CurriculumProgramRequestTest::test_migration_preserves_legacy_single_major_keys_and_mapping`.
  - Create requests A (`$chair`, `agriculture`), B (`$chair`, `science`) and C (`$listChair`, `agriculture`) with
    `RequestedProgram::create` and **no** department.
  - Call `up()`.

  Assert:
  ```php
  $this->assertSame('agriculture:animal-science', $a->fresh()->department_key);
  $this->assertNull($b->fresh()->department_key);
  $this->assertNull($c->fresh()->department_key);
  ```
- [ ] **Step 2: Run it and check that it fails.**
  `... artisan test --compact --filter=RequestedProgramOwnershipTest`. Expected: FAIL (the migration file does not exist).
- [ ] **Step 3: Write the migration.**
  - `up()`:
    - add `$table->string('department_key', 191)->nullable();` with the comment
      `// Owning department (<college>:<department>) from the local manifest; not a CAIS ID.`;
    - then backfill in PHP with `DB::table('curriculum_program_requests')` and `DB::table('users')`: give each row its
      author's `curriculum_department_key`, only when that key starts with `college_key.':'`.
  - `down()`: drop the column.
  - Add the file name after `2026_10_22_000001_add_program_checklist_structure.php` in `tests/TestCase.php` and in
    `CurriculumAccessTest`'s list.
- [ ] **Step 4: Run the test (PASS), then the whole suite** (expected: the baseline count, plus 1, still 2 skipped).

### Task 2: Department chairs get the requested programs of their department

**Files:**
- Modify: `app/Models/Curriculum/RequestedProgram.php:65-83` (`referenceEntries`)
- Modify: `app/Services/Curriculum/Reference/ProgramManifest.php:121-147` (`reference`, new `requestedProgramEntries`)
- Modify: `app/Services/Curriculum/Access/AccessScope.php:33-130` (`programKeys`, `assignedUsing`, `viewChecker`, `compareChecker`)
- Modify: `tests/Feature/CurriculumChairScopeTest.php:67-90`
- Test: `tests/Feature/RequestedProgramOwnershipTest.php`

**Interfaces:**
- Consumes: `department_key` (Task 1).
- Produces:
  - `RequestedProgram::referenceEntries(array $departments = []): array`: every entry (the base and each major) has a
    `departments` key holding `$departments`.
  - `ProgramManifest::requestedProgramEntries(): array`: a list of the list entries of **approved** requests (with
    majors, ordered by name; `[]` if the table doesn't exist).
    - The departments value is `[[...$inventoryDepartment, 'role' => 'primary']]` when `department_key` matches an id
      in `inventoryReference()['departments']`, otherwise `[]`.
    - `reference()` appends these instead of its inline loop.
  - `AccessScope::assignedUsing(User $user, string $program, ?Collection $assignments, ?Collection $requested = null): bool`:
    - for a department chair, when the program isn't in the inventory and starts with `program-`, it looks the entry up
      in `$requested`, keyed by entry `id`;
    - `$requested` is built lazily by the new private `requestedEntries(): Collection`
      (`collect(app(ProgramManifest::class)->requestedProgramEntries())->keyBy('id')`);
    - then it applies the same `departments` check as inventory programs.
  - `programKeys()`, `viewChecker()` and `compareChecker()` build `requestedEntries()` once per list when
    `$user->curriculum_department_key !== null`, and pass it in.
  - Chairs without a department: unchanged (the college rule).

- [ ] **Step 1: Write the failing tests** in `RequestedProgramOwnershipTest`:
  - `test_chairs_of_the_owning_department_get_the_approved_program_and_its_majors`:
    - the request is owned by `agriculture:animal-science` and has the major `Dairy`;
    - `$chair` is assigned to that department before the request exists, `$nextChair` after it, and `$other` to
      `agriculture:crop-science`;
    - `$base = $program->programKey()`, `$major = $program->majors->first()->entry_key`.
    ```php
    $scope = app(AccessScope::class);
    $this->assertTrue($scope->assigned($chair, $base));
    $this->assertTrue($scope->assigned($nextChair, $major));
    $this->assertTrue($scope->canCreate($nextChair, $base));
    $this->assertFalse($scope->assigned($other, $base));
    $this->assertContains($base, $scope->programKeys($chair));
    $this->assertNotContains($base, $scope->programKeys($other));
    foreach ([$chair, $other] as $user) {
        $record = ['id' => 'ownership-test', 'program_id' => $base, 'approval_status' => 'draft'];
        $this->assertSame($scope->canView($user, $record), $scope->viewChecker($user)($record));
        $this->assertSame($scope->canCompare($user, $record), $scope->compareChecker($user)($record));
    }
    $entry = collect(app(ProgramManifest::class)->reference()['programs'])->firstWhere('id', $base);
    $this->assertSame(['agriculture:animal-science'], array_column($entry['departments'], 'id'));
    $this->assertSame('primary', $entry['departments'][0]['role']);
    ```
  - `test_a_draft_request_is_not_offered_to_its_department`: same department, `status` `'draft'` →
    `assertFalse($scope->assigned($chair, $program->programKey()))`.
  - `test_an_unknown_department_grants_no_one`: `department_key` `'agriculture:engineering-science'` →
    `assigned()` is false for an `agriculture:animal-science` chair, and the reference entry's `departments === []`.
  - `test_chairs_with_a_program_list_keep_the_college_rule`: a request in `agriculture`, owned by `agriculture:crop-science`
    → `assertTrue($scope->assigned(auth()->user(), $program->programKey()))` (the TestCase chair is assigned every manifest program).
  - In `CurriculumChairScopeTest`, rename the test to `test_department_chair_sees_their_own_program_request_and_its_curricula`:
    - set `department_key` to `self::DEPARTMENT` with `forceFill`;
    - change the three "not yet" asserts to `assertTrue(assigned)`, `assertTrue(canCreate)` and `assertContains(programKeys)`;
    - delete the "Today's behavior" comment.
- [ ] **Step 2: Run the tests and check that they fail.** `--filter="RequestedProgramOwnershipTest|CurriculumChairScopeTest"`.
  Expected: FAIL on `assertTrue($scope->assigned($chair, $base))`, and on the missing `departments` key.
- [ ] **Step 3: Implement** `referenceEntries(array $departments = [])`, `ProgramManifest::requestedProgramEntries()`
  (and `reference()` using it), then the `AccessScope` changes listed in Interfaces. Update the `assigned()` docblock:
  "department chairs: the program's departments in the inventory, or a requested program's owning department".
- [ ] **Step 4: Run the filtered tests (PASS), then the whole suite** (0 failed, 2 skipped).

### Task 3: A new request records the requesting chair's department

**Files:**
- Modify: `app/Services/Curriculum/Reference/ProgramRequestService.php:59-102` (`save`)
- Test: `tests/Feature/RequestedProgramOwnershipTest.php`

**Interfaces:**
- Consumes: `department_key` (Task 1).
- Produces: `save()` behaviour only (the signature is unchanged).
  - On create: `department_key` = the actor's `curriculum_department_key` when it starts with `$input->college.':'`, otherwise `null`.
  - On edit: if `college_key` changes, `department_key` becomes `null`; otherwise it is kept.

- [ ] **Step 1: Write the failing tests:**
  - `test_a_new_request_records_the_requesting_chairs_department`:
    - `actingAs(departmentChair('agriculture:animal-science'))->post('/curricula/programs', ['college' => 'agriculture', 'name' => 'Bachelor of Science in Ownership Test Program'])->assertRedirect()`;
    - `assertSame('agriculture:animal-science', RequestedProgram::firstOrFail()->department_key)`.
  - `test_a_chair_without_a_department_records_none`: the same post as `auth()->user()` → `assertNull(...->department_key)`.
  - `test_changing_the_college_clears_the_department`:
    - as `auth()->user()`, post a draft in `agriculture`, then `forceFill(['department_key' => 'agriculture:crop-science'])`;
    - `put('/curricula/programs/{id}', [...same college, 'name' => '... Renamed', 'revision' => 1])` → department kept;
    - `put(... 'college' => 'science', 'revision' => <fresh edit_count>)` → `assertNull`.
- [ ] **Step 2: Run them and check that they fail** (the department stays `null` on create).
- [ ] **Step 3: Implement it in `save()`:**
  - set the property on the new model;
  - after `fill()`, when `$id && $program->isDirty('college_key')`, set it to `null`.
- [ ] **Step 4: Run the filtered tests (PASS), then the whole suite.**

### Task 4: Admin sets the owning department on the program request page

**Files:**
- Modify: `routes/web.php:~72-75` (program requests block)
- Create: `app/Http/Requests/Curriculum/ProgramDepartmentRequest.php`
- Modify: `app/Http/Controllers/Curriculum/Shared/ProgramController.php`
- Modify: `app/Services/Curriculum/Reference/ProgramRequestService.php` (new `setDepartment`)
- Modify: `app/Factories/Curriculum/ProgramPageFactory.php:42-66` (`form`)
- Create: `resources/views/curriculum/shared/programs/partials/department.blade.php`
- Modify: `resources/views/curriculum/shared/programs/show.blade.php` (include the partial after the details, in both branches; line 144 text)
- Test: `tests/Feature/RequestedProgramOwnershipTest.php`

**Interfaces:**
- Consumes: `department_key` (Task 1); the access rule (Task 2).
- Produces:
  - Route `PUT /curricula/programs/{program}/department`, `->whereUuid('program')`,
    `->middleware(['can:curricula.manage-access', 'throttle:curriculum-save'])`, name `curricula.programs.department`.
  - `ProgramDepartmentRequest`:
    - `authorize()` returns `true`, with the comment "The program service checks the permission and the college.";
    - `rules()`: `['department' => ['required', 'string', 'max:191']]`.
  - `ProgramController::department(ProgramDepartmentRequest $request, string $program, ProgramRequestService $programs): RedirectResponse`
    → `savedRedirect(route('curricula.programs.show', $program), 'Owning department saved.')`.
  - `ProgramRequestService::setDepartment(User $actor, string $id, string $department): RequestedProgram`:
    - `abort_unless($actor->can('curricula.manage-access'), 403)`, then `findOrFail`;
    - the department must be an id in `programManifest->reference()['departments']` with
      `college_id === $program->college_key`, otherwise
      `ValidationException::withMessages(['department' => "Choose a department in this program's college."])`;
    - set and save the department.
  - `ProgramPageFactory::form()` adds:
    - `departmentChoices`: that college's departments (`id`, `name`), `[]` for a new request;
    - `owningDepartment`: the matching department or `null`;
    - `canSetDepartment`: `$actor->can('curricula.manage-access')`.
  - The partial is a `panel` with the heading `Owning department`:
    - if `canSetDepartment`: a `PUT` form with `@csrf`, the select `name="department"` (placeholder `Choose a department`,
      the current one selected) and the button `Save department`;
    - otherwise the department's name, or `No department yet`;
    - both show the help line.

- [ ] **Step 1: Write the failing tests:**
  - `test_admin_moves_the_program_and_access_moves_with_it`:
    - an approved request owned by `agriculture:animal-science`, with `$animal` and `$crop` chairs;
    - `actingAs($this->admin)->put(route('curricula.programs.department', $program->id), ['department' => 'agriculture:crop-science'])->assertStatus(303)->assertRedirect(route('curricula.programs.show', $program->id))->assertSessionHas('curriculum-success', 'Owning department saved.')`;
    - the department is now `agriculture:crop-science`, `assigned($animal, ...)` is false and `assigned($crop, ...)` is true.
  - `test_only_admin_sets_the_department`: a CHAIR and an OLOI user each `put(...)` → `assertForbidden()`; the department is unchanged.
  - `test_department_must_belong_to_the_programs_college`:
    - Admin `putJson` with `'science:chemistry'`, then with `''`;
    - each gives `assertUnprocessable()->assertJsonValidationErrors('department')`, and the department is unchanged.
  - `test_the_page_shows_the_form_to_admin_and_the_name_to_others`:
    - `$name` = the reference department name for `agriculture:animal-science`;
    - Admin `get(show)` → `assertSee('Owning department')`, `assertSee('Save department')`, `assertSee($name)`;
    - the department chair → `assertSee($name)` and `assertDontSee('Save department')`;
    - a request with `department_key` `'agriculture:engineering-science'` → `assertSee('No department yet')`.
- [ ] **Step 2: Run them and check that they fail** (404 for the route, and `Owning department` missing).
- [ ] **Step 3: Implement** the route, form request, controller method, service method, page-factory data, partial, and
  the line-144 text (both versions from Global Constraints). Run `npm run build` if the partial uses a new Tailwind class.
- [ ] **Step 4: Run the filtered tests (PASS), then the whole suite** (0 failed, 2 skipped).

### Task 5: Docs, the local migration, and a browser check

**Files:**
- Modify: `MD/19_Department_Program_Relationships.md`:
  - replace the "If a program came from an approved program request" If/Then with the new rules (owning department, Admin
    changes it, unknown department grants no one, program-list chairs unchanged);
  - add the migration and `ProgramDepartmentRequest` to "Files Used";
  - in the Deployment note, add the new migration.
- Modify: `MD/27_Cleanup_Plan.md`:
  - Step 4's open question becomes "**Answered Nov 23, 2026**: the requesting chair's department (Admin can change it); built, see MD/19";
  - "Questions for the project lead": Bootstrap/Tailwind becomes "**Answered Nov 23, 2026**: Tailwind for Chairs, OLOI and Admin".
- Modify: `docs/curriculum-module.md:301`: the `LOCAL_ONLY` / `0` values become "local-only placeholders, never read by
  the module and never written outside local/testing; no confirmation needed (developer, Nov 23, 2026)".
- Modify: `MD/Codebase_Explained.md:123`: the glossary "Program request" row gets "owned by a department once approved".
- Modify: `docs/design-reference.md`: a "November 23" entry for the Owning department panel.

- [ ] **Step 1: Update the docs listed above.**
- [ ] **Step 2: Run the whole suite.** Expected: 0 failed, 2 skipped, and the baseline count plus the new tests.
- [ ] **Step 3: Ask the developer**, then preview and run the migration on the local access database (only this file;
  other default Laravel migrations there are pending on purpose):
  `... artisan migrate --database=curriculum_access --path=database/migrations/2026_11_23_000001_add_department_to_program_requests.php --pretend`,
  then without `--pretend`.
- [ ] **Step 4: Check in a browser** (local role preview).
  - As Admin: open an approved program request, change the department, and see the flash.
  - As a Chair: the department name shows, with no form.
- [ ] **Step 5: Do not commit.** Report the changed files to the developer.
