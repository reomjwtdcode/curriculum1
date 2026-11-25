# Module Login and Accounts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The module gets its own email-and-password login, behind an on/off switch, and the Super Admin can create
accounts, reset passwords and deactivate accounts from Manage access.

**Architecture:** Hand-written controllers on Laravel's own `Auth`, `Hash`, `RateLimiter` and `AuthenticateSession`. A
new `AccountManager` service holds the account rules (next to `AccessManager`), `AuthLog` writes the sign-in records,
and three small middlewares carry the switch, the forced password change and session ending. Everything answers 404
(or behaves as today) when `curriculum_access.own_login` is false.

**Tech Stack:** Laravel 10, PHP 8.4 (Herd), Blade, Tailwind, native ES modules, PHPUnit 10, `node --test`.

**Spec:** `docs/superpowers/specs/2026-11-25-module-login-design.md`

## Global Constraints

- Run PHP as `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan ...` (the `php` on PATH is 8.3).
- Switch: `'own_login' => env('CURRICULUM_OWN_LOGIN', false)` in `config/curriculum_access.php`. Default off.
- No new Composer or npm packages. No Alpine, Livewire or jQuery. PSR-12.
- Never `cache:clear`. No migration on the user's database (`curriculum_access` / `database/curriculum-access.sqlite`)
  without the user's OK (Task 5 only).
- No commits: the user commits when they ask. (Each task ends with the suite green instead.)
- Passwords: at least 8 characters; never trimmed, never logged, never in a URL or flash message.
- Exact copy (use these strings):
  - Wrong email or password: `The email or password is incorrect.`
  - Deactivated: `This account has been deactivated. Ask the Super Admin.`
  - Limit: `Too many attempts. Try again in N seconds.` (N from `Retry-After`)
  - Signed out: `You have signed out.`
  - Forced change heading line: `Choose your own password to continue.`
  - Password changed: `Password changed.`
  - Duplicate email: `An account with this email already exists.`
  - Own reset: `Use Change password for your own account.`
  - Own deactivation: `Ask another Super Admin to deactivate your account.`
  - Flashes: `User created.`, `Password reset. They will choose their own at next sign-in.`, `Account deactivated.`,
    `Account reactivated.`
- Login limiter `curriculum-login`: 5 per minute per lowercased email + IP.
- Log channel `curriculum_auth`: daily file `storage/logs/auth.log`, level info, 90 days (my call, not in the spec).

## Review Focus

1. **Email typed with capitals or spaces** (`" Ana@Example.test "`): signs in and is found as a duplicate on Add user.
   Test in Task 1 and Task 3.
2. **Temporary password with leading or trailing spaces:** Laravel's global `TrimStrings` trims every field except
   `password`, `password_confirmation`, `current_password`. The Add user and Reset fields (`temporary_password`) must
   be added to its `$except`, or the person's first sign-in fails. Test in Task 3.
3. **Add user with a Chair role but no department:** validation fails and **no user row is left behind**. Test in
   Task 3.
4. **Deactivated or must-change user calling a JSON (`fetch`) endpoint:** gets a JSON 401 / 403 with the message, not
   an HTML redirect. Tests in Task 1 and Task 2.
5. **Switch off on the developer's computer with the role preview on:** not signed in still goes to `/local/roles`,
   and `/login` is 404. Test in Task 1.

---

### Task 1: Sign in and sign out

**Files:**
- Create: `database/migrations/2026_11_25_000002_add_login_fields_to_users.php`
- Modify: `config/curriculum_access.php`, `config/logging.php`, `.env.example`
- Modify: `app/Models/User.php`
- Create: `app/Services/Curriculum/Access/AuthLog.php`
- Create: `app/Http/Middleware/OwnLoginOnly.php`
- Modify: `app/Http/Middleware/CurriculumAuthenticated.php`
- Create: `app/Http/Requests/Curriculum/LoginRequest.php`
- Create: `app/Http/Controllers/Curriculum/Account/LoginController.php`
- Create: `resources/views/curriculum/shared/account/login.blade.php`
- Modify: `resources/views/index.blade.php` (login screen: no workspace, `static` module)
- Modify: `app/Providers/AppServiceProvider.php` (limiter), `app/Providers/RouteServiceProvider.php` (`HOME = '/'`)
- Modify: `routes/web.php`
- Modify: `tests/TestCase.php`, `tests/Feature/CurriculumAccessTest.php` (add the new migration to both lists, right
  after `2026_10_28_000001_add_curriculum_department_to_users.php`)
- Create: `tests/Concerns/OwnLogin.php`
- Test: `tests/Feature/LoginTest.php`

