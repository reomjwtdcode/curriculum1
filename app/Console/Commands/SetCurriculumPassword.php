<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Curriculum\Access\AuthLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Gives an existing user a temporary password for the module's own login (MD/32). Needed once per environment, for
 * the first Super Admin, where nobody can sign in yet. The password is asked without echo, never taken as an
 * argument, so it stays out of the shell history. The person chooses their own at first sign-in.
 */
class SetCurriculumPassword extends Command
{
    protected $signature = 'curriculum:set-password {email : The email of an existing user}';
    protected $description = 'Set a temporary password for a user of the curriculum module\'s own login.';

    public function handle(AuthLog $log): int
    {
        $user = User::findByEmail($this->argument('email'));
        if ($user === null) {
            $this->error('No user has that email.');

            return self::FAILURE;
        }
        $password = (string) $this->secret('New temporary password');
        if (mb_strlen($password) < 8) {
            $this->error('The password must be at least 8 characters.');

            return self::FAILURE;
        }
        if ((string) $this->secret('Type it again') !== $password) {
            $this->error('The two passwords do not match. Nothing was changed.');

            return self::FAILURE;
        }
        $user->forceFill(['password' => Hash::make($password), 'must_change_password' => true])->save();
        $log->record('password-reset', 'success', null, $user, ['via' => 'console']);
        $this->info($user->name.' can now sign in with that temporary password, then choose their own.');

        return self::SUCCESS;
    }
}
