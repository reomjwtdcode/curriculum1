<?php

namespace App\Services\Curriculum\Approval;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\Program;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\Draft\ProposalStore;
use App\Services\Curriculum\Publication\Publisher;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalService
{
    public function __construct(
        private readonly Snapshots $snapshots,
        private readonly AccessScope $accessScope,
        private readonly ProgramOutcomes $programOutcomes,
        private readonly CurriculumMap $curriculumMap,
        private readonly ProposalStore $proposalStore,
        private readonly Publisher $publisher,
    ) {
    }

    /** Submits, approves or returns a curriculum; approving a proposal publishes it as the next official version. */
    public function transition(User $actor, string $id, string $action, ?string $remarks): void
    {
        DB::connection(config('curriculum.connection'))->transaction(function () use ($actor, $id, $action, $remarks) {
            $publication = $this->snapshots->find($id);
            if ($publication->course_id) {
                Program::whereKey($publication->course_id)->lockForUpdate()->firstOrFail();
            }
            $publication = $publication->newQuery()->whereKey($publication->getKey())->lockForUpdate()->firstOrFail();
            abort_if($publication->removed_at !== null || $publication->official_record_id !== null, 409);
            $record = $publication->record();
            $proposal = $publication instanceof CurriculumProposal;
            $access = $this->accessScope;
            abort_unless($access->canView($actor, $record), 403);
            $status = ApprovalStatus::of($record);
            if ($action === 'submit') {
                abort_unless($access->canSubmit($actor, $record), 403);
                if ($status === ApprovalStatus::RETURNED && ! $proposal) {
                    throw ValidationException::withMessages([
                        'approval' => 'Save your corrections as a new curriculum version before submitting to OLOI again.',
                    ]);
                }
                $valid = $status === ApprovalStatus::DRAFT || ($proposal && $status === ApprovalStatus::RETURNED);
                if ($valid && ! $proposal) {
                    $this->programOutcomes->validate($record['program_outcomes'] ?? [], complete: true, objectives: $record['program_objectives'] ?? []);
                    $this->curriculumMap->validate(
                        $record['curriculum_map'] ?? [],
                        $record['subjects'] ?? [],
                        $record['program_outcomes'] ?? [],
                        $record['program_objectives'] ?? [],
                        complete: true,
                    );
                }
                if ($proposal && $valid) {
                    $this->proposalStore->validateSubmission($record);
                }
                $next = ApprovalStatus::SUBMITTED;
            } elseif ($action === 'approve') {
                abort_unless($actor->can('curricula.approve'), 403);
                $valid = $status === ApprovalStatus::SUBMITTED;
                $next = ApprovalStatus::APPROVED;
                if ($valid && ! $proposal) {
                    $this->programOutcomes->validate($record['program_outcomes'] ?? [], complete: true, objectives: $record['program_objectives'] ?? []);
                    $this->curriculumMap->validate(
                        $record['curriculum_map'] ?? [],
                        $record['subjects'] ?? [],
                        $record['program_outcomes'] ?? [],
                        $record['program_objectives'] ?? [],
                        complete: true,
                    );
                }
            } elseif ($action === 'return') {
                abort_unless($actor->can('curricula.return'), 403);
                $valid = $status === ApprovalStatus::SUBMITTED;
                $next = ApprovalStatus::RETURNED;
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
            if ($proposal && $next === ApprovalStatus::RETURNED) {
                $record['returned_edit_count'] = $record['edit_count'];
            }
            $record['approval_remarks'] = in_array($action, ['return', 'approve'], true) && trim($remarks ?? '') !== ''
                ? trim($remarks)
                : null;
            $record['approval_history'][] = [
                'from' => $status, 'to' => $next, 'user_id' => (string) $actor->getKey(),
                'at' => now()->toIso8601String(), 'remarks' => $record['approval_remarks'],
            ];
            if ($proposal && $next === ApprovalStatus::APPROVED) {
                $this->proposalStore->validateSubmission($record);
                $series = $record['series_id'] ?? $id;
                $version = CurriculumPublication::officialVersions((int) $publication->course_id, $series)
                    ->max(fn ($item) => (int) $item->version) ?? 0;
                $record['version'] = $version + 1;
                $record['is_proposal'] = false;
                $record['approved_proposal'] = true;
                $this->publisher->publish($record);
                $publication->official_record_id = $id;
                $publication->open_series_id = null;
            } elseif ($next === ApprovalStatus::APPROVED) {
                $publication->curriculum()->update(['approved_date' => now()->toDateString()]);
            }
            $publication->source_record = $record;
            $publication->save();
            // Approval does not set the effective/active status. That policy is unconfirmed.
        });
    }
}
