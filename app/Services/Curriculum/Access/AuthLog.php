<?php

namespace App\Services\Curriculum\Access;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * The record of sign-ins, failed attempts and account changes of the module's own login (MD/32), written to
 * storage/logs/auth.log (log channel `curriculum_auth`). Never pass a password in $context.
 * Actions: sign-in, sign-in-failed, sign-out, password-changed, password-reset, user-created, user-deactivated,
 * user-reactivated. Outcomes: success, failed.
 */
class AuthLog
{
    public function record(string $action, string $outcome, ?User $actor, ?User $target = null, array $context = []): void
    {
        Log::channel('curriculum_auth')->info($action, [
            'outcome' => $outcome,
            'actor_id' => $actor?->getKey(),
            'actor_email' => $actor?->email,
            'target_id' => $target?->getKey(),
            'ip' => request()->ip(),
            ...$context,
        ]);
    }
}