**Interfaces:**
- Produces:
  - Columns `users.must_change_password` (boolean, default false), `users.deactivated_at` (nullable timestamp).
  - `User` casts `must_change_password => 'boolean'`, `deactivated_at => 'datetime'`;
    `User::isDeactivated(): bool`. `$fillable` unchanged (set these with `forceFill`). Do **not** add a `hashed`
    cast; hash with `Hash::make`.
  - `config('curriculum_access.own_login')`: bool.
  - `AuthLog::record(string $action, string $outcome, ?User $actor, ?User $target = null, array $context = []): void`
    writes `Log::channel('curriculum_auth')->info($action, [outcome, actor_id, actor_email, target_id, ip, ...context])`.
    Actions: `sign-in`, `sign-in-failed`, `sign-out`, `password-changed`, `password-reset`, `user-created`,
    `user-deactivated`, `user-reactivated`. Outcomes: `success`, `failed`.
  - Middleware `OwnLoginOnly`: `abort_unless(config('curriculum_access.own_login'), 404)`.
  - Routes `login` (GET `/login`), `login.store` (POST `/login`), `logout` (POST `/logout`).
  - Test trait `Tests\Concerns\OwnLogin`: `enableOwnLogin(): void` (switch on, `Auth::logout()`, point
    `logging.channels.curriculum_auth` at a fresh `single` file under `storage/framework/testing/`,
    `Log::forgetChannel`), `authLog(): string` (that file's contents, `''` if none),
    `account(string $role, string $password = 'correct-horse-9', array $attributes = []): User` (hashed password, role
    assigned, extra attributes force-filled).

- [ ] **Step 1: Write the failing tests** in `tests/Feature/LoginTest.php` (`use OwnLogin;`, `enableOwnLogin()` in
  `setUp`):

```php
public function test_a_guest_is_sent_to_the_login_page(): void
{
    $this->get('/')->assertRedirect('/login');
    $this->getJson('/')->assertUnauthorized();
}

public function test_signing_in_regenerates_the_session_and_returns_to_the_intended_page(): void
{
    $user = $this->account(Roles::OAD_ADMIN);
    $this->get('/curricula/programs');
    $before = session()->getId();
    $this->post('/login', ['email' => ' '.strtoupper($user->email).' ', 'password' => 'correct-horse-9'])
        ->assertRedirect('/curricula/programs');
    $this->assertAuthenticatedAs($user);
    $this->assertNotSame($before, session()->getId());
    $this->assertStringContainsString('sign-in', $this->authLog());
    $this->assertStringNotContainsString('correct-horse-9', $this->authLog());
}

public function test_wrong_password_and_unknown_email_get_the_same_message(): void
{
    $user = $this->account(Roles::OAD_ADMIN);
    foreach ([[$user->email, 'wrong-password'], ['nobody@example.test', 'correct-horse-9']] as [$email, $password]) {
        $this->post('/login', ['email' => $email, 'password' => $password])
            ->assertSessionHasErrors(['email' => 'The email or password is incorrect.']);
    }
    $this->assertGuest();
    $this->assertStringContainsString('sign-in-failed', $this->authLog());
    $this->assertStringNotContainsString('wrong-password', $this->authLog());
}

public function test_a_deactivated_account_cannot_sign_in(): void
{
    $user = $this->account(Roles::OAD_ADMIN, attributes: ['deactivated_at' => now()]);
    $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-9'])
        ->assertSessionHasErrors(['email' => 'This account has been deactivated. Ask the Super Admin.']);
    $this->assertGuest();
}

public function test_a_signed_in_user_who_is_deactivated_is_signed_out_on_the_next_request(): void
{
    $user = $this->account(Roles::OAD_ADMIN);
    $this->actingAs($user)->get('/')->assertOk();
    $user->forceFill(['deactivated_at' => now()])->save();
    $this->get('/')->assertRedirect('/login')
        ->assertSessionHasErrors(['email' => 'This account has been deactivated. Ask the Super Admin.']);
    $this->assertGuest();
    $this->actingAs($user)->getJson('/')->assertUnauthorized(); // Review Focus 4
}

public function test_the_sixth_attempt_in_a_minute_is_refused(): void
{
    $user = $this->account(Roles::OAD_ADMIN);
    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }
    $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-9'])
        ->assertSessionHasErrors('email');
    $this->assertStringStartsWith('Too many attempts. Try again in ', session('errors')->first('email'));
    $this->assertGuest();
}

public function test_signing_out_ends_the_session(): void
{
    $this->actingAs($this->account(Roles::OAD_ADMIN))->post('/logout')
        ->assertRedirect('/login')->assertSessionHas('curriculum-success', 'You have signed out.');
    $this->assertGuest();
}

public function test_the_sample_role_link_shows_only_locally(): void
{
    $this->get('/login')->assertOk()->assertDontSeeText('Sign in as a sample role');
    $this->app->instance('env', 'local');
    config(['curriculum_access.local_preview' => true]);
    $this->get('/login')->assertOk()->assertSeeText('Sign in as a sample role')->assertSee(route('curricula.preview'));
}

public function test_with_the_switch_off_everything_behaves_as_before(): void
{
    config(['curriculum_access.own_login' => false]);
    $this->get('/login')->assertNotFound();
    $this->post('/logout')->assertNotFound();
    $this->getJson('/')->assertUnauthorized();
    // The deactivated flag is ignored: CAIS decides who signs in.
    $this->actingAs($this->account(Roles::OAD_ADMIN, attributes: ['deactivated_at' => now()]))->get('/')->assertOk();
    Auth::logout();
    $this->app->instance('env', 'local');
    config(['curriculum_access.local_preview' => true]);
    $this->get('/')->assertRedirect('/local/roles'); // Review Focus 5
}

public function test_a_signed_in_user_opening_the_login_page_goes_to_the_catalog(): void
{
    $this->actingAs($this->account(Roles::OAD_ADMIN))->get('/login')->assertRedirect('/');
}
```

- [ ] **Step 2: Run them and confirm they fail**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=LoginTest`
Expected: FAIL (no `/login` route, missing trait).

- [ ] **Step 3: Migration, config, model, log**
  - Migration adds the two columns (`down()` drops them); same shape as
    `2026_10_28_000001_add_curriculum_department_to_users.php`.
  - `config/logging.php`: channel `curriculum_auth` (`daily`, `storage_path('logs/auth.log')`, `info`, `days` 90).
  - `.env.example`: `CURRICULUM_OWN_LOGIN=false` under `CURRICULUM_AUTH_CONNECTION=`.

- [ ] **Step 4: `LoginRequest`**
  - `prepareForValidation()`: `email` → `mb_strtolower(trim(...))`. Rules: `email` required, email, max:255;
    `password` required, string.
  - `authenticate(AuthLog $log): User`: `Auth::validate([...])` fails → log `sign-in-failed` with context
    `['email' => ..., 'reason' => 'wrong-credentials']` and throw `ValidationException::withMessages(['email' => ...])`;
    user found but `isDeactivated()` → reason `deactivated`, same pattern. Returns the user.

- [ ] **Step 5: `LoginController`**
  - `create(): View` → `view('index', ['screen' => 'curriculum.shared.account.login', 'showSampleRoles' => app()->environment('local') && config('curriculum_access.local_preview')])`.
  - `store(LoginRequest $request, AuthLog $log): RedirectResponse` → `Auth::guard('web')->login($user)`,
    `session()->regenerate()`, log `sign-in`, `redirect()->intended(route('curricula.index'))`.
  - `destroy(Request $request, AuthLog $log): RedirectResponse` → log `sign-out` (before logout, so the actor is
    known), `Auth::guard('web')->logout()`, `invalidate()`, `regenerateToken()`, redirect to `login` with
    `curriculum-success` = `You have signed out.`
  - Login page: standalone, styled like `role-preview.blade.php` (`panel`, `field-label`, `control`, `button-primary`),
    shows `$errors->first('email')` and the `curriculum-success` flash, email field keeps `old('email')`,
    `autocomplete="username"` / `"current-password"`, and when `$showSampleRoles` a link "Sign in as a sample role" to
    `route('curricula.preview')`.
  - `index.blade.php`: add `curriculum.shared.account.login` to the no-workspace list and give it browser module
    `static`.

- [ ] **Step 6: Limiter, middleware, routes**
  - `AppServiceProvider`: `RateLimiter::for('curriculum-login', ...)` → `Limit::perMinute(5)->by(lowercased trimmed email.'|'.ip)->response(...)`;
    the response logs `sign-in-failed` reason `too-many-attempts` and returns
    `back()->withErrors(['email' => 'Too many attempts. Try again in '.$headers['Retry-After'].' seconds.'])->onlyInput('email')`.
  - `RouteServiceProvider::HOME = '/'`.
  - `CurriculumAuthenticated` (switch on): no user → JSON `abort(401, 'Sign in to access the curriculum module.')`,
    else `redirect()->guest(route('login'))`. User deactivated → `Auth::guard('web')->logout()`, invalidate,
    regenerate token, then JSON `abort(401, <deactivated message>)` or redirect to `login` with errors
    `['email' => <deactivated message>]`. Switch off → today's code unchanged.
  - Routes (top of `routes/web.php`, after the role preview):

```php
Route::middleware(OwnLoginOnly::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [LoginController::class, 'create'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:curriculum-login')->name('login.store');
    });
    Route::post('/logout', [LoginController::class, 'destroy'])->middleware(CurriculumAuthenticated::class)->name('logout');
});
```

- [ ] **Step 7: Run the tests and confirm they pass**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=LoginTest`
Expected: PASS.

