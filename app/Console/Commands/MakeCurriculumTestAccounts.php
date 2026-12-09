<?php

namespace App\Console\Commands;

use App\Models\Curriculum\ProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Access\AccessManager;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Reference\ProgramManifest;
use Database\Seeders\CurriculumRoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The test accounts on a developer's computer (MD/32), all with CURRICULUM_TEST_ACCOUNT_PASSWORD: one account per
 * role, and one college-wide Department Chair per college (no department; every program of the college). Never on a
 * server: a known password must not exist there. Running it again refreshes them and keeps their IDs.
 */
class MakeCurriculumTestAccounts extends Command
{
    /** Role account key (email <key>@curriculum.local.invalid) => role. Super Admin first: it is the others' actor. */
    public const ROLE_ACCOUNTS = [
        'super-admin' => Roles::SUPER_ADMIN,
        'admin' => Roles::OAD_ADMIN,
        'oloi' => Roles::OLOI_APPROVER,
        'oloi-viewer' => Roles::OLOI_VIEWER,
        'chair' => Roles::CHAIR,
    ];

    /** The one-department Chair's department when it has none yet (an existing one is kept). */
    public const CHAIR_DEPARTMENT = 'engineering:civil-engineering';

    public const EMAIL_DOMAIN = '@curriculum.local.invalid';

    protected $signature = 'curriculum:make-test-accounts';
    protected $description = "Create or refresh the test accounts on a developer's computer (APP_ENV=local only).";

    public function handle(AccessManager $access, ProgramManifest $manifest): int
    {
        // Both must say local: `--env=local` changes the app's environment but not the .env's APP_ENV (app.env).
        if (! app()->environment('local') || config('app.env') !== 'local') {
            $this->error("Test accounts are for a developer's computer only (APP_ENV=local).");

            return self::FAILURE;
        }
        $password = (string) config('curriculum_access.test_account_password');
        if (mb_strlen($password) < 8) {
            $this->error('Set CURRICULUM_TEST_ACCOUNT_PASSWORD (at least 8 characters) in .env first.');

            return self::FAILURE;
        }

        $this->laravel->make(CurriculumRoleSeeder::class)->run();
        $reference = $manifest->reference();
        $lines = DB::connection((new User())->getConnectionName())->transaction(function () use ($access, $reference, $password) {
            $lines = [];
            $superAdmin = $this->account('super-admin', 'Test: '.Roles::SUPER_ADMIN, $password);
            $otherRoles = $superAdmin->roles->pluck('name')->diff(array_keys(Roles::PERMISSIONS))->all();
            $superAdmin->syncRoles([...$otherRoles, Roles::SUPER_ADMIN]);
            $superAdmin->forceFill(['curriculum_department_key' => null])->save();
            ProgramAssignment::where('user_id', $superAdmin->getKey())->delete();
            $lines[] = [$superAdmin->email, Roles::SUPER_ADMIN, '-'];

            foreach (self::ROLE_ACCOUNTS as $key => $role) {
                if ($role === Roles::SUPER_ADMIN) {
                    continue;
                }
                $user = $this->account($key, 'Test: '.$role, $password);
                if ($role === Roles::CHAIR) {
                    $department = $user->curriculum_department_key ?? self::CHAIR_DEPARTMENT;
                    $access->assignDepartment($superAdmin, $user, $role, explode(':', $department)[0], $department);
                    $lines[] = [$user->email, $role, $department];
                } else {
                    $access->assign($superAdmin, $user, $role, []);
                    $lines[] = [$user->email, $role, '-'];
                }
            }

            foreach ($reference['colleges'] as $college) {
                $user = $this->account('chair.'.$college['id'], 'Test Chair: '.$college['name'], $password);
                $programs = array_values(array_column(array_filter(
                    $reference['programs'],
                    fn ($program) => $program['college_id'] === $college['id'],
                ), 'id'));
                $access->assign($superAdmin, $user, Roles::CHAIR, $programs);
                $lines[] = [$user->email, Roles::CHAIR, count($programs).' programs ('.$college['name'].')'];
            }

            return $lines;
        });

        $this->table(['Email', 'Role', 'Department or programs'], $lines);
        $this->info(count($lines).' test accounts ready. Their password is CURRICULUM_TEST_ACCOUNT_PASSWORD in .env.');

        return self::SUCCESS;
    }

    /** The account with this key's email (kept, with its ID, if it exists), active, with the test password. */
    private function account(string $key, string $name, string $password): User
    {
        $user = User::findByEmail($key.self::EMAIL_DOMAIN) ?? new User(['email' => $key.self::EMAIL_DOMAIN]);
        $user->fill(['name' => $name, 'password' => Hash::make($password)]);
        $user->forceFill(['must_change_password' => false, 'deactivated_at' => null])->save();

        return $user->fresh();
    }
}
