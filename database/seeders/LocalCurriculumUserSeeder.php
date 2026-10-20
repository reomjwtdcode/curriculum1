<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Curriculum\Access\CurriculumRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LocalCurriculumUserSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local') && config('curriculum_access.local_preview'), 403);
        $this->call(CurriculumRoleSeeder::class);
        foreach ([CurriculumRoles::ADMIN => 'admin', CurriculumRoles::CHAIR => 'chair', CurriculumRoles::OLOI => 'oloi'] as $role => $key) {
            $user = User::firstOrCreate(['email' => $key.'@curriculum.local.invalid'], [
                'name' => 'Local preview: '.$role, 'password' => Hash::make(Str::random(64)),
            ]);
            $user->syncRoles([$role]);
        }
    }
}