- [ ] **Step 8: Run the whole suite**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`
Expected: all pass (387 before this work, plus the new ones; 2 skipped).

---

### Task 2: Change password, forced first change, other sessions ending, top bar menu

**Files:**
- Create: `app/Services/Curriculum/Access/AccountManager.php` (only `changeOwnPassword` in this task)
- Create: `app/Http/Middleware/OwnLoginSession.php`, `app/Http/Middleware/EnsurePasswordChanged.php`
- Create: `app/Http/Requests/Curriculum/ChangePasswordRequest.php`
- Create: `app/Http/Controllers/Curriculum/Account/PasswordController.php`
- Create: `resources/views/curriculum/shared/account/password.blade.php`
- Modify: `resources/views/index.blade.php` (password screen: no workspace, `static`)
- Modify: `resources/views/components/curriculum/workspace.blade.php`, `resources/css/app.css`
- Modify: `routes/web.php`
- Test: `tests/Feature/ChangePasswordTest.php`

**Interfaces:**
- Consumes: Task 1's columns, `AuthLog`, `OwnLoginOnly`, `Tests\Concerns\OwnLogin`.
- Produces:
  - `AccountManager::changeOwnPassword(User $user, string $newPassword): void` (hash, `must_change_password = false`,
    save, log `password-changed`). Task 3 adds the other methods to the same class.
  - `OwnLoginSession extends Illuminate\Session\Middleware\AuthenticateSession`: `handle()` returns `$next($request)`
    when the switch is off, else `parent::handle()`.
  - `EnsurePasswordChanged`: switch on and `must_change_password` → JSON `abort(403, 'Choose your own password to continue.')`,
    else `redirect()->route('account.password')`.
  - Routes `account.password` (GET `/account/password`), `account.password.update` (PUT).
  - Module group middleware becomes `[CurriculumAuthenticated::class, OwnLoginSession::class, EnsurePasswordChanged::class, 'can:access-curricula']`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/ChangePasswordTest.php` (`use OwnLogin;`):

