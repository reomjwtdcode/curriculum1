<?php

namespace App\Services\Curriculum\Draft;

use App\Data\Curriculum\WorkingDraftSubmission;
use App\Models\CurriculumWorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Access\CurriculumAccess;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Validation\ChecklistUnits;
use Illuminate\Support\Str;

class CurriculumWorkingDraftStore
{
    public function findForEditing(User $user, string $id): CurriculumWorkingDraft
    {
        $draft = CurriculumWorkingDraft::ownedBy($user)->findOrFail($id);
        abort_unless(app(CurriculumAccess::class)->canCreate($user, $draft->program_key), 403);

        return $draft;
    }

    public function save(User $user, WorkingDraftSubmission $submission): string
    {
        $data = $submission->payload;
        abort_if(strlen(json_encode($data)) > 2000000, 422, 'Draft is too large.');
        $program = app(ProgramManifest::class)->resolveSelection($data['program'], $data['major'] ?? null);
        abort_unless(app(CurriculumAccess::class)->canCreate($user, $program['id']), 403);
        foreach ($data['rows'] as $row) {
            foreach ($row as $key => $value) {
                abort_unless(is_scalar($value) || $value === null || ($key === 'prerequisite_subjects' && is_array($value) && count($value) <= 500 && collect($value)->every(fn ($item) => is_string($item))), 422);
            }
        }
        $data['rows'] = app(ChecklistUnits::class)->validate($data['rows'], unfinished: true);
        $draft = !empty($data['id'])
            ? CurriculumWorkingDraft::ownedBy($user)->findOrFail($data['id'])
            : new CurriculumWorkingDraft(['id' => (string) Str::uuid(), 'user_id' => $user->id]);
        $draft->fill(['program_key' => $program['id'], 'payload' => $data])->save();

        return $draft->id;
    }
}
