<?php

namespace App\Services\Curriculum\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Accounts of the module's own login (MD/32), and the messages its pages show. Roles and departments stay in
 * AccessManager. Only the Super Admin (curricula.manage-access) creates accounts, resets passwords and deactivates.
 */
class AccountManager
{
    public const WRONG_CREDENTIALS = 'The email or password is incorrect.';
    public const DEACTIVATED = 'This account has been deactivated. Ask the Super Admin.';
    public const SIGN_IN_REQUIRED = 'Sign in to access the curriculum module.';
    public const MUST_CHANGE_PASSWORD = 'Choose your own password to continue.';
    public const OWN_RESET = 'Use Change password for your own account.';
    public const OWN_DEACTIVATION = 'Ask another Super Admin to deactivate your account.';

    public function __construct(
        private readonly AccessManager $access,
        private readonly AuthLog $log,
    ) {
    }

    /**
     * The Super Admin creates an account with a role (and a department for a Chair) and a temporary password; the
     * person chooses their own password at first sign-in. Nothing is saved if the role or department is invalid.
     */
    public function create(
        User $actor,
        string $name,
        string $email,
        string $role,
        ?string $college,
        ?string $department,
        string $temporaryPassword,
    ): User {
        abort_unless($actor->can('curricula.manage-access'), 403);
        $user = DB::connection((new User())->getConnectionName())->transaction(function () use (
            $actor,
            $name,
            $email,
            $role,
            $college,
            $department,
            $temporaryPassword
        ) {
            $user = new User(['name' => $name, 'email' => $email, 'password' => Hash::make($temporaryPassword)]);
            $user->forceFill(['must_change_password' => true])->save();
            $this->access->assignDepartment($actor, $user, $role, $college, $department);

            return $user;
        });
        $this->log->record('user-created', 'success', $actor, $user, ['role' => $role]);

        return $user;
    }

    /** The Super Admin sets a new temporary password; the person's open sessions end (OwnLoginSession). */
    public function resetPassword(User $actor, User $target, string $temporaryPassword): void
    {
        abort_unless($actor->can('curricula.manage-access'), 403);
        abort_if($actor->is($target), 422, self::OWN_RESET);
        $target->forceFill(['password' => Hash::make($temporaryPassword), 'must_change_password' => true])->save();
        $this->log->record('password-reset', 'success', $actor, $target);
    }

    /** Deactivate (cannot sign in; signed out on their next click) or reactivate. The role is kept either way. */
    public function setActive(User $actor, User $target, bool $active): void
    {
        abort_unless($actor->can('curricula.manage-access'), 403);
        abort_if($actor->is($target), 422, self::OWN_DEACTIVATION);
        $target->forceFill(['deactivated_at' => $active ? null : now()])->save();
        $this->log->record($active ? 'user-reactivated' : 'user-deactivated', 'success', $actor, $target);
    }

    /**
     * The signed-in person sets their own password, which also ends a forced first change. Their other sessions end
     * on their next request (OwnLoginSession compares the stored password fingerprint).
     */
    public function changeOwnPassword(User $user, string $newPassword): void
    {
        $user->forceFill(['password' => Hash::make($newPassword), 'must_change_password' => false])->save();
        $this->log->record('password-changed', 'success', $user, $user);
    }
}