```php
public function test_a_user_with_a_temporary_password_must_change_it_first(): void
{
    $user = $this->account(Roles::OAD_ADMIN, attributes: ['must_change_password' => true]);
    $this->actingAs($user)->get('/')->assertRedirect('/account/password');
    $this->getJson('/curricula/programs')->assertForbidden()
        ->assertJsonFragment(['message' => 'Choose your own password to continue.']); // Review Focus 4
    $this->get('/account/password')->assertOk()->assertSeeText('Choose your own password to continue.');
    $this->put('/account/password', ['current_password' => 'correct-horse-9', 'password' => 'my-own-pass-1',
        'password_confirmation' => 'my-own-pass-1'])->assertRedirect('/')
        ->assertSessionHas('curriculum-success', 'Password changed.');
    $this->assertFalse($user->fresh()->must_change_password);
    $this->assertTrue(Hash::check('my-own-pass-1', $user->fresh()->password));
    $this->get('/')->assertOk();
    $this->assertStringContainsString('password-changed', $this->authLog());
    $this->assertStringNotContainsString('my-own-pass-1', $this->authLog());
}

public function test_the_new_password_rules(): void
{
    $this->actingAs($this->account(Roles::OAD_ADMIN));
    $this->put('/account/password', ['current_password' => 'wrong', 'password' => 'my-own-pass-1', 'password_confirmation' => 'my-own-pass-1'])
        ->assertSessionHasErrors('current_password');
    $this->put('/account/password', ['current_password' => 'correct-horse-9', 'password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors('password');
    $this->put('/account/password', ['current_password' => 'correct-horse-9', 'password' => 'my-own-pass-1', 'password_confirmation' => 'other-pass-1'])
        ->assertSessionHasErrors('password');
    $this->put('/account/password', ['current_password' => 'correct-horse-9', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'])
        ->assertSessionHasErrors('password');
}

public function test_other_sessions_end_after_a_password_change_but_this_one_stays(): void
{
    $user = $this->account(Roles::OAD_ADMIN);
    $oldHash = $user->password;
    $this->actingAs($user)->put('/account/password', ['current_password' => 'correct-horse-9',
        'password' => 'my-own-pass-1', 'password_confirmation' => 'my-own-pass-1']);
    $this->get('/')->assertOk(); // this session stored the new hash
    $this->withSession(['password_hash_web' => $oldHash])->get('/')->assertRedirect('/login'); // another device
}

public function test_the_top_bar_offers_change_password_and_sign_out_only_with_the_switch_on(): void
{
    $this->actingAs($this->account(Roles::OAD_ADMIN))->get('/')
        ->assertSee(route('account.password'))->assertSee(route('logout'));
    config(['curriculum_access.own_login' => false]);
    $this->get('/')->assertDontSee('/account/password')->assertDontSee('/logout');
    $this->get('/account/password')->assertNotFound();
}
```

