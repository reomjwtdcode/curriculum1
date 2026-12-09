# Login and accounts (the module's own login)

Added Nov 25, 2026, for development. Design: `docs/superpowers/specs/2026-11-25-module-login-design.md`. Plan:
`docs/superpowers/plans/2026-11-25-module-login.md`.

The Super Admin creates accounts for other people, so the module now has its own email-and-password login. It may
later be replaced by the CAIS login, so it can be switched off.

## The switch

`CURRICULUM_OWN_LOGIN` in `.env` (config `curriculum_access.own_login`). **Off unless set**, so a server that doesn't
set it behaves as before.

| | On (`true`) | Off (`false`, the default) |
|---|---|---|
| Not signed in | Goes to `/login` (JSON calls get 401) | 401 "Sign in through CAIS" (also on the developer's computer) |
| `/login`, `/logout`, `/account/password` | Work | 404 |
| Top bar | A Sign out button beside the name; the name (with ▾) opens Change password | Name only |
| Manage access | Add user, Reset password, Deactivate / Reactivate | Roles only |
| Deactivated accounts | Blocked | Ignored (CAIS decides who signs in; roles decide access) |

To switch, change the line and run:

```powershell
& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan config:clear
```

That clears only the saved settings. Never `cache:clear`: the cache holds PDF import previews.

## Where accounts are stored (since Dec 9, 2026)

The module's accounts (users, roles, Chair program lists, unfinished drafts) belong in **their own database**, not in
`admissions`. `admissions` has CAIS's own `users` table with other columns; an account lookup there fails (the cloud
test server's sign-in error of Dec 4, 2026). Curricula stay in `admissions`. Set these lines on every installation:

```env
CURRICULUM_AUTH_CONNECTION=curriculum_access
CURRICULUM_AUTH_DB_DRIVER=mysql
CURRICULUM_AUTH_DB_HOST=127.0.0.1
CURRICULUM_AUTH_DB_PORT=3306
CURRICULUM_AUTH_DB_DATABASE=curriculum
CURRICULUM_AUTH_DB_USERNAME=...
CURRICULUM_AUTH_DB_PASSWORD=...
```

- The `curriculum_access` connection never falls back to `DB_*` or `CAIS_DB_*`: unset lines take the defaults
  shown above (user `root`, empty password).
- Without `CURRICULUM_AUTH_DB_DRIVER=mysql`, `curriculum_access` is the SQLite file `database/curriculum-access.sqlite`.
- Until an installation sets `CURRICULUM_AUTH_CONNECTION=curriculum_access`, its accounts are looked up on the
  default connection (`DB_*`), as before. On the cloud test server that is still `admissions` (the Dec 4 error).
- **Never copy a developer's `curriculum` database to a server.** It holds the test accounts, with a known password
  and a Super Admin. A server starts from the migrations, then `curriculum:make-super-admin` and
  `curriculum:set-password`.
- Config: `config/database.php` (`curriculum_access`). Test: `tests/Feature/AccountDatabaseConfigTest.php`.

## Signing in and out

- Email and password. The email is matched without regard to capitals or surrounding spaces; the password exactly.
- Wrong email and wrong password get the same message, "The email or password is incorrect.", so the form doesn't
  reveal which emails have accounts. "This account has been deactivated. Ask the Super Admin." shows only after the
  correct password.
- **5 tries per minute** for one email from one address (limiter `curriculum-login`), then "Too many attempts. Try
  again in N seconds."
- A successful sign-in starts a fresh session and opens the page the person was trying to reach (or the catalog).
- Sign out (the button beside your name in the top bar) ends the session and returns to the login page.
- There is no "Forgot password" email: the Super Admin resets passwords.
- **No role switcher (since Dec 9, 2026).** The local `/local/roles` page, its "Sign in as a sample role" link and
  the "Local role preview" bar were removed (`docs/superpowers/specs/2026-12-09-local-accounts-like-server-design.md`).
  On the developer's computer, too, everyone signs in with an email and password, using the test accounts below.
- **Look (Nov 26):** Sign in and Change password stand alone (no sidebar) in a shared frame,
  `<x-curriculum.sign-in-frame>`: one centered card with a deep green CLSU brand header (logo, CAIS, Curriculum
  Management). Details:
  `docs/design-reference.md` ("November 26 sign-in pages").

## Passwords

- At least 8 characters. Never trimmed, never written to a log, a URL or a message.
- **Change password** (click your name in the top bar, `/account/password`): current password, new password twice; the new one must
  differ from the current one.
- **Temporary passwords:** a new account, a reset, or the console command sets one. Until the person chooses their own,
  every module page sends them to Change password (JSON calls get 403 "Choose your own password to continue."). That
  page and Sign out still work.
- **Other sessions end** after a password change or reset: each session remembers the password it signed in with
  (`OwnLoginSession`, Laravel's `AuthenticateSession`), and a session whose password no longer matches is signed out
  on its next click. The session that made the change keeps working.

## The Super Admin's account tools (Manage access)

- **Add user:** name, email, role (and college and department for a Department Chair), temporary password. The
  temporary password field is plain text so the Super Admin can read it back while passing it on; it is never shown
  again. If the role or department is invalid, nothing is saved.
- **Reset password** (in each user's row): a new temporary password; the person's open sessions end.
- **Deactivate account** (asks for confirmation) / **Reactivate account:** a deactivated person cannot sign in, and if
  signed in is signed out on their next click. The account is never deleted, so their name stays on approvals,
  remarks and change logs, and the role is kept for reactivation. A "Deactivated" badge shows in the list.
- The Super Admin's own row has no Reset or Deactivate: they use Change password, and cannot lock themselves out.

## Records

Sign-ins, failed attempts (with the reason: wrong credentials, deactivated, too many attempts), sign-outs, password
changes and resets, accounts created, deactivated and reactivated go to `storage/logs/auth-YYYY-MM-DD.log` (log channel
`curriculum_auth`, kept 90 days). Each line has the time, action, outcome, who did it, the account it was done to, and
the IP address. Never a password.

## First password in an environment

Nobody can sign in until someone has a password:

```powershell
& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan curriculum:set-password <email>
```

It asks for the password twice without showing it (never as an argument, so it stays out of the shell history) and
makes the person choose their own at first sign-in. Use it with `curriculum:make-super-admin` (MD/31).

## Test accounts on a developer's computer (since Dec 9, 2026)

```powershell
& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan curriculum:make-test-accounts
```

- Only when `.env` says `APP_ENV=local` (`--env=local` on the command line is not enough); anywhere else it refuses
  and writes nothing, so a known password never reaches a server. It also refuses until `.env` has `CURRICULUM_TEST_ACCOUNT_PASSWORD=` (at least 8 characters).
  Every test account gets that password, no forced change, and is active. The command never prints the password.
- It makes (or refreshes, keeping IDs; emails end `@curriculum.local.invalid`):
  - `super-admin`, `admin` (OAD Admin), `oloi` (OLOI Approver), `oloi-viewer`, named "Test: <role>";
  - `chair`, "Test: Department Chair", a normal one-department Chair: Civil Engineering when it has no department;
    a department changed in Manage access is kept;
  - `chair.<college>` (9, for example `chair.education@…`), "Test Chair: <college>": a **college-wide** Chair, with
    no department and every program of that college (majors included) as an explicit program list (MD/19).
- Running it again is safe. It resets each college-wide Chair to their college's current programs.
- Known limits of the college-wide Chairs (test accounts only): the program list is a snapshot, so a program added
  to the inventory later needs the command again; saving one of them in Manage access turns it into a
  one-department Chair (that screen always sets a department); their top bar reads "Department Chair · Assigned
  programs".
- Code: `app/Console/Commands/MakeCurriculumTestAccounts.php`. Test: `tests/Feature/MakeTestAccountsCommandTest.php`.

## Rollout (each environment, each step with the user's OK on a real database)

1. Run the migration `2026_11_25_000002_add_login_fields_to_users` on the access database. Locally:
   `artisan migrate --database=curriculum_access --path=database/migrations/2026_11_25_000002_add_login_fields_to_users.php`.
   It adds `users.must_change_password` and `users.deactivated_at`; existing users are unaffected.
2. Set `CURRICULUM_OWN_LOGIN=true` in `.env`, then `config:clear`.
3. Give the first Super Admin a password with `curriculum:set-password`; they create the other accounts from Manage
   access. On a developer's computer, `curriculum:make-test-accounts` makes the test accounts instead.

## Files

- `config/curriculum_access.php` (`own_login`), `config/logging.php` (`curriculum_auth`).
- `app/Http/Controllers/Curriculum/Account/LoginController.php`, `PasswordController.php`;
  `app/Http/Controllers/Curriculum/SuperAdmin/AccountController.php`.
- `app/Http/Requests/Curriculum/LoginRequest.php`, `ChangePasswordRequest.php`, `CreateUserRequest.php`,
  `ResetPasswordRequest.php`, `AccountStatusRequest.php`.
- `app/Services/Curriculum/Access/AccountManager.php` (account rules and messages), `AuthLog.php` (records).
- `app/Http/Middleware/OwnLoginOnly.php` (404 when off), `CurriculumAuthenticated.php` (guests, deactivated),
  `OwnLoginSession.php` (other sessions end), `EnsurePasswordChanged.php` (forced change);
  `app/Http/Middleware/TrimStrings.php` (`temporary_password` is not trimmed).
- `app/Exceptions/Handler.php`: a module JSON call from an ended session gets 401, not 500; `temporary_password` is
  never kept as old input after a form error (`$dontFlash`).
- `app/Models/User.php`: `findByEmail()` ignores capitals (accounts from before this login may have some), used by
  sign-in, Add user's duplicate check and `curriculum:set-password`.
- `app/Console/Commands/SetCurriculumPassword.php`, `MakeCurriculumTestAccounts.php` (developer's computer only).
- Views: `resources/views/curriculum/shared/account/login.blade.php`, `password.blade.php`;
  `resources/views/curriculum/super-admin/access/index.blade.php`, `role-fields.blade.php`;
  `resources/views/components/curriculum/workspace.blade.php` (top bar menu).
- `public/js/access/access-page.js` (Deactivate confirmation), `public/js/shared/confirmation-dialog.js` (`subject`).
- Migration: `database/migrations/2026_11_25_000002_add_login_fields_to_users.php`.
- Tests: `tests/Feature/LoginTest.php`, `ChangePasswordTest.php`, `AccountManagementTest.php`,
  `SetPasswordCommandTest.php`, `MakeTestAccountsCommandTest.php`, `AccountDatabaseConfigTest.php`,
  `tests/Concerns/OwnLogin.php`, `tests/js/access.test.js`.
