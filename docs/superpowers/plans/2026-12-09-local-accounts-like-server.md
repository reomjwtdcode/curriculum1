# Local Accounts Like the Server Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The developer's computer signs in like the server will: no role switcher, accounts in their own MySQL
database, and 14 test accounts (5 role accounts + 9 college-wide Chairs) made by one local-only command.

**Architecture:** The `curriculum_access` connection reads its own `CURRICULUM_AUTH_DB_*` lines (SQLite file when
unset, as today). The `/local/roles` switcher and its seeder go. A new artisan command creates the test accounts
through `AccessManager`, the same path as Manage access. Last, a one-off local step copies the existing accounts
from the SQLite file into the new MySQL database.

**Tech Stack:** Laravel 10, PHP 8.4 (Herd), Blade, spatie/laravel-permission, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-09-local-accounts-like-server-design.md`

## Global Constraints

- PHP: `"/c/Users/NitroV/.config/herd/bin/php84/php.exe"` (the `php` on PATH is 8.3). Below, `PHP` means that path.
- Tests: `PHP artisan test --compact` (whole suite, ~130 s). Style: `PHP vendor/bin/pint --test` on changed files
  (`git diff --name-only --diff-filter=d` plus new files). PSR-12.
- Never run `artisan cache:clear` (the cache holds PDF import previews). `artisan config:clear` and
  `artisan permission:cache-reset` are fine.
- Any migration on a real (non-test) database: ask the developer first, preview with `--pretend` first.
- Do not commit: the developer commits (CLAUDE.md "Commit only when asked").
- Record-level access stays in `AccessScope`; this plan does not change it.
- Test accounts must never be created outside `APP_ENV=local`. Never print the test password.
- A `git pull` on the server must not change behaviour there: with no `CURRICULUM_AUTH_DB_DRIVER` set, the
  `curriculum_access` connection is exactly today's SQLite connection.
- Explain simply to the developer; they are a fresh graduate.

## Review Focus

1. **The server after `git pull`** (`CURRICULUM_AUTH_CONNECTION` empty, no `CURRICULUM_AUTH_DB_*`): accounts still use
   the default connection; `curriculum_access` is still the SQLite file. Pinned in Task 1.
2. **The command run with `APP_ENV=production`** (or `testing`): refuses, writes nothing. Pinned in Task 3.
3. **A college-wide Chair opening another college's program**: refused by `AccessScope::assigned()`. Pinned in Task 3.
4. **Running the command twice, or after Manage access changed an account**: no duplicates; the Civil Engineering
   Chair keeps a department changed in Manage access; college-wide Chairs go back to their whole college. Pinned in Task 3.
5. **An old bookmark to `/local/roles`, even with `APP_ENV=local`**: 404; with the module's login off and nobody
   signed in, 401 (no redirect). Pinned in Task 2.

---

### Task 1: The account database gets its own settings

**Files:**
- Modify: `config/database.php:54-59` (the `curriculum_access` connection)
- Modify: `.env.example:69-73` (accounts block)
- Create: `tests/Feature/AccountDatabaseConfigTest.php`
- Modify: `MD/32_Login_and_Accounts.md` (new "Where accounts are stored" section)

**Interfaces:**
- Produces: connection `curriculum_access` = MySQL from `CURRICULUM_AUTH_DB_*` when
  `CURRICULUM_AUTH_DB_DRIVER=mysql`, else today's SQLite array. Task 4 relies on it.

- [ ] **Step 1: Write the failing test** `AccountDatabaseConfigTest`, which loads `config/database.php` fresh with
  given environment values (set `$_SERVER`/`$_ENV`/`putenv` for the test, `require config_path('database.php')`,
  and remove the values again in `tearDown`):

```php
public function test_without_a_driver_the_accounts_stay_in_the_sqlite_file(): void
{
    $connection = $this->accountConnection([]);
    $this->assertSame('sqlite', $connection['driver']);
    $this->assertSame(database_path('curriculum-access.sqlite'), $connection['database']);
}