- [ ] **Step 2: Run them and confirm they fail**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=ChangePasswordTest`
Expected: FAIL (no `/account/password`).

- [ ] **Step 3: Request, controller, page**
  - `ChangePasswordRequest` rules: `current_password` required, `current_password:web`; `password` required,
    `confirmed`, `Password::min(8)`, `different:current_password`.
  - `PasswordController::edit(): View` (screen `curriculum.shared.account.password`, passes
    `mustChange = $user->must_change_password`); `update(ChangePasswordRequest $request, AccountManager $accounts): RedirectResponse`
    → `changeOwnPassword`, `savedRedirect(route('curricula.index'), 'Password changed.')` (use `RespondsAfterSaving`).
  - Page: standalone like the login page; when `$mustChange` shows `Choose your own password to continue.`; otherwise
    a "Back to the module" link to `curricula.index`. Three password fields with `autocomplete="current-password"` /
    `"new-password"`. A Sign out button (POST `logout`) so a forced user can leave.

- [ ] **Step 4: Middleware and routes**
  - Routes, inside the `OwnLoginOnly` group from Task 1:

```php
Route::middleware([CurriculumAuthenticated::class, OwnLoginSession::class])->group(function () {
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password');
    Route::put('/account/password', [PasswordController::class, 'update'])->middleware('throttle:curriculum-save')->name('account.password.update');
});
```

  - Module group: add `OwnLoginSession::class, EnsurePasswordChanged::class` between `CurriculumAuthenticated::class`
    and `'can:access-curricula'`.

- [ ] **Step 5: Top bar menu**
  - In `workspace.blade.php`, when `config('curriculum_access.own_login')`, wrap the existing account block in
    `<details class="workspace-account-menu">` (summary = the current avatar, name and scope line) with a panel holding
    a "Change password" link and a "Sign out" `<form method="POST" action="{{ route('logout') }}">@csrf …</form>`.
    Switch off → markup exactly as today.
  - `app.css` (next to `.workspace-account`, line ~562): `.workspace-account-menu` (relative, summary without marker,
    cursor pointer) and `.workspace-account-panel` (absolute, right 0, white, border `stone-200`, rounded, shadow,
    min-width 12rem, z-index above the content); items use existing link/button styles and CLSU tokens.

- [ ] **Step 6: Run the tests and confirm they pass**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=ChangePasswordTest`
Expected: PASS.

