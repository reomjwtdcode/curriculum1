<?php

namespace App\Services\Curriculum\Draft;

use App\Data\Curriculum\WorkingDraftSubmission;
use App\Models\Curriculum\WorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Validation\ChecklistUnits;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Support\Str;

class WorkingDraftStore
{
    public function findForEditing(User $user, string $id): WorkingDraft
    {
        $draft = WorkingDraft::ownedBy($user)->findOrFail($id);
        abort_unless(app(AccessScope::class)->canCreate($user, $draft->program_key), 403);

        return $draft;
    }

    public function save(User $user, WorkingDraftSubmission $submission): string
    {
        $data = $submission->payload;
        $data['programObjectives'] = app(ProgramOutcomes::class)->validateObjectives($data['programObjectives'] ?? []);
        $data['programOutcomes'] = app(ProgramOutcomes::class)->validate($data['programOutcomes'] ?? [], objectives: $data['programObjectives']);
        abort_if(strlen(json_encode($data)) > 2000000, 422, 'Draft is too large.');
        $program = app(ProgramManifest::class)->resolveSelection($data['program'], $data['major'] ?? null);
        abort_unless(app(AccessScope::class)->canCreate($user, $program['id']), 403);
        foreach ($data['rows'] as $row) {
            foreach ($row as $key => $value) {
                abort_unless(is_scalar($value) || $value === null || ($key === 'prerequisite_subjects' && is_array($value) && count($value) <= 500 && collect($value)->every(fn ($item) => is_string($item))), 422);
            }
        }
        $data['rows'] = app(ChecklistUnits::class)->validate($data['rows'], unfinished: true);
        $data['curriculumMap'] = app(CurriculumMap::class)->validate($data['curriculumMap'] ?? [], $data['rows'], $data['programOutcomes'], $data['programObjectives']);
        $draft = !empty($data['id'])
            ? WorkingDraft::ownedBy($user)->findOrFail($data['id'])
            : new WorkingDraft(['id' => (string) Str::uuid(), 'user_id' => $user->id]);
        $draft->fill(['program_key' => $program['id'], 'payload' => $data])->save();

        return $draft->id;
    }
}
