<?php

namespace App\Services\Curriculum\Approval;

use App\Models\Cais\CurriculumPublication;
use App\Models\User;
use App\Services\Curriculum\Access\CurriculumAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CurriculumApprovalService
{
    public function transition(User $actor, string $id, string $action, ?string $remarks): void
    {
        DB::connection(config('curriculum.connection'))->transaction(function () use ($actor, $id, $action, $remarks) {
            $publication = CurriculumPublication::where('record_id', $id)->whereNull('removed_at')->lockForUpdate()->firstOrFail();
            $record = $publication->source_record;
            $access = app(CurriculumAccess::class);
            abort_unless($access->canView($actor, $record), 403);
            $status = $record['approval_status'] ?? 'draft';
            if ($action === 'submit') {
                abort_unless($actor->hasPermissionTo('curricula.submit') && $access->assigned($actor, $record['program_id']), 403);
                if ($status === 'returned') {
                    throw ValidationException::withMessages([
                        'approval' => 'Save your corrections as a new curriculum version before submitting to OLOI again.',
                    ]);
                }
                $valid = $status === 'draft';
                $next = 'submitted';
            } elseif ($action === 'approve') {
                abort_unless($actor->hasPermissionTo('curricula.approve'), 403);
                $valid = $status === 'submitted';
                $next = 'approved';
            } elseif ($action === 'return') {
                abort_unless($actor->hasPermissionTo('curricula.return'), 403);
                $valid = $status === 'submitted';
                $next = 'returned';
                if (trim($remarks ?? '') === '') {
                    throw ValidationException::withMessages(['remarks' => 'Provide remarks explaining the corrections needed.']);
                }
            } else {
                abort(422);
            }
            if (! $valid) {
                throw ValidationException::withMessages(['approval' => 'The curriculum status changed. Refresh before trying again.']);
            }
            $record['approval_status'] = $next;
            $record['approval_remarks'] = in_array($action, ['return', 'approve'], true) && trim($remarks ?? '') !== ''
                ? trim($remarks)
                : null;
            $record['approval_history'][] = [
                'from' => $status, 'to' => $next, 'user_id' => (string) $actor->getKey(),
                'at' => now()->toIso8601String(), 'remarks' => $record['approval_remarks'],
            ];
            $publication->source_record = $record;
            $publication->save();
            if ($next === 'approved') {
                $publication->curriculum()->update(['approved_date' => now()->toDateString()]);
            }
            // Approval does not set the effective/active status. That policy is unconfirmed.
        });
    }
}
