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
| Not signed in | Goes to `/login` (JSON calls get 401) | `/local/roles` on the developer's computer, otherwise 401 "Sign in through CAIS" |
| `/login`, `/logout`, `/account/password` | Work | 404 |
| Top bar | A Sign out button beside the name; the name (with ▾) opens Change password | Name only |
| Local role preview bar (developer's computer) | Hidden | Shown |
| Manage access | Add user, Reset password, Deactivate / Reactivate | Roles only |
| Deactivated accounts | Blocked | Ignored (CAIS decides who signs in; roles decide access) |

To switch, change the line and run:

```powershell
& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan config:clear
```

That clears only the saved settings. Never `cache:clear`: the cache holds PDF import previews.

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
- On the developer's computer (`APP_ENV=local`, `CURRICULUM_LOCAL_ROLE_PREVIEW=true`) the login page links to
  `/local/roles`, the sample users of each role (MD/31). The "Local role preview / Switch test role" bar at the top of
  every page is hidden while the login is on: to switch sample roles, sign out and use that link.
- **Look (Nov 26):** Sign in and Change password stand alone (no sidebar) in a shared frame,
  `<x-curriculum.sign-in-frame>`: one centered card with a deep green CLSU brand header (logo, CAIS, Curriculum
  Management). The sample-role link sits under the card in a dashed "Local development only" box. Details:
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

Where `/local/roles` is off, nobody can sign in until someone has a password:

```powershell
& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan curriculum:set-password <email>
```

It asks for the password twice without showing it (never as an argument, so it stays out of the shell history) and
makes the person choose their own at first sign-in. Use it with `curriculum:make-super-admin` (MD/31).

## Rollout (each environment, each step with the user's OK on a real database)

1. Run the migration `2026_11_25_000002_add_login_fields_to_users` on the access database. Locally:
   `artisan migrate --database=curriculum_access --path=database/migrations/2026_11_25_000002_add_login_fields_to_users.php`.
   It adds `users.must_change_password` and `users.deactivated_at`; existing users are unaffected.
2. Set `CURRICULUM_OWN_LOGIN=true` in `.env`, then `config:clear`.
3. Give the first Super Admin a password with `curriculum:set-password`, or (locally) sign in through `/local/roles` as
   the sample Super Admin and create accounts from Manage access.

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
- `app/Http/Controllers/Curriculum/Shared/LocalRolePreviewController.php`: each sample-role switch starts a clean
  session, so the previous sample user's password fingerprint doesn't sign the new one out.
- `app/Console/Commands/SetCurriculumPassword.php`.
- Views: `resources/views/curriculum/shared/account/login.blade.php`, `password.blade.php`;
  `resources/views/curriculum/super-admin/access/index.blade.php`, `role-fields.blade.php`;
  `resources/views/components/curriculum/workspace.blade.php` (top bar menu).
- `public/js/access/access-page.js` (Deactivate confirmation), `public/js/shared/confirmation-dialog.js` (`subject`).
- Migration: `database/migrations/2026_11_25_000002_add_login_fields_to_users.php`.
- Tests: `tests/Feature/LoginTest.php`, `ChangePasswordTest.php`, `AccountManagementTest.php`,
  `SetPasswordCommandTest.php`, `tests/Concerns/OwnLogin.php`, `tests/js/access.test.js`.
