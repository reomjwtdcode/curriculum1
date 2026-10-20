<?php

namespace Database\Seeders;

use App\Services\Curriculum\Access\CurriculumRoles;
use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CurriculumRoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (CurriculumRoles::PERMISSIONS as $role => $permissions) {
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
