<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\OwnLogin;
use Tests\TestCase;

/** The Super Admin's account tools on Manage access: Add user, Reset password, Deactivate / Reactivate (MD/32). */
class AccountManagementTest extends TestCase
{
    use OwnLogin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableOwnLogin();
    }

    public function test_the_super_admin_creates_a_user_who_must_choose_a_password(): void
    {
        $admin = $this->account(Roles::SUPER_ADMIN);
        $this->actingAs($admin)->post('/curricula/access/users', ['name' => 'Ana Cruz', 'email' => ' Ana@Example.test ',
            'role' => Roles::OAD_ADMIN, 'temporary_password' => ' temp pass 1 '])
            ->assertRedirect('/curricula/access')->assertSessionHas('curriculum-success', 'User created.');
        $user = User::where('email', 'ana@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole(Roles::OAD_ADMIN));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check(' temp pass 1 ', $user->password)); // Spaces are part of the password.
        $this->assertStringContainsString('user-created', $this->authLog());
        $this->assertStringNotContainsString('temp pass 1', $this->authLog());
    }

    public function test_a_new_chair_gets_their_department(): void
    {
        $this->actingAs($this->account(Roles::SUPER_ADMIN))->post('/curricula/access/users', [
            'name' => 'Ben Reyes', 'email' => 'ben@example.test', 'role' => Roles::CHAIR,
            'college' => 'agriculture', 'department' => 'agriculture:agri-management', 'temporary_password' => 'temp-pass-1',
        ])->assertSessionHasNoErrors();
        $chair = User::where('email', 'ben@example.test')->firstOrFail();
        $this->assertTrue($chair->hasRole(Roles::CHAIR));
        $this->assertSame('agriculture:agri-management', $chair->curriculum_department_key);
    }

    public function test_add_user_validation(): void
    {
        $this->actingAs($this->account(Roles::SUPER_ADMIN, attributes: ['email' => 'boss@example.test']));
        $this->post('/curricula/access/users', ['name' => 'Dup', 'email' => 'BOSS@example.test', 'role' => Roles::OAD_ADMIN,
            'temporary_password' => 'temp-pass-1'])
            ->assertSessionHasErrors(['email' => 'An account with this email already exists.']);
        $this->account(Roles::OLOI_VIEWER, attributes: ['email' => 'Mixed.Case@Example.test']); // Stored before lowercasing.
        $this->post('/curricula/access/users', ['name' => 'Dup', 'email' => 'mixed.case@example.test', 'role' => Roles::OAD_ADMIN,
            'temporary_password' => 'temp-pass-1'])
            ->assertSessionHasErrors(['email' => 'An account with this email already exists.']);
        $this->post('/curricula/access/users', ['name' => 'Chair', 'email' => 'chair2@example.test', 'role' => Roles::CHAIR,
            'temporary_password' => 'temp-pass-1'])->assertSessionHasErrors('department');
        $this->assertNull(User::where('email', 'chair2@example.test')->first()); // Nothing half-created.
        $this->post('/curricula/access/users', ['name' => 'Short', 'email' => 'short@example.test', 'role' => Roles::OAD_ADMIN,
            'temporary_password' => 'short'])->assertSessionHasErrors('temporary_password');
    }

    public function test_a_temporary_password_is_never_kept_for_the_next_page(): void
    {
        $target = $this->account(Roles::CHAIR);
        $this->actingAs($this->account(Roles::SUPER_ADMIN));
        $this->post('/curricula/access/users', ['name' => 'Chair', 'email' => 'chair3@example.test', 'role' => Roles::CHAIR,
            'temporary_password' => 'secret-temp-1'])->assertSessionHasErrors('department');
        $this->assertNull(session()->getOldInput('temporary_password'));
        $this->assertSame('chair3@example.test', session()->getOldInput('email')); // The rest refills the form.
        $this->put('/curricula/access/'.$target->id.'/password', ['temporary_password' => 'short77'])
            ->assertSessionHasErrors('temporary_password');
        $this->assertNull(session()->getOldInput('temporary_password'));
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
        $this->assertStringContainsString('password-reset', $this->authLog());
        $this->assertStringNotContainsString('temp-pass-2', $this->authLog());
    }

    public function test_deactivating_and_reactivating(): void
    {
        $target = $this->account(Roles::CHAIR);
        $this->actingAs($this->account(Roles::SUPER_ADMIN));
        $this->put('/curricula/access/'.$target->id.'/status', ['active' => '0'])
            ->assertSessionHas('curriculum-success', 'Account deactivated.');
        $this->assertTrue($target->fresh()->isDeactivated());
        $this->assertTrue($target->fresh()->hasRole(Roles::CHAIR)); // The role is kept for reactivation.
        $this->get('/curricula/access')->assertSeeText('Deactivated');
        $this->put('/curricula/access/'.$target->id.'/status', ['active' => '1'])
            ->assertSessionHas('curriculum-success', 'Account reactivated.');
        $this->assertFalse($target->fresh()->isDeactivated());
        $this->assertStringContainsString('user-deactivated', $this->authLog());
        $this->assertStringContainsString('user-reactivated', $this->authLog());
    }

    public function test_the_super_admin_cannot_reset_or_deactivate_themselves(): void
    {
        $admin = $this->account(Roles::SUPER_ADMIN);
        $this->actingAs($admin)->put('/curricula/access/'.$admin->id.'/password', ['temporary_password' => 'temp-pass-1'])
            ->assertStatus(422);
        $this->put('/curricula/access/'.$admin->id.'/status', ['active' => '0'])->assertStatus(422);
        $this->assertFalse($admin->fresh()->isDeactivated());
        $this->assertFalse($admin->fresh()->must_change_password);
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
}
