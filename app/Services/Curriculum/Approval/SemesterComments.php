<?php

namespace App\Services\Curriculum\Approval;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\SemesterComment;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use Illuminate\Validation\ValidationException;

/**
 * The Department Chair's notes ("comments" in code) on the semesters of a curriculum (MD/30_Semester_Comments.md).
 * - Written in the editor's semester cards and saved with the editor's save, while the curriculum is a draft or
 *   OLOI has returned it (AccessScope::canCommentOnSemesters).
 * - Optional: a note is not a correction, so resubmitting still needs a saved change to the checklist.
 * - Shown read-only on the curriculum page until final approval. Printed in the NOTE rows of the Program of Study
 *   for CHED submission (the Contents Noted checklist); never on the Final Version or the OAD Checklist.
 */
class SemesterComments
{
    public function __construct(
        private readonly AccessScope $accessScope,
        private readonly ChangeLog $changeLog,
    ) {
    }

    /** Validation rules for the editor's `semesterNotes`: text keyed "{year}-{semester}". */
    public function rules(): array
    {
        return [
            'semesterNotes' => ['sometimes', 'nullable', 'array', 'max:18'],
            'semesterNotes.*' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['semesterNotes.*' => 'note'];
    }

    /**
     * The editor's notes, trimmed, empty ones left out, sorted by semester. Refuses an unknown semester and, unless
     * $checkSemesters is false (private working drafts), a note on a semester without subjects.
     *
     * @return array<string, string>
     */
    public function normalize(?array $notes, array $rows, bool $checkSemesters = true): array
    {
        $clean = [];
        $errors = [];
        foreach ($notes ?? [] as $key => $note) {
            $note = trim((string) ($note ?? ''));
            if ($note === '') {
                continue;
            }
            if (! preg_match('/^([1-6])-([1-3])$/', (string) $key, $match)) {
                $errors['semesterNotes'] = 'A note belongs to a semester that does not exist.';
            } elseif ($checkSemesters && ! $this->hasSemester($rows, (int) $match[1], (int) $match[2])) {
                $errors['semesterNotes.'.$key] = 'Add a subject to this semester, or clear its note.';
            } else {
                $clean[(string) $key] = $note;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        ksort($clean);

        return $clean;
    }

    /** The notes the editor starts with: the record's own while it is a draft or returned; none once approved. */
    public function forEditing(array $record): array
    {
        return in_array(ApprovalStatus::of($record), [ApprovalStatus::DRAFT, ApprovalStatus::RETURNED], true)
            ? $this->forRecord($record['id']) : [];
    }

    /**
     * Makes a proposal's notes match the editor's (from normalize()). Call inside the save transaction. Checks
     * AccessScope::canCommentOnSemesters only when something changes; each change gets a change log line.
     */
    public function sync(CurriculumProposal $proposal, User $actor, array $notes): void
    {
        $existing = SemesterComment::where('record_id', $proposal->record_id)->lockForUpdate()->get()
            ->keyBy(fn (SemesterComment $comment) => $comment->year_level.'-'.$comment->semester);
        $changes = collect([...array_keys($notes), ...$existing->keys()->all()])->map(fn ($key) => (string) $key)
            ->unique()->sort()
            ->filter(fn (string $key) => ($notes[$key] ?? '') !== ($existing->get($key)?->comment ?? ''));
        if ($changes->isEmpty()) {
            return;
        }
        abort_unless($this->accessScope->canCommentOnSemesters($actor, $proposal->record()), 403);
        foreach ($changes as $key) {
            [$yearLevel, $semester] = array_map('intval', explode('-', $key));
            $note = $notes[$key] ?? '';
            $old = $existing->get($key);
            if ($note === '') {
                $old->delete();
            } else {
                SemesterComment::updateOrCreate(
                    ['record_id' => $proposal->record_id, 'year_level' => $yearLevel, 'semester' => $semester],
                    ['comment' => $note, 'updated_by' => (string) $actor->getKey()],
                );
            }
            $this->changeLog->add($proposal, $actor, ChangeLog::SEMESTER_COMMENT, [
                'change' => $note === '' ? 'removed' : ($old ? 'changed' : 'added'),
                'semester' => SemesterComment::semesterName($yearLevel, $semester),
                'comment' => $note === '' ? null : $note,
            ]);
        }
    }

    /** @return array<string, string> the comments of one record, keyed "{year_level}-{semester}" */
    public function forRecord(string $id): array
    {
        return SemesterComment::where('record_id', $id)->get()
            ->mapWithKeys(fn (SemesterComment $comment) => [$comment->year_level.'-'.$comment->semester => $comment->comment])
            ->sortKeys()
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
    private function hasSemester(array $rows, int $yearLevel, int $semester): bool
    {
        foreach ($rows as $subject) {
            if (($subject['entry_type'] ?? '') !== 'Elective option'
                && (int) ($subject['year_level'] ?? 0) === $yearLevel && (int) ($subject['semester'] ?? 0) === $semester) {
                return true;
            }
        }

        return false;
    }
}
