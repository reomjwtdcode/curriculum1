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
            $publication = app(\App\Services\Curriculum\Catalog\CurriculumSnapshots::class)->find($id);
            if ($publication->course_id) {
                \App\Models\Cais\Program::whereKey($publication->course_id)->lockForUpdate()->firstOrFail();
            }
            $publication = $publication->newQuery()->whereKey($publication->getKey())->lockForUpdate()->firstOrFail();
            abort_if($publication->removed_at !== null || $publication->official_record_id !== null, 409);
            $record = $publication->source_record;
            $proposal = $publication instanceof \App\Models\Cais\CurriculumProposal;
            $access = app(CurriculumAccess::class);
            abort_unless($access->canView($actor, $record), 403);
            $status = $record['approval_status'] ?? 'draft';
            if ($action === 'submit') {
                abort_unless($access->canSubmit($actor, $record), 403);
                if ($status === 'returned' && ! $proposal) {
                    throw ValidationException::withMessages([
                        'approval' => 'Save your corrections as a new curriculum version before submitting to OLOI again.',
                    ]);
                }
                $valid = $status === 'draft' || ($proposal && $status === 'returned');
                if ($proposal && $valid) {
                    app(\App\Services\Curriculum\Draft\CurriculumProposalStore::class)->validateSubmission($record);
                }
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
            if ($proposal && $next === 'returned') {
                $record['returned_edit_count'] = $record['edit_count'];
            }
            $record['approval_remarks'] = in_array($action, ['return', 'approve'], true) && trim($remarks ?? '') !== ''
                ? trim($remarks)
                : null;
            $record['approval_history'][] = [
                'from' => $status, 'to' => $next, 'user_id' => (string) $actor->getKey(),
                'at' => now()->toIso8601String(), 'remarks' => $record['approval_remarks'],
            ];
            if ($proposal && $next === 'approved') {
                app(\App\Services\Curriculum\Draft\CurriculumProposalStore::class)->validateSubmission($record);
                $series = $record['series_id'] ?? $id;
                $version = CurriculumPublication::where('course_id', $publication->course_id)->get()
                    ->filter(fn ($item) => ($item->source_record['series_id'] ?? $item->record_id) === $series
                        && ($item->source_record['approval_status'] ?? '') === 'approved')
                    ->max(fn ($item) => (int) $item->source_record['version']) ?? 0;
                $record['version'] = $version + 1;
                $record['is_proposal'] = false;
                $record['approved_proposal'] = true;
                app(\App\Services\Curriculum\Publication\CurriculumPublisher::class)->publish($id, approvedRecord: $record);
                $publication->official_record_id = $id;
                $publication->open_series_id = null;
            } elseif ($next === 'approved') {
                $publication->curriculum()->update(['approved_date' => now()->toDateString()]);
            }
            $publication->source_record = $record;
            $publication->save();
            // Approval does not set the effective/active status. That policy is unconfirmed.
        });
    }
}