- [ ] **Step 7: Run the whole suite**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`
Expected: all pass.

---

### Task 3: Super Admin account tools on Manage access

**Files:**
- Modify: `app/Services/Curriculum/Access/AccountManager.php`
- Create: `app/Http/Requests/Curriculum/CreateUserRequest.php`, `ResetPasswordRequest.php`, `AccountStatusRequest.php`
- Create: `app/Http/Controllers/Curriculum/SuperAdmin/AccountController.php`
- Modify: `app/Http/Middleware/TrimStrings.php` (`temporary_password` in `$except`)
- Modify: `app/Factories/Curriculum/PageFactory.php` (`access()` passes `ownLogin`)
- Create: `resources/views/curriculum/super-admin/access/role-fields.blade.php` (role select, help line, department
  fieldset, moved out of `index.blade.php` unchanged)
- Modify: `resources/views/curriculum/super-admin/access/index.blade.php`
- Modify: `resources/views/components/ui/notifications/confirmation-dialog.blade.php` (the "Curriculum" label gets
  `data-confirm-subject`)
- Modify: `public/js/shared/confirmation-dialog.js`, `public/js/access/access-page.js`
- Modify: `routes/web.php`
- Test: `tests/Feature/AccountManagementTest.php`, `tests/js/access.test.js`

**Interfaces:**
- Consumes: `AccessManager::assignDepartment(User $actor, User $target, string $role, ?string $college, ?string $department): void`,
  `AuthLog`, `OwnLoginOnly`, `Tests\Concerns\OwnLogin`.
- Produces:
  - `AccountManager::create(User $actor, string $name, string $email, string $role, ?string $college, ?string $department, string $temporaryPassword): User`
    (one transaction on the user's connection: create with hashed password and `must_change_password = true`, then
    `assignDepartment`; log `user-created` after the commit).
  - `AccountManager::resetPassword(User $actor, User $target, string $temporaryPassword): void`
  - `AccountManager::setActive(User $actor, User $target, bool $active): void`
  - All three: `abort_unless($actor->can('curricula.manage-access'), 403)`; reset and setActive on yourself →
    `abort(422, <own reset / own deactivation message>)`.
  - Routes (inside the existing `can:curricula.manage-access` group, each with `OwnLoginOnly::class` and
    `throttle:curriculum-save`): `curricula.access.users.store` POST `/curricula/access/users`,
    `curricula.access.password` PUT `/curricula/access/{user}/password`, `curricula.access.status` PUT
    `/curricula/access/{user}/status`.
  - Form fields: `name`, `email`, `role`, `college`, `department`, `temporary_password` (create);
    `temporary_password` (reset); `active` (`0` or `1`, status).
  - JS: `confirmAction({..., subject = 'Curriculum'})` writes `subject` into `[data-confirm-subject]`;
    `export function deactivationOptions(name)` in `access-page.js` returns
    `{ action: 'deactivate', title: 'Deactivate this account?', message: 'They will be signed out and cannot sign in until you reactivate the account. Their name stays on approvals and change logs.', curriculum: name, subject: 'User', label: 'Deactivate' }`.

- [ ] **Step 1: Write the failing PHP tests** in `tests/Feature/AccountManagementTest.php` (`use OwnLogin;`):

```php
public function test_the_super_admin_creates_a_user_who_must_choose_a_password(): void
{
    $admin = $this->account(Roles::SUPER_ADMIN);
    $this->actingAs($admin)->post('/curricula/access/users', ['name' => 'Ana Cruz', 'email' => ' Ana@Example.test ',
        'role' => Roles::OAD_ADMIN, 'temporary_password' => ' temp pass 1 '])
        ->assertRedirect('/curricula/access')->assertSessionHas('curriculum-success', 'User created.');
    $user = User::where('email', 'ana@example.test')->firstOrFail();
    $this->assertTrue($user->hasRole(Roles::OAD_ADMIN));
    $this->assertTrue($user->must_change_password);
    $this->assertTrue(Hash::check(' temp pass 1 ', $user->password)); // Review Focus 2: not trimmed
    $this->assertStringContainsString('user-created', $this->authLog());
    $this->assertStringNotContainsString('temp pass 1', $this->authLog());
}

public function test_add_user_validation(): void
{
    $this->actingAs($this->account(Roles::SUPER_ADMIN, attributes: ['email' => 'boss@example.test']));
    $this->post('/curricula/access/users', ['name' => 'Dup', 'email' => 'BOSS@example.test', 'role' => Roles::OAD_ADMIN,
        'temporary_password' => 'temp-pass-1'])
        ->assertSessionHasErrors(['email' => 'An account with this email already exists.']); // Review Focus 1
    $this->post('/curricula/access/users', ['name' => 'Chair', 'email' => 'chair2@example.test', 'role' => Roles::CHAIR,
        'temporary_password' => 'temp-pass-1'])->assertSessionHasErrors('department');
    $this->assertNull(User::where('email', 'chair2@example.test')->first()); // Review Focus 3
    $this->post('/curricula/access/users', ['name' => 'Short', 'email' => 'short@example.test', 'role' => Roles::OAD_ADMIN,
        'temporary_password' => 'short'])->assertSessionHasErrors('temporary_password');
}

public function test_only_the_super_admin_can_manage_accounts(): void
{
    $target = $this->account(Roles::CHAIR);
    $this->actingAs($this->account(Roles::OAD_ADMIN));
    $this->post('/curricula/access/users', [])->assertForbidden();
    $this->put('/curricula/access/'.$target->id.'/password', ['temporary_password' => 'temp-pass-1'])->assertForbidden();
    $this->put('/curricula/access/'.$target->id.'/status', ['active' => '0'])->assertForbidden();
}

public function test_resetting_a_password_forces_a_new_choice(): void
{
    $target = $this->account(Roles::CHAIR);
    $this->actingAs($this->account(Roles::SUPER_ADMIN))
        ->put('/curricula/access/'.$target->id.'/password', ['temporary_password' => 'temp-pass-2'])
        ->assertSessionHas('curriculum-success', 'Password reset. They will choose their own at next sign-in.');
    $this->assertTrue($target->fresh()->must_change_password);
    $this->assertTrue(Hash::check('temp-pass-2', $target->fresh()->password));
}

