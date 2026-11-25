<?php

namespace Tests\Feature;

use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\OwnLogin;
use Tests\TestCase;

/** `curriculum:set-password`: the first password in an environment, typed without echo (MD/32). */
class SetPasswordCommandTest extends TestCase
{
    use OwnLogin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableOwnLogin();
    }

    public function test_it_sets_a_temporary_password_asked_without_echo(): void
    {
        $user = $this->account(Roles::SUPER_ADMIN);
        $this->artisan('curriculum:set-password', ['email' => $user->email])
            ->expectsQuestion('New temporary password', 'first-pass-1')
            ->expectsQuestion('Type it again', 'first-pass-1')
            ->assertSuccessful();
        $this->assertTrue(Hash::check('first-pass-1', $user->fresh()->password));
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertStringContainsString('password-reset', $this->authLog());
        $this->assertStringNotContainsString('first-pass-1', $this->authLog());
        $this->artisan('curriculum:set-password', ['email' => 'nobody@example.test'])->assertFailed();
        $this->artisan('curriculum:set-password', ['email' => $user->email])
            ->expectsQuestion('New temporary password', 'short')->assertFailed();
        $this->artisan('curriculum:set-password', ['email' => $user->email])
            ->expectsQuestion('New temporary password', 'second-pass-1')
            ->expectsQuestion('Type it again', 'different-pass-1')
            ->assertFailed();
        $this->assertTrue(Hash::check('first-pass-1', $user->fresh()->password));
    }

    public function test_it_finds_an_email_stored_with_capitals(): void
    {
        $user = $this->account(Roles::SUPER_ADMIN, attributes: ['email' => 'Mixed.Case@Example.test']);
        $this->artisan('curriculum:set-password', ['email' => 'Mixed.Case@Example.test'])
            ->expectsQuestion('New temporary password', 'first-pass-1')
            ->expectsQuestion('Type it again', 'first-pass-1')
            ->assertSuccessful();
        $this->assertTrue(Hash::check('first-pass-1', $user->fresh()->password));
    }
}
