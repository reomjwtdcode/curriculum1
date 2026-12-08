<?php

namespace Tests\Feature;

use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\OwnLogin;
use Tests\TestCase;

/** The module's own login (MD/32): signing in and out, the limit, deactivated accounts and the on/off switch. */
class LoginTest extends TestCase
{
    use OwnLogin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableOwnLogin();
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->getJson('/')->assertUnauthorized();
    }

    public function test_signing_in_regenerates_the_session_and_returns_to_the_intended_page(): void
    {
        $user = $this->account(Roles::OAD_ADMIN);
        $this->get('/curricula/approval-status');
        $before = session()->getId();
        $this->post('/login', ['email' => ' '.strtoupper($user->email).' ', 'password' => 'correct-horse-9'])
            ->assertRedirect('/curricula/approval-status');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId());
        $this->assertStringContainsString('sign-in', $this->authLog());
        $this->assertStringNotContainsString('correct-horse-9', $this->authLog());
    }

    public function test_an_email_stored_with_capitals_still_signs_in(): void
    {
        // Accounts that existed before the module's login (e.g. from CAIS) may have capitals in the stored email.
        $user = $this->account(Roles::OAD_ADMIN, attributes: ['email' => 'Mixed.Case@Example.test']);
        $this->post('/login', ['email' => 'Mixed.Case@Example.test', 'password' => 'correct-horse-9'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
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
        // A fetch() call gets JSON with the reason, not a redirect.
        $this->actingAs($user)->getJson('/')->assertUnauthorized()
            ->assertJsonFragment(['message' => 'This account has been deactivated. Ask the Super Admin.']);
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

    public function test_the_limit_is_recorded_without_logging_what_was_typed_as_the_email(): void
    {
        // Someone typing their password into the email box until the limit hits.
        foreach (range(1, 6) as $attempt) {
            $this->post('/login', ['email' => 'my-secret-pass', 'password' => 'x']);
        }
        $this->assertStringContainsString('too-many-attempts', $this->authLog());
        $this->assertStringNotContainsString('my-secret-pass', $this->authLog());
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

    public function test_the_role_preview_bar_is_hidden_while_the_login_is_on(): void
    {
        $this->app->instance('env', 'local');
        config(['curriculum_access.local_preview' => true]);
        $this->actingAs($this->account(Roles::SUPER_ADMIN))->get('/')->assertOk()
            ->assertDontSeeText('Local role preview')->assertDontSeeText('Switch test role');
        config(['curriculum_access.own_login' => false]);
        $this->get('/')->assertOk()->assertSeeText('Local role preview')->assertSeeText('Switch test role');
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
        $this->get('/')->assertRedirect('/local/roles');
    }

    public function test_switching_sample_roles_keeps_working_with_the_login_on(): void
    {
        $this->app->instance('env', 'local');
        config(['curriculum_access.local_preview' => true]);
        // "local" turns Laravel's CSRF check back on; the real form sends a token.
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        foreach (['super-admin' => Roles::SUPER_ADMIN, 'admin' => Roles::OAD_ADMIN] as $key => $role) {
            $this->account($role, attributes: ['email' => $key.'@curriculum.local.invalid']);
        }
        $this->post('/local/roles', ['role' => 'super-admin'])->assertRedirect('/');
        $this->get('/')->assertOk();
        $this->post('/local/roles', ['role' => 'admin'])->assertRedirect('/');
        $this->get('/')->assertOk(); // Not signed out by the previous sample user's session fingerprint.
        $this->assertAuthenticatedAs(\App\Models\User::where('email', 'admin@curriculum.local.invalid')->first());
    }

    public function test_a_signed_in_user_opening_the_login_page_goes_to_the_catalog(): void
    {
        $this->actingAs($this->account(Roles::OAD_ADMIN))->get('/login')->assertRedirect('/');
    }
}