public function test_deactivating_and_reactivating(): void
{
    $target = $this->account(Roles::CHAIR);
    $this->actingAs($this->account(Roles::SUPER_ADMIN));
    $this->put('/curricula/access/'.$target->id.'/status', ['active' => '0'])
        ->assertSessionHas('curriculum-success', 'Account deactivated.');
    $this->assertTrue($target->fresh()->isDeactivated());
    $this->assertTrue($target->fresh()->hasRole(Roles::CHAIR)); // role kept
    $this->get('/curricula/access')->assertSeeText('Deactivated');
    $this->put('/curricula/access/'.$target->id.'/status', ['active' => '1'])
        ->assertSessionHas('curriculum-success', 'Account reactivated.');
    $this->assertFalse($target->fresh()->isDeactivated());
}

public function test_the_super_admin_cannot_reset_or_deactivate_themselves(): void
{
    $admin = $this->account(Roles::SUPER_ADMIN);
    $this->actingAs($admin)->put('/curricula/access/'.$admin->id.'/password', ['temporary_password' => 'temp-pass-1'])
        ->assertStatus(422);
    $this->put('/curricula/access/'.$admin->id.'/status', ['active' => '0'])->assertStatus(422);
    $this->assertFalse($admin->fresh()->isDeactivated());
}

public function test_the_account_tools_are_hidden_and_refused_with_the_switch_off(): void
{
    $target = $this->account(Roles::CHAIR);
    $this->actingAs($this->account(Roles::SUPER_ADMIN))->get('/curricula/access')
        ->assertSeeText('Add user')->assertSeeText('Reset password');
    config(['curriculum_access.own_login' => false]);
    $this->get('/curricula/access')->assertOk()->assertDontSeeText('Add user')->assertDontSeeText('Reset password');
    $this->post('/curricula/access/users', [])->assertNotFound();
    $this->put('/curricula/access/'.$target->id.'/status', ['active' => '0'])->assertNotFound();
}
```

- [ ] **Step 2: Run them and confirm they fail**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=AccountManagementTest`
Expected: FAIL (no routes).

- [ ] **Step 3: Requests, service, controller, routes**
  - `CreateUserRequest`: `prepareForValidation` lowercases and trims `email`. Rules: `name` required string max:255;
    `email` required email max:255 `Rule::unique(User::class, 'email')` (resolves the access connection through the
    model) with message `An account with this email already exists.`; `role` `Rule::in(array_keys(Roles::PERMISSIONS))`;
    `college`, `department` nullable string; `temporary_password` required string min:8.
  - `ResetPasswordRequest`: `temporary_password` required string min:8. `AccountStatusRequest`: `active` required boolean.
  - `AccountController` (uses `RespondsAfterSaving`): `store`, `password(ResetPasswordRequest, User $user, AccountManager)`,
    `status(AccountStatusRequest, User $user, AccountManager)`; each calls the service and
    `savedRedirect(route('curricula.access'), <flash>)`.
  - `TrimStrings::$except` gains `temporary_password`.

- [ ] **Step 4: Manage access page**
  - Move the role select, help line and department fieldset from `index.blade.php` into `role-fields.blade.php`
    unchanged (parameters: `$idSuffix`, `$moduleRole`, `$selectedCollege`, `$selectedDepartment`, plus the shared
    `$roles`, `$colleges`, `$departments`, `$programs`). Each user row includes it with `$person->id`.
  - When `$ownLogin`: an "Add user" `<details>` panel above "Users & permissions" holding a
    `<form data-access-form method="POST" action="{{ route('curricula.access.users.store') }}">` with name, email, the
    role fields (`idSuffix` `new`), and `temporary_password` (`type="text"`, `autocomplete="off"`), the help line
    "They will choose their own password at first sign-in.", and "Create user". `old()` values refill it after a
    validation error, except `temporary_password`.
  - When `$ownLogin` and `$person->id !== auth()->id()`: after the role form inside each row, an "Account" section with
    a reset form (`temporary_password`, "Reset password") and a status form (`active` hidden input; "Deactivate account"
    with `data-confirm-deactivate data-user-name="{{ $person->name }}"`, or "Reactivate account").
  - A deactivated row shows a `badge` "Deactivated" next to the role badge (switch on only).

- [ ] **Step 5: Run the PHP tests and confirm they pass**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=AccountManagementTest`
Expected: PASS.

- [ ] **Step 6: Write the failing JS test** in `tests/js/access.test.js`:

```js
import { deactivationOptions } from '../../public/js/access/access-page.js';

