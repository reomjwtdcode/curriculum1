<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Import\ImportStore;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** The Nov 25 role split (MD/31): Super Admin, OAD Admin, OLOI Approver, OLOI Viewer, Department Chair. */
class RoleSplitTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const MIGRATION = '2026_11_25_000001_rename_curriculum_roles.php';

    public function test_each_role_has_exactly_its_permissions(): void
    {
        $expected = [
            'Super Admin' => [
                'curricula.approve', 'curricula.download', 'curricula.manage-access', 'curricula.manage-oad-details',
                'curricula.manage-review', 'curricula.manage-version', 'curricula.remove', 'curricula.return',
                'curricula.view-all',
            ],
            // Review management left the OAD Admin on Dec 10, 2026.
            'OAD Admin' => ['curricula.download', 'curricula.manage-oad-details', 'curricula.view-all'],
            'OLOI Approver' => ['curricula.approve', 'curricula.download', 'curricula.return', 'curricula.view-all'],
            'OLOI Viewer' => ['curricula.view-all'],
            'Department Chair' => [
                'curricula.create', 'curricula.download', 'curricula.edit-draft', 'curricula.submit',
                'curricula.view-assigned',
            ],
        ];

        $this->assertSame(array_keys($expected), array_keys(Roles::PERMISSIONS));
        foreach ($expected as $role => $permissions) {
            $this->assertSame(
                $permissions,
                Role::findByName($role, 'web')->permissions->pluck('name')->sort()->values()->all(),
                $role,
            );
        }
    }

    public function test_rename_keeps_existing_users(): void
    {
        $this->deleteRoles(['OAD Admin', 'OLOI Approver']);
        $admin = $this->userWith($this->oldRole('ADMIN'), 'admin');
        $oloi = $this->userWith($this->oldRole('OLOI'), 'oloi');

        $this->migration()->up();

        $this->assertTrue($admin->fresh()->hasRole('OAD Admin'));
        $this->assertTrue($oloi->fresh()->hasRole('OLOI Approver'));
        $this->assertSame(0, Role::whereIn('name', ['ADMIN', 'OLOI'])->count());

        $this->migration()->down();

        $this->assertTrue($admin->fresh()->hasRole('ADMIN'));
        $this->assertTrue($oloi->fresh()->hasRole('OLOI'));
        $this->assertSame(0, Role::whereIn('name', ['OAD Admin', 'OLOI Approver'])->count());
    }

    public function test_rename_merges_into_a_role_the_seeder_already_made(): void
    {
        // The seeder ran before the migration, so an empty "OAD Admin" exists next to the old "ADMIN".
        $admin = $this->userWith($this->oldRole('ADMIN'), 'admin');

        $this->migration()->up();

        $this->assertSame(1, Role::where('name', 'OAD Admin')->count());
        $this->assertSame(0, Role::where('name', 'ADMIN')->count());
        $this->assertTrue($admin->fresh()->hasRole('OAD Admin'));
        // The seeder owns curricula.* permissions: the old role's ones are not carried over.
        $this->assertFalse($admin->fresh()->can('curricula.manage-access'));
    }

    public function test_make_super_admin_keeps_other_modules_roles(): void
    {
        $user = $this->userWith(Role::findByName(Roles::OAD_ADMIN, 'web'), 'person');
        $user->assignRole(Role::create(['name' => 'Library Staff', 'guard_name' => 'web']));

        $this->artisan('curriculum:make-super-admin', ['email' => 'person@example.test'])
            ->expectsOutput('Sample person is now Super Admin.')
            ->assertExitCode(0);

        $this->assertSame(['Library Staff', 'Super Admin'], $user->fresh()->getRoleNames()->sort()->values()->all());
    }

    public function test_make_super_admin_rejects_an_unknown_email(): void
    {
        $this->artisan('curriculum:make-super-admin', ['email' => 'nobody@example.test'])->assertExitCode(1);
    }

    public function test_oloi_viewer_cannot_download_anything(): void
    {
        Storage::fake('local');
        $approved = $this->publishApproved([$this->bsitRow()]);
        $waiting = $this->waitingForChed();
        $this->actingAs($this->userWith(Role::findByName(Roles::OLOI_VIEWER, 'web'), 'viewer'));

        $this->get('/?curriculum='.$approved.'&scope=all')->assertOk()->assertSee('Computing &amp; Society', false)
            ->assertDontSee('Download Program of Study (PDF)')->assertDontSee('Download OAD Checklist (PDF)');
        foreach (['/download', '/download/oad-checklist', '/change-log/download'] as $path) {
            $this->get('/curricula/'.$approved.$path)->assertForbidden();
        }
        $this->get('/curricula/'.$waiting.'/download/ched-submission')->assertForbidden();
        // Viewing is allowed: the change log page opens, without its download button.
        $this->get('/curricula/'.$approved.'/change-log')->assertOk()->assertDontSee('Download change log (PDF)');
    }

    public function test_oloi_approver_downloads_every_pdf(): void
    {
        Storage::fake('local');
        $approved = $this->publishApproved([$this->bsitRow()]);
        $this->actingAs($this->userWith(Role::findByName(Roles::OLOI_APPROVER, 'web'), 'approver'));

        foreach (['/download', '/download/oad-checklist', '/change-log/download'] as $path) {
            $this->get('/curricula/'.$approved.$path)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->get('/curricula/'.$approved.'/change-log')->assertOk()->assertSee('Download change log (PDF)');
    }

    public function test_super_admin_does_everything_but_the_chairs_work(): void
    {
        Storage::fake('local');
        $approved = $this->publishApproved([$this->bsitRow()]);
        $submitted = $this->submittableDraft([$this->bsitRow()]);
        $this->changeSavedRecord($submitted, ['approval_status' => 'submitted']);
        $super = $this->userWith(Role::findByName(Roles::SUPER_ADMIN, 'web'), 'super');
        $this->actingAs($super);

        $this->get('/curricula/approvals')->assertOk();
        $this->post('/curricula/'.$submitted.'/approval', ['confirmed' => true, 'action' => 'approve-oloi'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('awaiting_ched', $this->savedRecord($submitted)['approval_status']);
        $this->put('/curricula/'.$approved.'/oad-details', ['bor_resolution' => '43-2024', 'form_code' => ''])
            ->assertRedirect()->assertSessionHasNoErrors();
        foreach (['/download', '/download/oad-checklist', '/change-log/download'] as $path) {
            $this->get('/curricula/'.$approved.$path)->assertOk();
        }
        $this->get('/curricula/'.$submitted.'/download/ched-submission')->assertOk();

        $this->get('/curricula/create')->assertForbidden();
        $draft = ['program_id' => 'bachelor-of-science-in-information-technology', 'approval_status' => 'draft'];
        $this->assertFalse(app(AccessScope::class)->canEdit($super, $draft));
    }

    /** A proposal Waiting for CHED, saved by the default (assigned) Chair. @return string its record ID */
    private function waitingForChed(): string
    {
        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Waiting for CHED', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow()]);
        $this->changeSavedRecord($id, ['approval_status' => 'awaiting_ched']);

        return $id;
    }

    private function migration(): object
    {
        $migration = require database_path('migrations/'.self::MIGRATION);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $migration;
    }

    /** A role with an old name, holding the curricula.* permission ADMIN had (to check none is carried over). */
    private function oldRole(string $name): Role
    {
        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $role->givePermissionTo('curricula.manage-access');

        return $role;
    }

    private function deleteRoles(array $names): void
    {
        Role::whereIn('name', $names)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWith(Role $role, string $key): User
    {
        $user = User::create(['name' => 'Sample '.$key, 'email' => $key.'@example.test', 'password' => 'unused-test-password']);
        $user->assignRole($role);

        return $user;
    }
}
