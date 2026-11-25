<?php

namespace Tests\Feature;

use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\OwnLogin;
use Tests\TestCase;

/** Changing your own password, the forced first change, and other sessions ending afterwards (MD/32). */
class ChangePasswordTest extends TestCase
{
    use OwnLogin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableOwnLogin();
    }

    public function test_a_user_with_a_temporary_password_must_change_it_first(): void
    {
        $user = $this->account(Roles::OAD_ADMIN, attributes: ['must_change_password' => true]);
        $this->actingAs($user)->get('/')->assertRedirect('/account/password');
        $this->getJson('/curricula/programs')->assertForbidden()
            ->assertJsonFragment(['message' => 'Choose your own password to continue.']);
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
        $this->get('/')->assertOk(); // This session stored the new password's fingerprint.
        $this->withSession(['password_hash_web' => $oldHash])->get('/')->assertRedirect('/login'); // Another device.
    }

    public function test_a_fetch_call_from_an_ended_session_gets_a_401_with_the_reason(): void
    {
        $user = $this->account(Roles::OAD_ADMIN);
        $oldHash = $user->password;
        $user->forceFill(['password' => Hash::make('changed-elsewhere-1')])->save();
        $this->actingAs($user)->withSession(['password_hash_web' => $oldHash])->getJson('/curricula/programs')
            ->assertUnauthorized()->assertJsonFragment(['message' => 'Sign in to access the curriculum module.']);
    }

    public function test_sign_out_is_a_visible_button_beside_the_account_menu(): void
    {
        $html = $this->actingAs($this->account(Roles::OAD_ADMIN))->get('/')->assertOk()->getContent();
        $start = strpos($html, '<details class="workspace-account-menu"');
        $this->assertNotFalse($start);
        $menu = substr($html, $start, strpos($html, '</details>', $start) - $start);
        $this->assertStringContainsString('Change password', $menu);
        $this->assertStringContainsString('workspace-account-chevron', $menu); // The arrow that shows it opens.
        $this->assertStringNotContainsString('Sign out', $menu);
        // Right after the menu, not inside it.
        $this->assertMatchesRegularExpression(
            '#</details>\s*<form[^>]*action="'.preg_quote(route('logout'), '#').'"[^>]*>.*?Sign out#s',
            $html,
        );
    }

    public function test_the_top_bar_offers_change_password_and_sign_out_only_with_the_switch_on(): void
    {
        $this->actingAs($this->account(Roles::OAD_ADMIN))->get('/')
            ->assertSee(route('account.password'))->assertSee(route('logout'));
        config(['curriculum_access.own_login' => false]);
        $this->get('/')->assertDontSee('/account/password')->assertDontSee('/logout');
        $this->get('/account/password')->assertNotFound();
    }
}