test('deactivating asks for confirmation naming the user', () => {
    assert.deepEqual(deactivationOptions('Ana Cruz'), {
        action: 'deactivate', title: 'Deactivate this account?',
        message: 'They will be signed out and cannot sign in until you reactivate the account. Their name stays on approvals and change logs.',
        curriculum: 'Ana Cruz', subject: 'User', label: 'Deactivate',
    });
});
```

Run: `npm test` — Expected: FAIL (`deactivationOptions` is not exported).

- [ ] **Step 7: JS**
  - `confirmation-dialog.js`: `confirmAction` takes `subject = 'Curriculum'` and sets `[data-confirm-subject]`'s text.
  - `access-page.js`: export `deactivationOptions(name)`; in `initializeAccess()` add one
    `document.addEventListener('submit', ...)` that, for a form matching `[data-confirm-deactivate]`, prevents the
    submit, awaits `confirmAction(deactivationOptions(form.dataset.userName))` and calls `form.submit()` when
    confirmed. (Delegation keeps the existing test's `document` mock working.)

Run: `npm test` — Expected: PASS (89 before, plus this one).

- [ ] **Step 8: Run the whole PHP suite**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`
Expected: all pass.

---

### Task 4: First password command and documents

**Files:**
- Create: `app/Console/Commands/SetCurriculumPassword.php`
- Test: `tests/Feature/SetPasswordCommandTest.php`
- Create: `MD/32_Login_and_Accounts.md`
- Modify: `MD/31_Roles_and_Permissions.md`, `MD/guidelines/04-security-and-validation.md`, `MD/Codebase_Explained.md`
- Modify: `docs/superpowers/specs/2026-11-25-module-login-design.md` (status line: approved and built)

**Interfaces:**
- Produces: `php artisan curriculum:set-password {email}`: asks with `$this->secret('New temporary password')`,
  refuses under 8 characters right after that first answer, then asks `$this->secret('Type it again')` and refuses a
  mismatch; sets the hash and `must_change_password = true`, logs `password-reset` with no actor.

- [ ] **Step 1: Write the failing test**

```php
public function test_it_sets_a_temporary_password_asked_without_echo(): void
{
    $user = $this->account(Roles::SUPER_ADMIN);
    $this->artisan('curriculum:set-password', ['email' => $user->email])
        ->expectsQuestion('New temporary password', 'first-pass-1')
        ->expectsQuestion('Type it again', 'first-pass-1')
        ->assertSuccessful();
    $this->assertTrue(Hash::check('first-pass-1', $user->fresh()->password));
    $this->assertTrue($user->fresh()->must_change_password);
    $this->artisan('curriculum:set-password', ['email' => 'nobody@example.test'])->assertFailed();
    $this->artisan('curriculum:set-password', ['email' => $user->email])
        ->expectsQuestion('New temporary password', 'short')->assertFailed();
}
```

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=SetPasswordCommandTest` — Expected: FAIL.

- [ ] **Step 2: Write the command** (same shape as `MakeCurriculumSuperAdmin`), run the test — Expected: PASS.

- [ ] **Step 3: Documents**
  - `MD/32_Login_and_Accounts.md`: what the login does, the switch and how to flip it (`.env` + `config:clear`), the
    Super Admin's account tools, forced first change, deactivation, the log file, the command, rollout steps, files and
    tests.
  - `MD/31`: replace the "Not yet: creating new accounts" paragraph with a pointer to MD/32.
  - `04-security-and-validation.md` line 46: "(The host CAIS owns login in this module.)" → "(The module has its own
    login, switch `CURRICULUM_OWN_LOGIN`, MD/32; when it is off, the host CAIS owns login.)"
  - `Codebase_Explained.md`: in the "Local role preview" paragraph, add that with the switch on, guests go to `/login`,
    whose local-only link leads to `/local/roles`; add the login limit (5 per minute per email and IP) to the
    "Rate limits" line.

- [ ] **Step 4: Run both suites**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact` and `npm test`
Expected: all pass.

---

### Task 5: Local rollout and a look in the browser (each command waits for the user's OK)

- [ ] **Step 1:** Ask, then run the migration on the local access database only:
  `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan migrate --database=curriculum_access --path=database/migrations/2026_11_25_000002_add_login_fields_to_users.php`
  Expected: one migration ran.
- [ ] **Step 2:** Ask, then set `CURRICULUM_OWN_LOGIN=true` in `.env` and run `artisan config:clear`.
- [ ] **Step 3:** Build CSS (`npm run build`) and open the app in the browser pane: guest → `/login`; the local link
  → `/local/roles` → sign in as the sample Super Admin; Add user (Chair with department); sign out; sign in as the new
  user with the temporary password → forced to Change password → module opens; as Super Admin, deactivate them and
  check the confirmation dialog says "User". Report what was seen.
