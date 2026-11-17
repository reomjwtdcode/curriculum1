<?php

namespace App\Services\Curriculum\Approval;

use App\Data\Curriculum\ReviewChange;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewManagement
{
    public function __construct(private readonly ChangeLog $changeLog)
    {
    }

    /** A fingerprint of the record's review state, so an Admin action fails if someone changed the review meanwhile. */
    public static function token(array $record): string
    {
        return hash('sha256', json_encode([
            ApprovalStatus::of($record), $record['approval_remarks'] ?? null,
            $record['approval_history'] ?? [], $record['review_management_history'] ?? [],
        ], JSON_THROW_ON_ERROR));
    }

    /** Admin deletes a review remark or resets a curriculum's status to draft (keeping its version number). */
    public function update(string $id, ReviewChange $change): void
    {
        abort_unless(preg_match(CurriculumId::REGEX, $id), 404);
        DB::connection(config('curriculum.connection'))->transaction(function () use ($id, $change) {
            $publication = CurriculumPublication::where('record_id', $id)->notRemoved()->first()
                ?? CurriculumProposal::open()->where('record_id', $id)->firstOrFail();
            Program::whereKey($publication->course_id)->lockForUpdate()->firstOrFail();
            $publication = $publication->newQuery()->whereKey($publication->getKey())->notRemoved()->lockForUpdate()->firstOrFail();
            abort_if($publication instanceof CurriculumProposal && $publication->official_record_id !== null, 409);
            $status = ApprovalStatus::of($publication->record());
            $publication->source_record = $this->change($publication->record(), $change);
            $publication->save();
            $this->changeLog->add(
                $publication,
                $change->actorId,
                $change->action === 'reset-status' ? ChangeLog::RESET_STATUS : ChangeLog::DELETE_REMARK,
                $change->action === 'reset-status' ? ['from' => $status, 'to' => ApprovalStatus::DRAFT] : [],
            );
            if ($change->action === 'reset-status' && $publication instanceof CurriculumPublication) {
                $publication->curriculum()->update(['approved_date' => null]);
                CurriculumVersion::where('curriculum_id', $publication->curriculum_id)->update(['status' => 0]);
            }
        }, 3);
    }

    private function change(array $record, ReviewChange $change): array
    {
        if (! hash_equals(self::token($record), $change->token)) {
            throw ValidationException::withMessages(['review_management' => 'The review changed in another window. Reload before trying again.']);
        }
        $audit = ['action' => $change->action, 'actor_id' => $change->actorId, 'at' => now()->toIso8601String()];
        if ($change->action === 'delete-remark') {
            $key = $change->remarkKey;
            $text = $key === 'current' ? ($record['approval_remarks'] ?? '') : ($record['approval_history'][$key]['remarks'] ?? '');
            if (trim($text ?? '') === '') {
                throw ValidationException::withMessages(['review_management' => 'That remark is no longer available. Reload the curriculum.']);
            }
            if ($key !== 'current') {
                $record['approval_history'][$key]['remarks'] = null;
            }
            if (trim($record['approval_remarks'] ?? '') === trim($text)) {
                $record['approval_remarks'] = null;
            }
            $audit['remark_key'] = $key;
        } else {
            $status = ApprovalStatus::of($record);
            if ($status === ApprovalStatus::DRAFT) {
                throw ValidationException::withMessages(['review_management' => 'This curriculum is already Draft.']);
            }
            if ($status === ApprovalStatus::APPROVED && ! ($record['is_proposal'] ?? false)) {
                $record['approval_reset_at'] = $audit['at'];
            }
            $record['approval_status'] = ApprovalStatus::DRAFT;
            $record['approval_history'][] = ['from' => $status, 'to' => ApprovalStatus::DRAFT, 'user_id' => $change->actorId,
                'at' => $audit['at'], 'remarks' => null, 'action' => 'admin-reset'];
            unset($record['returned_edit_count'], $record['return_reason']);
        }
        $record['review_management_history'][] = $audit;

        return $record;
    }
}
