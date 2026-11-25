<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The workspace top bar says, under the user's name, which department the user works as (Nov 24):
 * a chair's department and college, or "All departments" for Admin and OLOI.
 */
class WorkspaceScopeLabelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a_chair_sees_their_department_and_college(): void
    {
        $this->actingAs($this->chair('agriculture:soil-science'));

        $this->assertSame('Department of Soil Science · College of Agriculture', $this->scopeLabel());
    }

    public function test_a_department_display_name_is_used(): void
    {
        $this->actingAs($this->chair('agriculture:agricultural-extension-education'));

        $this->assertSame('Department of Agricultural Extension · College of Agriculture', $this->scopeLabel());
    }

    public function test_a_chair_without_a_department_sees_assigned_programs(): void
    {
        // The base test case signs in a chair with an explicit program list and no department.
        $this->assertSame('Department Chair · Assigned programs', $this->scopeLabel());
    }

    public function test_an_unknown_saved_department_falls_back(): void
    {
        $this->actingAs($this->chair('agriculture:no-such-department'));

        $this->assertSame('Department Chair · Assigned programs', $this->scopeLabel());
    }

    public function test_every_all_departments_role_names_itself(): void
    {
        $roles = [
            Roles::SUPER_ADMIN => 'super-admin', Roles::OAD_ADMIN => 'admin',
            Roles::OLOI_APPROVER => 'oloi', Roles::OLOI_VIEWER => 'oloi-viewer',
        ];
        foreach ($roles as $role => $key) {
            $this->actingAs($this->userWithRole($role, $key));
            $this->assertSame($role.' · All departments', $this->scopeLabel());
        }
    }

    private function chair(string $department): User
    {
        $chair = $this->userWithRole(Roles::CHAIR, 'department-chair');
        $chair->forceFill(['curriculum_department_key' => $department])->save();

        return $chair;
    }

    private function userWithRole(string $role, string $key): User
    {
        $user = User::create(['name' => 'Sample '.$key, 'email' => $key.'@example.test', 'password' => 'unused-test-password']);
        $user->assignRole($role);

        return $user;
    }

    /** The text of the top bar's department line, or null when the page has none. */
    private function scopeLabel(): ?string
    {
        $html = $this->get(route('curricula.index'))->assertOk()->getContent();

        return preg_match('/<span[^>]*class="workspace-account-scope"[^>]*>\s*(.*?)\s*<\/span/s', $html, $match)
            ? html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5)
            : null;
    }
}
