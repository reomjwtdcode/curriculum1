<?php

namespace Tests\Feature;

use App\Models\Curriculum\ProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * `curriculum:make-test-accounts` (MD/32): the test accounts on a developer's computer, never on a server. Five role
 * accounts plus one college-wide Department Chair per college, all with the password from .env.
 */
class MakeTestAccountsCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'local');
        config(['app.env' => 'local', 'curriculum_access.test_account_password' => 'local-test-pass-1']);
    }

    public function test_it_refuses_outside_a_developers_computer(): void
    {
        $this->app->instance('env', 'production');
        $before = User::count();
        $this->artisan('curriculum:make-test-accounts')->assertFailed();
        $this->assertSame($before, User::count());
    }

    public function test_the_env_option_cannot_get_past_the_check_on_a_server(): void
    {
        // `php artisan curriculum:make-test-accounts --env=local` on a server: the app runs as "local", but the
        // server's .env (config app.env) still says production.
        config(['app.env' => 'production']);
        $before = User::count();
        $this->artisan('curriculum:make-test-accounts')->assertFailed();
        $this->assertSame($before, User::count());
    }

    public function test_it_refuses_without_a_test_password(): void
    {
        config(['curriculum_access.test_account_password' => null]);
        $this->artisan('curriculum:make-test-accounts')->assertFailed();
        config(['curriculum_access.test_account_password' => 'short']);
        $this->artisan('curriculum:make-test-accounts')->assertFailed();
        $this->assertNull(User::where('email', 'super-admin@curriculum.local.invalid')->first());
    }

    public function test_it_makes_the_role_accounts_and_one_college_wide_chair_per_college(): void
    {
        $this->artisan('curriculum:make-test-accounts')->assertSuccessful()
            ->doesntExpectOutputToContain('local-test-pass-1');
        $reference = app(ProgramManifest::class)->reference();
        foreach ([
            'super-admin' => Roles::SUPER_ADMIN, 'admin' => Roles::OAD_ADMIN, 'oloi' => Roles::OLOI_APPROVER,
            'oloi-viewer' => Roles::OLOI_VIEWER, 'chair' => Roles::CHAIR,
        ] as $key => $role) {
            $user = User::where('email', "$key@curriculum.local.invalid")->firstOrFail();
            $this->assertTrue($user->hasRole($role), $key);
            $this->assertTrue(Hash::check('local-test-pass-1', $user->password), $key);
            $this->assertFalse($user->must_change_password, $key);
            $this->assertNull($user->deactivated_at, $key);
        }
        $this->assertSame(
            'engineering:civil-engineering',
            User::where('email', 'chair@curriculum.local.invalid')->value('curriculum_department_key'),
        );
        $scope = app(AccessScope::class);
        foreach ($reference['colleges'] as $college) {
            $chair = User::where('email', "chair.{$college['id']}@curriculum.local.invalid")->firstOrFail();
            $this->assertSame('Test Chair: '.$college['name'], $chair->name);
            $this->assertTrue($chair->hasRole(Roles::CHAIR));
            $this->assertNull($chair->curriculum_department_key);
            $this->assertTrue(Hash::check('local-test-pass-1', $chair->password));
            foreach ($reference['programs'] as $program) {
                $this->assertSame(
                    $program['college_id'] === $college['id'],
                    $scope->assigned($chair, $program['id']),
                    "{$college['id']} chair and {$program['id']}",
                );
            }
        }
        $this->assertSame(5 + count($reference['colleges']), User::where('email', 'like', '%@curriculum.local.invalid')->count());
    }

    public function test_an_existing_account_keeps_its_id(): void
    {
        $existing = User::create(['name' => 'Local preview: Department Chair', 'email' => 'chair@curriculum.local.invalid',
            'password' => Hash::make('old-unknown-password')]);
        $existing->assignRole(Roles::CHAIR);
        $this->artisan('curriculum:make-test-accounts')->assertSuccessful();
        $chair = User::where('email', 'chair@curriculum.local.invalid')->firstOrFail();
        $this->assertSame($existing->id, $chair->id);
        $this->assertSame('Test: Department Chair', $chair->name);
        $this->assertTrue(Hash::check('local-test-pass-1', $chair->password));
    }

    public function test_running_it_again_keeps_ids_and_a_changed_department_and_resets_college_chairs(): void
    {
        $this->artisan('curriculum:make-test-accounts')->assertSuccessful();
        $count = User::count();
        $chair = User::where('email', 'chair@curriculum.local.invalid')->firstOrFail();
        $chair->forceFill(['curriculum_department_key' => 'science:chemistry'])->save(); // as if changed in Manage access
        $collegeChair = User::where('email', 'chair.education@curriculum.local.invalid')->firstOrFail();
        $rows = ProgramAssignment::where('user_id', $collegeChair->id)->count();
        ProgramAssignment::where('user_id', $collegeChair->id)->delete();
        $this->artisan('curriculum:make-test-accounts')->assertSuccessful();
        $this->assertSame($count, User::count());
        $this->assertSame('science:chemistry', $chair->fresh()->curriculum_department_key);
        $this->assertGreaterThan(0, $rows);
        $this->assertSame($rows, ProgramAssignment::where('user_id', $collegeChair->id)->count());
    }
}
