# Module login and accounts created by the Super Admin (design)

Date: 2026-11-25. Status: approved by the user on 2026-11-25 and built, not committed (plan: `docs/superpowers/plans/2026-11-25-module-login.md`; rules: `MD/32_Login_and_Accounts.md`).

## Why

The Super Admin needs to create accounts for other people (Department Chairs, OAD and OLOI staff). Until now the
module had no login of its own: it trusts whoever the host CAIS session says is signed in, and on the developer's
computer `/local/roles` signs in as one of five sample users without a password. Manage access can only give roles to
users who already exist.

The user wants a login now, for development. It may later be replaced by the CAIS login, so it can be switched off.

## Goals

1. **Login page** (`/login`): email and password. On success, a fresh session and the module's main page (or the page
   the person was trying to open).
2. **Sign out** for everyone, from the top bar.
3. **Change password** page, from the top bar: current password, new password, confirm.
4. **First sign-in:** a new account gets a temporary password from the Super Admin. On first sign-in the person must
   choose their own password before they can use any other page.
5. **Add user** on Manage access (Super Admin only): name, email, role (and college and department for a Department
   Chair), temporary password. The account works right away.
6. **Reset password** on Manage access (Super Admin only): the Super Admin types a new temporary password; the person
   must choose their own at their next sign-in. Their other open sessions end.
7. **Deactivate / Reactivate** on Manage access (Super Admin only): a deactivated person cannot sign in, and if they
   are signed in, their next click signs them out. Their name stays on approvals, remarks and change logs. Their role
   is kept, so reactivating gives the same access back.
8. **On/off switch:** `CURRICULUM_OWN_LOGIN` in `.env` (config `curriculum_access.own_login`).
9. **Keep `/local/roles`** as a shortcut on the developer's computer, with a link from the login page.
10. **Records of sign-ins:** sign-ins, failed attempts and account changes written to `storage/logs/auth.log`.

## Non-goals

- Anyone creating their own account (no Register page).
- Email of any kind: no invite emails, no "Forgot password" link. The Super Admin resets passwords.
- "Remember me", two-factor sign-in, password expiry.
- Editing a user's name or email, or deleting users.
- Matching these accounts to CAIS accounts. That waits for the CAIS session details.

## Anti-goals (would be a failure even if it works)

- A login page or Add user form showing up on the CAIS host while the switch is off.
- Anyone other than the Super Admin creating accounts or setting passwords.
- A password (temporary or real) in a log, a URL or a flash message.
- The last Super Admin locking themselves out.

## Constraints

- Laravel 10, Blade, Tailwind, native ES modules in `public/js/`. No Alpine, Livewire or jQuery. PSR-12.
- Thin controllers, Form Requests, services (`app/Services/Curriculum/Access/`), page factories (`PageFactory`).
- Routes keep one coarse guard each; the account actions use `can:curricula.manage-access`.
- Every login route has a named `throttle:` limiter; save routes use `curriculum-save`.
- Users live in the module's own database (`curriculum_access` connection, `database/curriculum-access.sqlite`
  locally), not in CAIS. The new columns go there.
- Running the migration on the user's database waits for their OK. Never `cache:clear`.
- CLSU colors (`docs/design-reference.md`), shared tokens in `resources/css/app.css`.

## Approaches

- **A. Write it ourselves (chosen by the user, Nov 25).** Small controllers in the module's style; Laravel's own
  `Auth::attempt`, hashing, session regeneration and `RateLimiter` do the hard parts. No new package. Easy to remove if
  CAIS takes over.
- **B. Laravel Fortify.** Provides login, sign-out and password-change actions, but adds a package and settings, needs
  several features turned off, and does not cover the module-specific parts (forced first change, deactivation, Super
  Admin creating accounts and resetting passwords). Saves little.
- **C. Laravel Breeze.** Ruled out: its pages use Alpine.js, which the project does not allow, and it adds a public
  Register page, the opposite of what the user wants.

## Decided with the user (Nov 25)

- New users get a temporary password typed by the Super Admin and must choose their own on first sign-in.
- No email: forgotten passwords are reset by the Super Admin.
- Removing someone means deactivating, never deleting.
- `/local/roles` stays, local only, linked from the login page.
- An on/off setting in `.env`, so the login can be switched off if CAIS takes over.

## How it works

### The switch

`config/curriculum_access.php` gets `'own_login' => env('CURRICULUM_OWN_LOGIN', false)`. Default **off**, so a
deployment that doesn't set it behaves exactly as today. The user's local `.env` gets `CURRICULUM_OWN_LOGIN=true`;
`.env.example` gets the line set to `false`.

- **On:** anyone not signed in goes to `/login` (on any machine). Sign out, Change password, Add user, Reset password
  and Deactivate are available. Deactivated accounts are blocked.
