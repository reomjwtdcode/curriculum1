# Local accounts work like the server (design)

Date: Dec 9, 2026. Asked for by the developer. Status: approved by the developer on Dec 9, 2026.

## Why

The cloud test server is about to get a proper sign-in. The developer wants their own computer to work the same way
first, so what they test locally is what runs on the server: everyone signs in with an email and password, there is
no shortcut page to become any role, and the accounts live in MySQL, not in a SQLite file.

## Goals

1. Remove the local role switcher: the `/local/roles` page, its link on the sign-in page, the "Local role preview"
   bar, and the `CURRICULUM_LOCAL_ROLE_PREVIEW` setting.
2. Keep the module's accounts in a **separate MySQL database** (`curriculum`), not in `admissions` and not in the
   SQLite file. Curricula stay in `admissions`, unchanged.
3. Move the developer's existing local accounts from the SQLite file into that database, with the same IDs.
4. Test accounts on the developer's computer, all with one test password:
   - the five existing accounts, kept: Super Admin, OAD Admin, OLOI Approver, OLOI Viewer, and the Department Chair
     of Civil Engineering;
   - one college-wide Department Chair per college (9 in all, the developer's choice on Dec 9), who can work on
     every program of that college, majors included.

## Non-goals

- No change to curricula, CAIS tables, roles or access rules (`AccessScope` is untouched). The college-wide Chairs
  use what the module already has: a Chair with no department and an explicit program list.
- No change on the cloud test server in this work. Its setup comes after, with the same settings (see Server below).
- `CURRICULUM_LOCAL_MAPPINGS` and the CAIS program list for approvals on the server: separate, later.
- No new "college" setting in Manage access. Real Chairs stay one-department Chairs.

## Anti-goals

- Test accounts with a known password must never be created on the server.
- A `git pull` on the server must not break anything that works there today.

## Approaches (chosen by the developer: separate database)

- **A. A separate MySQL database `curriculum` for the accounts (chosen).** No table renaming; passwords stay out of
  CAIS's database; if CAIS takes over sign-in later, it can be dropped. Cost: one more database to create and back up.
- B. Accounts inside `admissions`, renamed with a `curriculum_` prefix (`admissions` already has CAIS's own `users`
  table, the clash that breaks the server today). One database, but renaming in code and tests, the module's
  passwords inside CAIS's database, and changes to `admissions` on the server.
- Keeping the SQLite file locally was rejected: the computer and the server would store accounts differently.

## Design

### Settings (my call: dedicated settings, like CAIS's `CAIS_DB_*`)

The `curriculum_access` connection in `config/database.php` reads its own `.env` lines:

```env
CURRICULUM_AUTH_CONNECTION=curriculum_access
CURRICULUM_AUTH_DB_DRIVER=mysql
CURRICULUM_AUTH_DB_HOST=127.0.0.1
CURRICULUM_AUTH_DB_PORT=3306
CURRICULUM_AUTH_DB_DATABASE=curriculum
CURRICULUM_AUTH_DB_USERNAME=...
CURRICULUM_AUTH_DB_PASSWORD=...
```

- Without `CURRICULUM_AUTH_DB_DRIVER=mysql`, the connection stays the SQLite file, exactly as today.
- `DB_*` and `CAIS_DB_*` are not used for accounts and do not change.
- Why not reuse `DB_*`: it would serve two jobs (the server's `DB_DATABASE` is `admissions`), and CAIS would then need
  its own login lines too. Easy to get wrong.

### Role switcher removed

- Removed: `LocalRolePreviewController`, its two routes, `role-preview.blade.php`, the sign-in page's "Sign in as a
  sample role" box, the preview bar in `index.blade.php`, the redirect to `/local/roles` in
  `CurriculumAuthenticated`, the `local_preview` config key and its `.env.example` line, and their tests.
- `LocalCurriculumUserSeeder` is replaced by the test-accounts command below.
- With the module's login off and nobody signed in, every page answers 401 "Sign in through CAIS", also locally.

### Test accounts command (my call: `curriculum:make-test-accounts`)

- Refuses to run unless `APP_ENV=local`. Refuses if `CURRICULUM_TEST_ACCOUNT_PASSWORD` is not set in `.env`.
- Creates the roles (`CurriculumRoleSeeder`), then creates or updates the test accounts. Running it again is safe:
  it fixes roles, departments and the password, and adds Chairs for departments added since.
- Every test account: the test password, no forced password change, active.
- Existing five keep their IDs and emails (`<role>@curriculum.local.invalid`); their names become "Test: <role>"
  (old change-log lines keep the old name, which is stored as text).
- College-wide Chairs, one per college: email `chair.<college key>@curriculum.local.invalid`, name
  "Test Chair: <college>". Role Department Chair, **no department**, and an explicit program list: every program
  entry (majors included) linked to any department of that college, set through `AccessManager::assign()` (the
  Manage access path). `AccessScope` already gives a Chair with no department exactly their listed programs. Today
  that is 2 (Agriculture), 7 (Arts and Social Sciences), 7 (Business and Accountancy), 15 (Education),
  3 (Engineering), 1 (Fisheries), 6 (Home Science and Industry), 12 (Science) and 1 (Veterinary) program entries.
- The existing Civil Engineering Chair (`chair@curriculum.local.invalid`) stays a normal one-department Chair, to
  check the real Chair rule. So the computer has 14 test accounts: 5 existing + 9 college-wide Chairs.
- Known limits of the college-wide Chairs (accepted, test accounts only):
  - The list is a snapshot: a program added to the inventory later is not included until the command runs again.
    Running it again resets each college-wide Chair to their college's current programs.
  - Saving one of them in Manage access turns it into a one-department Chair (that screen always sets a
    department). Run the command again to put it back.
  - Their top bar reads "Department Chair · Assigned programs", and they keep the College and department filters,
    as for any Chair without a department.
- The command does not print the password.

### Moving the developer's accounts (one-off, local only)

1. Back up the SQLite file to `storage/app/backups/2026-12-09-before-accounts-to-mysql/`.
2. Create the MySQL database `curriculum` and fill in the `CURRICULUM_AUTH_DB_*` lines in the local `.env`.
3. Preview, then run, the module's migrations on it (`--database=curriculum_access`), with the developer's OK.
4. Copy every row of the account tables from the SQLite file, keeping IDs: `users`, `roles`, `permissions`,
   `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `curriculum_program_assignments`,
   `curriculum_working_drafts`. Check the counts match.
5. Run `curriculum:make-test-accounts`. Sign in as several accounts in the browser.
6. The SQLite file is kept as it is (it is the backup); nothing reads it any more.

### Server (after this work, separate steps, each with the developer's OK)

Create a `curriculum` database in CloudPanel; on the server set `CURRICULUM_AUTH_CONNECTION=curriculum_access` and the
`CURRICULUM_AUTH_DB_*` lines; run the module's migrations on it; seed the roles; create the first Super Admin
(`curriculum:make-super-admin`, `curriculum:set-password`). `DB_*` stays as it is. This replaces the earlier server
steps that changed `DB_*`. No test accounts on the server.

## Tests

- `curriculum_access` uses MySQL with the `CURRICULUM_AUTH_DB_*` values when the driver is `mysql`, else the SQLite file.
- `/local/roles` is gone (404) and the sign-in page has no sample-role link.
- The command refuses outside `APP_ENV=local` and without the password; creates one college-wide Chair per college
  who can open every program of that college and none of another college; keeps the Civil Engineering Chair as a
  one-department Chair; is safe to run twice and picks up a program added to a college since the last run.
- The rest of the suite unchanged (tests use their own in-memory account database).

## Docs to update

`MD/32_Login_and_Accounts.md`, `MD/31_Roles_and_Permissions.md`, `MD/Codebase_Explained.md`,
`docs/curriculum-module.md`, `README.md`, `.env.example`, and `MD/27_Cleanup_Plan.md`. Older plans and specs stay as
they were written.

## Left to the builder

The exact layout of the config block, how the command is split into methods, and the copy script's details.
