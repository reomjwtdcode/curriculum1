<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LocalCurriculumUserSeeder extends Seeder
{
    /** Sample user key (email <key>@curriculum.local.invalid) => role. */
    public const USERS = [
        'super-admin' => Roles::SUPER_ADMIN,
        'admin' => Roles::OAD_ADMIN,
        'chair' => Roles::CHAIR,
        'oloi' => Roles::OLOI_APPROVER,
        'oloi-viewer' => Roles::OLOI_VIEWER,
    ];

    public function run(): void
    {
        abort_unless(app()->environment('local') && config('curriculum_access.local_preview'), 403);
        $this->call(CurriculumRoleSeeder::class);
        // The sample users of the role preview (/local/roles), one per role (MD/31).
        foreach (self::USERS as $key => $role) {
            $user = User::firstOrCreate(['email' => $key.'@curriculum.local.invalid'], [
                'name' => 'Local preview: '.$role, 'password' => Hash::make(Str::random(64)),
            ]);
            $user->syncRoles([$role]);
        }
    }
}
