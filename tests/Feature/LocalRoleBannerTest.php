<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Tests\TestCase;

/**
 * The local role preview banner names the signed-in role. The sample users' names already start with
 * "Local preview:", so showing the name read "Local role preview: Local preview: Department Chair" (Nov 22).
 */
class LocalRoleBannerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'local');
        config(['curriculum_access.local_preview' => true]);
    }

    public function test_the_banner_names_the_role_once(): void
    {
        $chair = User::create(['name' => 'Local preview: Department Chair', 'email' => 'chair@curriculum.local.invalid',
            'password' => 'unused-test-password']);
        $chair->assignRole(Roles::CHAIR);

        // (The header beside the avatar still shows the user's full name; only the banner changes.)
        $this->actingAs($chair)->get('/')->assertOk()
            ->assertSeeText('Local role preview: Department Chair')
            ->assertDontSeeText('Local role preview: Local preview:');
    }

    public function test_the_preview_offers_every_role_and_signs_in_as_it(): void
    {
        foreach (\Database\Seeders\LocalCurriculumUserSeeder::USERS as $key => $role) {
            $user = User::create(['name' => 'Local preview: '.$role, 'email' => $key.'@curriculum.local.invalid',
                'password' => 'unused-test-password']);
            $user->assignRole($role);
        }
        $page = $this->get('/local/roles')->assertOk();
        // The test sets the app to "local", where Laravel checks CSRF tokens again; the form itself sends one.
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        foreach (\Database\Seeders\LocalCurriculumUserSeeder::USERS as $key => $role) {
            $page->assertSee('value="'.$key.'"', false)->assertSeeText($role);
            $this->post('/local/roles', ['role' => $key])->assertRedirect(route('curricula.index'));
            $this->assertTrue(auth()->user()->hasRole($role), $role);
        }
    }

    public function test_a_user_without_a_role_is_shown_by_name(): void
    {
        $user = User::create(['name' => 'Roleless user', 'email' => 'roleless@example.test', 'password' => 'unused-test-password']);

        $this->actingAs($user)->get('/local/roles')->assertOk()->assertSeeText('Local role preview: Roleless user');
        auth()->logout();
        $this->get('/local/roles')->assertOk()->assertSeeText('Local role preview: Not signed in');
    }
}
