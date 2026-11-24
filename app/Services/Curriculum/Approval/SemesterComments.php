<?php

namespace App\Services\Curriculum\Approval;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\Program;
use App\Models\Cais\SemesterComment;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Department Chair's notes ("comments" in code) on the semesters of a curriculum (MD/30_Semester_Comments.md).
 * - Written while the curriculum is a draft or OLOI has returned it (AccessScope::canCommentOnSemesters).
 * - Optional: a comment is not a correction, so resubmitting still needs a saved change to the checklist.
 * - Shown on the curriculum page until final approval. Printed in the NOTE rows of the Program of Study for CHED
 *   submission (the Contents Noted checklist); never on the Final Version or the OAD Checklist.
 */
class SemesterComments
{
    public function __construct(
        private readonly Snapshots $snapshots,
        private readonly AccessScope $accessScope,
        private readonly ChangeLog $changeLog,
    ) {
    }

    /** Saves the comment on one semester; an empty comment removes it. Each real change gets a change log line. */
    public function save(User $actor, string $id, int $yearLevel, int $semester, ?string $comment): void
    {
        $found = $this->snapshots->find($id);
        DB::connection(config('curriculum.connection'))->transaction(function () use ($found, $actor, $yearLevel, $semester, $comment) {
            Program::whereKey($found->course_id)->lockForUpdate()->firstOrFail();
            $row = $found->newQuery()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();
            abort_if($row->removed_at !== null || ($row instanceof CurriculumProposal && $row->official_record_id !== null), 409);
            $record = $row->record();
            abort_unless($this->accessScope->canCommentOnSemesters($actor, $record), 403);
            if (! $this->hasSemester($record, $yearLevel, $semester)) {
                throw ValidationException::withMessages(['semester' => 'This curriculum has no subjects in that semester.']);
            }
            $keys = ['record_id' => $row->record_id, 'year_level' => $yearLevel, 'semester' => $semester];
            $existing = SemesterComment::where($keys)->lockForUpdate()->first();
            $comment = trim($comment ?? '');
            if ($comment === ($existing?->comment ?? '')) {
                return;
            }
            if ($comment === '') {
                $existing->delete();
            } else {
                SemesterComment::updateOrCreate($keys, ['comment' => $comment, 'updated_by' => (string) $actor->getKey()]);
            }
            $this->changeLog->add($row, $actor, ChangeLog::SEMESTER_COMMENT, [
                'change' => $comment === '' ? 'removed' : ($existing ? 'changed' : 'added'),
                'semester' => SemesterComment::semesterName($yearLevel, $semester),
                'comment' => $comment === '' ? null : $comment,
            ]);
        });
    }

    /** @return array<string, string> the comments of one record, keyed "{year_level}-{semester}" */
    public function forRecord(string $id): array
    {
        return SemesterComment::where('record_id', $id)->get()
            ->mapWithKeys(fn (SemesterComment $comment) => [$comment->year_level.'-'.$comment->semester => $comment->comment])
            ->all();
    }

    /** Copies the comments of an older draft or returned curriculum to the proposal that holds its edits. */
    public function copy(string $fromId, string $toId): void
    {
        foreach (SemesterComment::where('record_id', $fromId)->get() as $comment) {
            SemesterComment::updateOrCreate(
                ['record_id' => $toId, 'year_level' => $comment->year_level, 'semester' => $comment->semester],
                ['comment' => $comment->comment, 'updated_by' => $comment->updated_by],
            );
        }
    }

    /** Whether the checklist (not counting elective options) has a subject in that semester. */
    private function hasSemester(array $record, int $yearLevel, int $semester): bool
    {
        foreach ($record['subjects'] ?? [] as $subject) {
            if (($subject['entry_type'] ?? '') !== 'Elective option'
                && (int) ($subject['year_level'] ?? 0) === $yearLevel && (int) ($subject['semester'] ?? 0) === $semester) {
                return true;
            }
        }

        return false;
    }
}
