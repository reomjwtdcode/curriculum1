<?php

namespace App\Services\Curriculum\Approval;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\OadDetail;
use App\Models\Cais\Program;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Draft\ProposalStore;
use App\Services\Curriculum\Publication\Publisher;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalService
{
    /**
     * OLOI's decisions: action => [the statuses it is allowed from, the next status, the return reason].
     * CHED is not a user; OLOI records CHED's decision. See ApprovalStatus for the whole flow.
     */
    public const DECISIONS = [
        'approve-oloi' => [[ApprovalStatus::SUBMITTED], ApprovalStatus::AWAITING_CHED, null],
        'approve' => [[ApprovalStatus::SUBMITTED, ApprovalStatus::AWAITING_CHED], ApprovalStatus::APPROVED, null],
        'return-draft' => [[ApprovalStatus::SUBMITTED], ApprovalStatus::RETURNED, ApprovalStatus::RETURN_DRAFT_CORRECTIONS],
        'return-ched' => [
            [ApprovalStatus::SUBMITTED, ApprovalStatus::AWAITING_CHED],
            ApprovalStatus::RETURNED,
            ApprovalStatus::RETURN_CHED_CORRECTIONS,
        ],
    ];

    public function __construct(
        private readonly Snapshots $snapshots,
        private readonly AccessScope $accessScope,
        private readonly ProgramOutcomes $programOutcomes,
        private readonly CurriculumMap $curriculumMap,
        private readonly ProposalStore $proposalStore,
        private readonly Publisher $publisher,
        private readonly ChangeLog $changeLog,
    ) {
    }

    /**
     * A Chair submits; OLOI makes one of the DECISIONS. Only the final approval of a proposal publishes it as the
     * next official version.
     *
     * @param ?string $chedNotedOn Y-m-d, required when the next status is approved (OLOI records CHED's approval).
     *                             Saved with the OAD details, never in the hashed snapshot.
     */
    public function transition(User $actor, string $id, string $action, ?string $remarks, ?string $chedNotedOn = null): void
    {
        DB::connection(config('curriculum.connection'))->transaction(function () use ($actor, $id, $action, $remarks, $chedNotedOn) {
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
                    $this->programOutcomes->validateForSubmission($record['program_outcomes'] ?? [], $record['program_objectives'] ?? []);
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
                $reason = null;
            } elseif (isset(self::DECISIONS[$action])) {
                [$allowedFrom, $next, $reason] = self::DECISIONS[$action];
                $returning = $next === ApprovalStatus::RETURNED;
                abort_unless($actor->can($returning ? 'curricula.return' : 'curricula.approve'), 403);
                $valid = in_array($status, $allowedFrom, true);
                if ($returning && trim($remarks ?? '') === '') {
                    throw ValidationException::withMessages(['remarks' => 'Provide remarks explaining the corrections needed.']);
                }
                if ($next === ApprovalStatus::APPROVED && $chedNotedOn === null) {
                    throw ValidationException::withMessages(['ched_noted_on' => 'Enter the date CHED noted the contents.']);
                }
                if ($valid && ! $returning && ! $proposal) {
                    $this->programOutcomes->validateForSubmission($record['program_outcomes'] ?? [], $record['program_objectives'] ?? []);
                    $this->curriculumMap->validate(
                        $record['curriculum_map'] ?? [],
                        $record['subjects'] ?? [],
                        $record['program_outcomes'] ?? [],
                        $record['program_objectives'] ?? [],
                        complete: true,
                    );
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
            // The reason of the latest return; it means nothing once the curriculum moves on.
            unset($record['return_reason']);
            if ($reason !== null) {
                $record['return_reason'] = $reason;
            }
            $record['approval_remarks'] = $action !== 'submit' && trim($remarks ?? '') !== '' ? trim($remarks) : null;
            $record['approval_history'][] = [
                'from' => $status, 'to' => $next, 'user_id' => (string) $actor->getKey(),
                'at' => now()->toIso8601String(), 'remarks' => $record['approval_remarks'],
                ...($reason !== null ? ['return_reason' => $reason] : []),
            ];
            if ($proposal && $next === ApprovalStatus::APPROVED) {
                $this->proposalStore->validateSubmission($record);
                $series = $record['series_id'] ?? $id;
                $version = CurriculumPublication::officialVersions((int) $publication->course_id, $series)
                    ->max(fn ($item) => (int) $item->version) ?? 0;
                $record['version'] = $version + 1;
                $record['is_proposal'] = false;
                $record['approved_proposal'] = true;
                $curriculumId = $this->publisher->publish($record);
                $publication->official_record_id = $id;
                $publication->open_series_id = null;
            } elseif ($next === ApprovalStatus::APPROVED) {
                $publication->curriculum()->update(['approved_date' => now(config('curriculum.timezone'))->toDateString()]);
                $curriculumId = $publication->curriculum_id;
            }
            $publication->source_record = $record;
            $publication->save();
            if ($next === ApprovalStatus::APPROVED) {
                // Printed on the Final Version; Admin can correct it later (OadDetailsService).
                OadDetail::updateOrCreate(['record_id' => $id], ['ched_noted_on' => $chedNotedOn, 'updated_by' => (string) $actor->getKey()]);
                // Approved by OLOI and CHED = usable in CAIS. Earlier versions keep their status, so students
                // already on them can stay (Dec 6, 2026). Reset to Draft and Delete set it back to 0.
                CurriculumVersion::where('curriculum_id', $curriculumId)->update(['status' => 1]);
            }
            $this->changeLog->add($publication, $actor, $reason !== null ? ChangeLog::RETURN : $action, array_filter([
                'from' => $status, 'to' => $next, 'reason' => $reason,
                'with_remarks' => $record['approval_remarks'] !== null ?: null,
                'ched_noted_on' => $next === ApprovalStatus::APPROVED ? $chedNotedOn : null,
            ], fn ($value) => $value !== null));
        });
    }
}
