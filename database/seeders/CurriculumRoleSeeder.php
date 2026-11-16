<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class CurriculumRoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // Retain known capabilities used by integration checks without granting them to Admin.
        foreach (['curricula.view-approved', 'curricula.revise-approved'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (Roles::PERMISSIONS as $role => $permissions) {
            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }
            $model = Role::findOrCreate($role, 'web');
            $otherPermissions = $model->permissions->pluck('name')->reject(fn ($name) => str_starts_with($name, 'curricula.'))->all();
            $model->syncPermissions([...$otherPermissions, ...$permissions]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
