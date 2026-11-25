<?php

namespace App\Console\Commands;

use App\Models\Curriculum\ProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Makes an existing user the curriculum module's Super Admin (MD/31). Needed once per environment after the Nov 25
 * role split: until a Super Admin exists, nobody can open Manage access. Roles from other CAIS modules are kept.
 */
class MakeCurriculumSuperAdmin extends Command
{
    protected $signature = 'curriculum:make-super-admin {email : The email of an existing user}';
    protected $description = 'Give an existing user the curriculum Super Admin role (replaces their other module role).';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No user has that email.');

            return self::FAILURE;
        }
        DB::connection($user->getConnectionName())->transaction(function () use ($user) {
            $otherRoles = $user->roles->pluck('name')->diff(array_keys(Roles::PERMISSIONS))->all();
            $user->syncRoles([...$otherRoles, Roles::SUPER_ADMIN]);
            $user->forceFill(['curriculum_department_key' => null])->save();
            ProgramAssignment::where('user_id', $user->getKey())->delete();
        });
        $this->info($user->name.' is now Super Admin.');

        return self::SUCCESS;
    }
}
