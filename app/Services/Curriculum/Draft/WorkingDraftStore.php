<?php

namespace App\Services\Curriculum\Draft;

use App\Data\Curriculum\WorkingDraftSubmission;
use App\Models\Curriculum\WorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Validation\ChecklistUnits;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Support\Str;

class WorkingDraftStore
{
    public function __construct(
        private readonly AccessScope $accessScope,
        private readonly ProgramOutcomes $programOutcomes,
        private readonly ProgramManifest $programManifest,
        private readonly ChecklistUnits $checklistUnits,
        private readonly CurriculumMap $curriculumMap,
        private readonly SemesterComments $semesterComments,
    ) {
    }

    /** One of the user's own unfinished drafts (404 for anyone else's). */
    public function findForEditing(User $user, string $id): WorkingDraft
    {
        $draft = WorkingDraft::ownedBy($user)->findOrFail($id);
        abort_unless($this->accessScope->canCreate($user, $draft->program_key), 403);

        return $draft;
    }

    /** Saves (or updates) an unfinished entry form for the user. */
    public function save(User $user, WorkingDraftSubmission $submission): string
    {
        $data = $submission->payload;
        $data['programObjectives'] = $this->programOutcomes->validateObjectives($data['programObjectives'] ?? []);
        $data['programOutcomes'] = $this->programOutcomes->validate($data['programOutcomes'] ?? [], objectives: $data['programObjectives']);
        abort_if(strlen(json_encode($data)) > 2000000, 422, 'Draft is too large.');
        $program = $this->programManifest->resolveSelection($data['program'], $data['major'] ?? null);
        abort_unless($this->accessScope->canCreate($user, $program['id']), 403);
        foreach ($data['rows'] as $row) {
            foreach ($row as $key => $value) {
                // Every field is a plain value, except the prerequisite list (up to 500 subject keys).
                abort_unless(is_scalar($value) || $value === null || ($key === 'prerequisite_subjects' && is_array($value)
                    && count($value) <= 500 && collect($value)->every(fn ($item) => is_string($item))), 422);
            }
        }
        $data['rows'] = $this->checklistUnits->validate($data['rows'], unfinished: true);
        $data['curriculumMap'] = $this->curriculumMap->validate(
            $data['curriculumMap'] ?? [],
            $data['rows'],
            $data['programOutcomes'],
            $data['programObjectives'],
        );
        // Kept as typed (trimmed): the semester check waits until the entry is saved as a curriculum.
        $data['semesterNotes'] = $this->semesterComments->normalize($data['semesterNotes'] ?? [], $data['rows'], checkSemesters: false);
        $draft = !empty($data['id'])
            ? WorkingDraft::ownedBy($user)->findOrFail($data['id'])
            : new WorkingDraft(['id' => (string) Str::uuid(), 'user_id' => $user->id]);
        $draft->fill(['program_key' => $program['id'], 'payload' => $data])->save();

        return $draft->id;
    }
}