- **Off:** today's behaviour. Not signed in → `/local/roles` locally, or the "Sign in through CAIS" 401 elsewhere. The
  login, sign-out, change-password and account routes answer 404, the top bar shows no Sign out or Change password, and
  Manage access shows only role editing. The deactivated flag is ignored: CAIS decides who can sign in, and the module
  decides access through roles. *(My call.)*

The routes are always registered and refuse with 404 when the switch is off (like `LocalRolePreviewController`), so
switching needs only `config:clear`, not `route:clear`.

### Data

One migration on the `users` table (access connection):

- `must_change_password` boolean, default `false`.
- `deactivated_at` nullable timestamp (who and when goes in the log; the column only says whether and since when).

Existing users (sample users, anyone made Super Admin by the command) get `false` / `null`, so nothing changes for
them.

### Signing in (`/login`)

- Guest-only page; a signed-in person who opens it goes to the main page. `RouteServiceProvider::HOME` is `/home`,
  which doesn't exist; change it to `/`.
- Email is trimmed and lowercased; the password is never trimmed.
- Wrong email or password: one message for both, "The email or password is incorrect." (doesn't reveal which emails
  have accounts).
- Right password but deactivated: "This account has been deactivated. Ask the Super Admin." Only shown after the
  correct password, so it reveals nothing to a stranger. *(My call.)*
- Limit: 5 attempts per minute per email + IP (named limiter `curriculum-login`), then "Too many attempts. Try again in
  N seconds."
- After success: `session()->regenerate()`, redirect to the intended page or `/`.
- Local only (`app()->environment('local')` and `curriculum_access.local_preview`): a link under the form, "Sign in as
  a sample role", to `/local/roles`.

```
┌──────────────────────────────────┐
│  CLSU Curriculum Module          │
│  Sign in                         │
│                                  │
│  Email     [__________________]  │
│  Password  [__________________]  │
│                                  │
│  [ Sign in ]                     │
│                                  │
│  Local only: sign in as a        │
│  sample role →                   │
└──────────────────────────────────┘
```

A standalone page like the role preview page (not the workspace layout), CLSU colors.

### Signing out

POST `/logout`: `Auth::logout()`, invalidate the session, regenerate the CSRF token, go to `/login` with "You have
signed out."

### Top bar

The account area (name and scope line in `components/curriculum/workspace.blade.php`) becomes a small menu built with
`<details>`, so no JavaScript: **Change password** and **Sign out** (a POST form). Shown only when the switch is on.

### Changing your password (`/account/password`)

- Fields: current password, new password, confirm new password.
- Rules: at least 8 characters (`Password::min(8)`), must match the confirmation, must differ from the current one.
- On success: `must_change_password` becomes `false`, the person's other sessions end, this one stays, flash "Password
  changed."
- **Forced change:** while `must_change_password` is `true`, every module page redirects here (JSON requests get 403
  with the same message), except this page and sign-out. The page then says "Choose your own password to continue."

Other sessions end through Laravel's `auth.session` middleware (`AuthenticateSession`), added to the module's route
group when the switch is on: once a password changes, sessions holding the old password hash are signed out; the
session that made the change keeps working. This also covers the Super Admin's reset.

### Deactivated accounts

`CurriculumAuthenticated` (switch on): a signed-in user with `deactivated_at` set is signed out, the session
invalidated, and sent to `/login` with "This account has been deactivated. Ask the Super Admin." JSON requests get 401.

### Manage access additions (Super Admin)

```
Curriculum access                                  12 users
[ + Add user ]
┌ Add user ─────────────────────────────────────────────┐
│ Name [________]  Email [________]                      │
│ Module role [Choose ▾]  (college/department if Chair)  │
│ Temporary password [________]                          │
│ They will choose their own password at first sign-in.  │
│                                       [ Create user ]  │
└────────────────────────────────────────────────────────┘
Users & permissions
 ▸ Ana Cruz   ana@…        Department Chair · 6 programs
 ▾ Ben Reyes  ben@…        OAD Admin
     (role form, as today)                 [ Save access ]
     ── Account ──
     New temporary password [______]  [ Reset password ]
     [ Deactivate account ]
 ▸ Carla Diaz carla@…      OLOI Viewer   [Deactivated]
```