public function test_with_the_mysql_driver_the_accounts_use_their_own_database_settings(): void
{
    $connection = $this->accountConnection([
        'CURRICULUM_AUTH_DB_DRIVER' => 'mysql', 'CURRICULUM_AUTH_DB_HOST' => 'db.example.test',
        'CURRICULUM_AUTH_DB_PORT' => '3307', 'CURRICULUM_AUTH_DB_DATABASE' => 'curriculum',
        'CURRICULUM_AUTH_DB_USERNAME' => 'curriculum_user', 'CURRICULUM_AUTH_DB_PASSWORD' => 'secret-value',
        'DB_DATABASE' => 'admissions', 'DB_USERNAME' => 'someone-else',
    ]);
    $this->assertSame(['mysql', 'db.example.test', '3307', 'curriculum', 'curriculum_user', 'secret-value'], [
        $connection['driver'], $connection['host'], $connection['port'],
        $connection['database'], $connection['username'], $connection['password'],
    ]);
}
```

- [ ] **Step 2: Run it.** `PHP artisan test --compact --filter=AccountDatabaseConfigTest`
  Expected: the second test FAILS (driver is `sqlite`).
- [ ] **Step 3: Implement** in `config/database.php`: `'curriculum_access' => env('CURRICULUM_AUTH_DB_DRIVER') === 'mysql' ? [...] : [today's SQLite array]`.
  MySQL array: `driver` mysql, `host` `CURRICULUM_AUTH_DB_HOST` (default `127.0.0.1`), `port` (default `3306`),
  `database` (default `curriculum`), `username` (default `root`), `password` (default `''`), `charset` `utf8mb4`,
  `collation` `utf8mb4_unicode_ci`, `prefix` `''`, `strict` true, `engine` null. No fallback to `DB_*`.
- [ ] **Step 4: Run it.** Same command. Expected: PASS.
- [ ] **Step 5: `.env.example`**: under the accounts comment add the commented lines
  `# CURRICULUM_AUTH_DB_DRIVER=mysql`, `# CURRICULUM_AUTH_DB_HOST=127.0.0.1`, `# CURRICULUM_AUTH_DB_PORT=3306`,
  `# CURRICULUM_AUTH_DB_DATABASE=curriculum`, `# CURRICULUM_AUTH_DB_USERNAME=`, `# CURRICULUM_AUTH_DB_PASSWORD=`
  with one comment line: unset driver = the SQLite file; set `CURRICULUM_AUTH_CONNECTION=curriculum_access` to use them.
- [ ] **Step 6: MD/32**: a short "Where accounts are stored" section: the module's accounts live in their own
  database (`curriculum`), never in `admissions` (which has CAIS's own `users` table: the Dec 4 server error); the
  `.env` lines; SQLite only when the driver is unset.
- [ ] **Step 7: Whole suite + style.** `PHP artisan test --compact` → all pass; pint clean.

### Task 2: Remove the role switcher

**Files:**
- Delete: `app/Http/Controllers/Curriculum/Shared/LocalRolePreviewController.php`,
  `resources/views/curriculum/shared/access/role-preview.blade.php`, `database/seeders/LocalCurriculumUserSeeder.php`,
  `tests/Feature/LocalRoleBannerTest.php`
- Modify: `routes/web.php` (line 15 `use`, lines 30 and 34-38), `app/Http/Middleware/CurriculumAuthenticated.php:19-24`,
  `app/Http/Controllers/Curriculum/Account/LoginController.php:16-23`,
  `resources/views/curriculum/shared/account/login.blade.php:41-48`, `resources/views/index.blade.php:44-65`,
  `config/curriculum_access.php` (drop `local_preview`), `.env.example` (drop `CURRICULUM_LOCAL_ROLE_PREVIEW` and
  its comment line), `tests/TestCase.php:29`, `tests/Feature/LoginTest.php:110-156`,
  `tests/Feature/CurriculumAccessTest.php:22,96-101`
- Docs: `MD/32_Login_and_Accounts.md`, `MD/31_Roles_and_Permissions.md`, `MD/Codebase_Explained.md`,
  `docs/curriculum-module.md`, `docs/design-reference.md` (the sign-in page's dashed dev note), `README.md`

**Interfaces:**
- Produces: no route named `curricula.preview` / `curricula.preview.store`; `curriculum_access.local_preview` no
  longer exists. (Route `curricula.preview.map` and `curricula.preview.components` are the editor's live preview:
  keep them.)

- [ ] **Step 1: Rewrite the tests first.**
  - `LoginTest`: replace `test_the_sample_role_link_shows_only_locally` with
    `test_the_login_page_never_offers_sample_roles` (with `env` = `local`: `/login` OK, `assertDontSeeText('Sign in as a sample role')`, `assertDontSee('/local/roles')`).
    Delete `test_the_role_preview_bar_is_hidden_while_the_login_is_on` and
    `test_switching_sample_roles_keeps_working_with_the_login_on`. In
    `test_with_the_switch_off_everything_behaves_as_before`, replace the last three lines with: env `local`,
    `$this->get('/')->assertUnauthorized()`.
  - `CurriculumAccessTest`: drop the `local_preview` config line; rename
    `test_preview_is_unavailable_outside_local_even_if_flag_is_enabled` to `test_the_role_switcher_is_gone` and make
    it set env `local` first, then assert `GET` and `POST /local/roles` are 404.
  - `TestCase.php`: drop the `'curriculum_access.local_preview' => false` line.
  - Delete `LocalRoleBannerTest.php`.
- [ ] **Step 2: Run them.** `PHP artisan test --compact --filter="LoginTest|CurriculumAccessTest"`
  Expected: FAIL (`/local/roles` still answers locally; `/` still redirects).
- [ ] **Step 3: Remove the switcher** from the files listed above. `CurriculumAuthenticated` (switch off, nobody
  signed in) always aborts 401 "Sign in through CAIS to access the curriculum module." `LoginController::create()`
  passes only `screen`. Update the routes header comment ("Every route below …") to not mention the role preview.
- [ ] **Step 4: Run them.** Same filter. Expected: PASS. Then `grep -rn -E "curricula\.preview[\"'\)]|local_preview|LocalRolePreview|LocalCurriculumUserSeeder|local/roles" app routes resources config database tests public/js`
  → no matches.
- [ ] **Step 5: Docs.** Remove the role-switcher rows and paragraphs from the listed docs; say once in MD/32 that it
  was removed on Dec 9, 2026 and that local test accounts come from `curriculum:make-test-accounts` (Task 3).
  Older plans and specs are left as written.
- [ ] **Step 6: Whole suite + style + build.** `PHP artisan test --compact` → all pass; pint clean; `npm run build` OK.

### Task 3: The test accounts command

**Files:**
- Create: `app/Console/Commands/MakeCurriculumTestAccounts.php`, `tests/Feature/MakeTestAccountsCommandTest.php`
- Modify: `config/curriculum_access.php` (add `'test_account_password' => env('CURRICULUM_TEST_ACCOUNT_PASSWORD')`),
  `.env.example` (commented `# CURRICULUM_TEST_ACCOUNT_PASSWORD=` with "developer's computer only"),
  `MD/32_Login_and_Accounts.md`, `MD/31_Roles_and_Permissions.md`

**Interfaces:**
- Consumes: `AccessManager::assign(User $actor, User $target, string $role, array $programs, ?string $department = null)`,
  `AccessManager::assignDepartment(User $actor, User $target, string $role, ?string $college, ?string $department)`,
  `ProgramManifest::reference()` (`colleges[id,name]`, `programs[id,college_id]`), `CurriculumRoleSeeder`, `Roles::*`.
- Produces: `artisan curriculum:make-test-accounts` (no arguments). Task 4 runs it.

Accounts it makes (emails end `@curriculum.local.invalid`):

| Email | Name | Role | Access |
|---|---|---|---|
| `super-admin@` | Test: Super Admin | Super Admin | — |
| `admin@` | Test: OAD Admin | OAD Admin | — |
| `oloi@` | Test: OLOI Approver | OLOI Approver | — |
| `oloi-viewer@` | Test: OLOI Viewer | OLOI Viewer | — |
| `chair@` | Test: Department Chair | Department Chair | department `engineering:civil-engineering` when it has none; an existing department is kept |
| `chair.<college id>@` (9) | Test Chair: <college name> | Department Chair | no department; programs = every `reference()['programs']` entry with that `college_id` (reset on every run) |

Every account: password `Hash::make(<test password>)`, `must_change_password` false, `deactivated_at` null.
Existing accounts are found by email (keeps their IDs). Super Admin's role is set directly (as
`MakeCurriculumSuperAdmin` does); the others go through `AccessManager` with the Super Admin account as actor.
Everything in one transaction on the user connection. Output: one line per account (email, role, programs count),
never the password.

- [ ] **Step 1: Write the failing tests** (each test sets `$this->app->instance('env', 'local')` and
  `config(['curriculum_access.test_account_password' => 'local-test-pass-1'])` unless it says otherwise):

```php
public function test_it_refuses_outside_a_developers_computer(): void
{
    $this->app->instance('env', 'production');
    $before = User::count();
    $this->artisan('curriculum:make-test-accounts')->assertFailed();
    $this->assertSame($before, User::count());
}

public function test_it_refuses_without_a_test_password(): void
{
    config(['curriculum_access.test_account_password' => null]);
    $this->artisan('curriculum:make-test-accounts')->assertFailed();
    $this->assertNull(User::where('email', 'super-admin@curriculum.local.invalid')->first());
}

public function test_it_makes_the_role_accounts_and_one_college_wide_chair_per_college(): void
{
    $this->artisan('curriculum:make-test-accounts')->assertSuccessful()
        ->doesntExpectOutputToContain('local-test-pass-1');
    $reference = app(ProgramManifest::class)->reference();
    foreach (['super-admin' => Roles::SUPER_ADMIN, 'admin' => Roles::OAD_ADMIN, 'oloi' => Roles::OLOI_APPROVER,
        'oloi-viewer' => Roles::OLOI_VIEWER, 'chair' => Roles::CHAIR] as $key => $role) {
        $user = User::where('email', "$key@curriculum.local.invalid")->firstOrFail();
        $this->assertTrue($user->hasRole($role));
        $this->assertTrue(Hash::check('local-test-pass-1', $user->password));
        $this->assertFalse($user->must_change_password);
    }
    $this->assertSame('engineering:civil-engineering',
        User::where('email', 'chair@curriculum.local.invalid')->value('curriculum_department_key'));
    $scope = app(AccessScope::class);
    foreach ($reference['colleges'] as $college) {
        $chair = User::where('email', "chair.{$college['id']}@curriculum.local.invalid")->firstOrFail();
        $this->assertNull($chair->curriculum_department_key);
        foreach ($reference['programs'] as $program) {
            $this->assertSame($program['college_id'] === $college['id'], $scope->assigned($chair, $program['id']),
                "{$college['id']} chair and {$program['id']}");
        }
    }
}

public function test_running_it_again_keeps_ids_and_a_changed_department_and_resets_college_chairs(): void
{
    $this->artisan('curriculum:make-test-accounts')->assertSuccessful();
    $count = User::count();
    $chair = User::where('email', 'chair@curriculum.local.invalid')->firstOrFail();
    $chair->forceFill(['curriculum_department_key' => 'science:chemistry'])->save(); // as if changed in Manage access
    $collegeChair = User::where('email', 'chair.education@curriculum.local.invalid')->firstOrFail();
    ProgramAssignment::where('user_id', $collegeChair->id)->delete();
    $this->artisan('curriculum:make-test-accounts')->assertSuccessful();
    $this->assertSame($count, User::count());
    $this->assertSame('science:chemistry', $chair->fresh()->curriculum_department_key);
    $this->assertGreaterThan(0, ProgramAssignment::where('user_id', $collegeChair->id)->count());
}
```

  Also add `test_an_existing_account_keeps_its_id`: create `chair@curriculum.local.invalid` (role Chair) before the
  run, run the command, and assert the same `id` now has the test password and the name "Test: Department Chair".
- [ ] **Step 2: Run them.** `PHP artisan test --compact --filter=MakeTestAccountsCommandTest`
  Expected: FAIL (command not defined).
- [ ] **Step 3: Implement** `MakeCurriculumTestAccounts` (signature `curriculum:make-test-accounts`, description
  "Create or refresh the test accounts on a developer's computer (APP_ENV=local only)."). Refusal messages: "Test
  accounts are for a developer's computer only (APP_ENV=local)." and "Set CURRICULUM_TEST_ACCOUNT_PASSWORD (at
  least 8 characters) in .env first." Behaviour as in the table above. Add the config key and `.env.example` line.
- [ ] **Step 4: Run them.** Same filter. Expected: PASS.
- [ ] **Step 5: Docs.** MD/32: "Test accounts on a developer's computer": the command, the password line, the 14
  accounts, the three known limits of college-wide Chairs (snapshot list; saving in Manage access makes them
  one-department; top bar "Department Chair · Assigned programs"). MD/31: one line pointing there.
- [ ] **Step 6: Whole suite + style.** `PHP artisan test --compact` → all pass; pint clean.

### Task 4: Move the developer's accounts into MySQL (local, one-off)

Needs the developer's OK before step 3 (a migration on a real database). No product code.

**Files:**
- Modify (local, git-ignored): `.env`
- Create (scratch, not committed): a copy script in the session scratchpad
- Modify: `MD/27_Cleanup_Plan.md` (new section), `docs/curriculum-module.md` if it describes where accounts live

**Interfaces:**
- Consumes: Task 1's `CURRICULUM_AUTH_DB_*` connection; Task 3's command.

- [ ] **Step 1: Backup.** Copy `database/curriculum-access.sqlite` to
  `storage/app/backups/2026-12-09-before-accounts-to-mysql/` and record row counts of `users`, `roles`, `permissions`,
  `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `curriculum_program_assignments`,
  `curriculum_working_drafts`.
- [ ] **Step 2: Database and `.env`.** With the local MySQL 8 (`C:/Program Files/MySQL/MySQL Server 8.0/bin/mysql.exe`,
  password passed through `MYSQL_PWD`, never printed): `CREATE DATABASE curriculum CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`.
  In `.env`: keep `CURRICULUM_AUTH_CONNECTION=curriculum_access`; add `CURRICULUM_AUTH_DB_DRIVER=mysql`,
  `_HOST=127.0.0.1`, `_PORT=3306`, `_DATABASE=curriculum`, `_USERNAME=root`, `_PASSWORD=` the same value as the
  local `DB_PASSWORD`; add `CURRICULUM_TEST_ACCOUNT_PASSWORD=` a generated 16-character value (not shown in chat);
  delete the `CURRICULUM_LOCAL_ROLE_PREVIEW` line. Then `PHP artisan config:clear`.
- [ ] **Step 3: Ask the developer, then migrate.** `PHP artisan migrate --pretend --database=curriculum_access`
  Expected: only `database/migrations` files, creating the account tables in `curriculum` (none of
  `database/migrations/cais`). Then the same without `--pretend`.
- [ ] **Step 4: Copy the rows** from the SQLite file (an ad-hoc SQLite connection to the backed-up file) into
  `curriculum_access`, keeping IDs, in this order: `permissions`, `roles`, `role_has_permissions`, `users`,
  `model_has_roles`, `model_has_permissions`, `curriculum_program_assignments`, `curriculum_working_drafts`; one
  transaction. Expected: every table's count equals Step 1's.
- [ ] **Step 5: Test accounts.** `PHP artisan permission:cache-reset`, then `PHP artisan curriculum:make-test-accounts`.
  Expected: 14 accounts listed; users 1-5 kept their IDs.
- [ ] **Step 6: Check in the browser** (http://curriculum1.test, signing in with the test password from `.env`):
  Super Admin opens Manage access and sees 14 accounts; `chair.education@…` sees Education programs only;
  `chair@…` sees Civil Engineering only; `/local/roles` is 404; sign out works. No errors in `storage/logs/laravel.log`.
- [ ] **Step 7: Record it.** MD/27: "Local accounts moved to MySQL ✅ DONE (Dec 9, 2026; developer's computer only)"
  with the backup, counts, the new `.env` lines (no values), and the server steps still to come. The SQLite file
  stays as it is.
