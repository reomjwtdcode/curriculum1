<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/** Turns on the module's own login (MD/32) for a test, with the sign-in records going to a throwaway file. */
trait OwnLogin
{
    private ?string $authLogPath = null;

    protected function enableOwnLogin(): void
    {
        config(['curriculum_access.own_login' => true]);
        Auth::logout();
        $this->authLogPath = storage_path('framework/testing/auth-log-'.bin2hex(random_bytes(6)).'.log');
        config(['logging.channels.curriculum_auth' => ['driver' => 'single', 'path' => $this->authLogPath, 'level' => 'info']]);
        Log::forgetChannel('curriculum_auth');
        $this->beforeApplicationDestroyed(function () {
            if ($this->authLogPath !== null && is_file($this->authLogPath)) {
                unlink($this->authLogPath);
            }
        });
    }

    /** Everything written to the sign-in records during this test ('' if nothing). */
    protected function authLog(): string
    {
        return $this->authLogPath !== null && is_file($this->authLogPath) ? (string) file_get_contents($this->authLogPath) : '';
    }

    /** A user with a module role and a known password; extra attributes (e.g. deactivated_at) are force-filled. */
    protected function account(string $role, string $password = 'correct-horse-9', array $attributes = []): User
    {
        $user = User::factory()->create(['password' => Hash::make($password)]);
        if ($attributes !== []) {
            $user->forceFill($attributes)->save();
        }
        $user->assignRole($role);

        return $user->fresh();
    }
}