- **Add user** is a `<details>` panel above the list, using the same role, college and department fields as a user row,
  so `public/js/access/access-page.js` (which already filters departments by college for `data-access-form`) works on
  it unchanged or nearly so.
  - Name: required, up to 255 characters. Email: required, valid, lowercased, unique among users ("An account with this
    email already exists."). Role: required, one of the five. College and department: required for a Chair (same rules
    as today's `AccessManager::assignDepartment`). Temporary password: required, at least 8 characters.
  - Creates the user (`must_change_password = true`) and assigns the role through `AccessManager::assignDepartment`,
    in one transaction.
  - The temporary password field is a plain text field (`autocomplete="off"`) so the Super Admin can read it back
    while passing it on. *(My call.)* It is never shown again or flashed.
- **Account** section inside each user's row (not on the Super Admin's own row: they use Change password, and can't
  deactivate themselves):
  - Reset password: new temporary password (at least 8 characters) → sets it, `must_change_password = true`.
  - Deactivate account (with the existing confirmation dialog) / Reactivate account.
- A deactivated user's row shows a "Deactivated" badge.
- Success messages use the existing flash pattern ("User created.", "Password reset. They will choose their own at
  next sign-in.", "Account deactivated.", "Account reactivated.").

Routes (inside the existing `can:curricula.manage-access` group, `throttle:curriculum-save`, 404 when the switch is
off):

- POST `/curricula/access/users`: create.
- PUT `/curricula/access/{user}/password`: reset.
- PUT `/curricula/access/{user}/status`: deactivate or reactivate.

Rules live in a new `app/Services/Curriculum/Access/AccountManager.php` (create, reset, deactivate, reactivate),
checking `curricula.manage-access` like `AccessManager` does, plus: no reset or deactivation of yourself (422, "Use
Change password for your own account." / "Ask another Super Admin to deactivate your account.").

### Login routes

- GET and POST `/login` (name `login`, which `Authenticate::redirectTo` already uses): `guest`, POST with
  `throttle:curriculum-login`.
- POST `/logout`: signed in.
- GET and PUT `/account/password`: signed in (`CurriculumAuthenticated`), `throttle:curriculum-save` on PUT. Not behind
  `can:access-curricula`, so a person without a module role can still change their password and sign out.

### Records (`storage/logs/auth.log`)

A `curriculum_auth` log channel (daily file `auth.log`). One line per event with time, action, outcome, actor (user ID
and email), target user ID where there is one, and IP:

- Signed in; sign-in failed (email entered, reason: wrong credentials, deactivated or too many attempts); signed out.
- Password changed (own); password reset by the Super Admin; user created; deactivated; reactivated.

Never a password. Only written after the change has been saved.

### First Super Admin with a password

On a machine where `/local/roles` is off, nobody can sign in until someone has a password. New command:
`php artisan curriculum:set-password {email}`. It asks for the password with hidden input (never as an argument, so it
stays out of shell history), sets it, and sets `must_change_password = true`. Used once per environment together with
`curriculum:make-super-admin`. *(My call.)*

### What happens to existing pieces

- `CurriculumAuthenticated`: switch on → redirect to `/login`; switch off → as today.
- `LocalRolePreviewController`: unchanged. Sample users keep their random passwords and `must_change_password = false`.
- The local role banner in `index.blade.php`: unchanged.
- `MD/guidelines/04-security-and-validation.md`: "The host CAIS owns login in this module" becomes "The module has its
  own login (switch `CURRICULUM_OWN_LOGIN`, MD/32); when it is off, the host CAIS owns login."

## Tests

Feature tests for: sign-in success, wrong password, unknown email (same message), deactivated, the limit, redirect to
the intended page, sign-out; forced password change (redirects, then free after changing); change password rules; other
sessions ending after a change or reset; Add user (Super Admin only, validation, Chair needs department, duplicate
email); reset; deactivate/reactivate, including no self-deactivation and a signed-in deactivated user being signed out;
switch off (login and account routes 404, today's redirect and 401, no menu); the local link shown only locally; log
lines written without passwords; the set-password command. JS tests if `access-page.js` changes.

## Documents to update

- New `MD/32_Login_and_Accounts.md`: how sign-in works, the switch, the Super Admin's account tools, the rollout steps.
- `MD/31_Roles_and_Permissions.md`: remove "Not yet: creating new accounts", point to MD/32.
- `MD/guidelines/04-security-and-validation.md`: the CAIS login line (above).
- `MD/Codebase_Explained.md`: the "Local role preview" paragraph mentions the login page.
- `.env.example`: `CURRICULUM_OWN_LOGIN=false`.

## Rollout (local, each step with the user's OK)

1. Migration on `curriculum_access` (the two columns).
2. `CURRICULUM_OWN_LOGIN=true` in `.env`, then `config:clear`.
3. `curriculum:set-password <email>` for the first Super Admin, or sign in through `/local/roles` as the sample Super
   Admin and create accounts from there.

## Left to the builder

- Exact file and class names beyond those above, Blade markup and CSS classes within the existing design.
- Whether the forced-change check sits in `CurriculumAuthenticated` or its own middleware in the module group.
- Whether Deactivate and Reactivate are one route with a field or two routes.
