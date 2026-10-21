<?php

namespace App\Services\Curriculum\Reference;

use App\Data\Curriculum\ProgramSubmission;
use App\Models\Cais\Major;
use App\Models\Cais\Program;
use App\Models\CurriculumProgramAssignment;
use App\Models\CurriculumProgramRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProgramRequestService
{
    public function colleges(User $actor): array
    {
        $assigned = CurriculumProgramAssignment::where('user_id', $actor->getKey())->pluck('program_key');
        // Scope comes from existing assignments, never from a college posted by the browser.
        return collect(app(ProgramManifest::class)->inventoryPrograms())
            ->whereIn('id', $assigned)->pluck('college_id')->unique()->values()->all();
    }

    public function canView(User $actor, CurriculumProgramRequest $program): bool
    {
        return $actor->hasPermissionTo('curricula.view-all')
            || ($program->status === 'approved' && $actor->hasPermissionTo('curricula.view-approved'))
            || ($actor->hasPermissionTo('curricula.view-assigned')
                && in_array($program->college_key, $this->colleges($actor), true));
    }

    public function canEdit(User $actor, CurriculumProgramRequest $program): bool
    {
        return $actor->hasPermissionTo('curricula.create')
            && (string) $program->user_id === (string) $actor->getKey()
            && in_array($program->college_key, $this->colleges($actor), true)
            && in_array($program->status, ['draft', 'returned'], true);
    }

    public function save(User $actor, ProgramSubmission $input, ?string $id = null): CurriculumProgramRequest
    {
        abort_unless($actor->hasPermissionTo('curricula.create'), 403);
        abort_unless(in_array($input->college, $this->colleges($actor), true), 403);
        $normalize = static fn ($name) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
        foreach (app(ProgramManifest::class)->inventoryPrograms() as $entry) {
            if ($normalize($entry['base_program_name']) === $normalize($input->name)) {
                throw ValidationException::withMessages(['name' => 'This program already exists. Choose it in curriculum entry.']);
            }
        }
        try {
            return $actor->getConnection()->transaction(function () use ($actor, $input, $id, $normalize) {
                $program = $id ? CurriculumProgramRequest::whereKey($id)->lockForUpdate()->firstOrFail()
                    : new CurriculumProgramRequest(['id' => (string) Str::uuid(), 'user_id' => $actor->getKey(),
                        'status' => 'draft', 'edit_count' => 1, 'history' => []]);
                if ($id) {
                    abort_unless($this->canEdit($actor, $program), 403);
                    $this->checkRevision($program, $input->revision);
                }
                $program->fill([
                    'college_key' => $input->college, 'name' => $input->name, 'major_name' => $input->major,
                    // Reserve the base name across pending and approved requests, including retries.
                    'identity_hash' => hash('sha256', $normalize($input->name)),
                ]);
                if ($id && $program->isDirty(['college_key', 'name', 'major_name'])) {
                    $program->edit_count++;
                }
                $program->save();

                return $program;
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw ValidationException::withMessages(['name' => 'A request for this program already exists. Open the existing request.']);
            }
            throw $exception;
        }
    }

    public function transition(User $actor, string $id, string $action, int $revision, ?string $remarks, ?int $courseId, ?int $majorId): void
    {
        $actor->getConnection()->transaction(function () use ($actor, $id, $action, $revision, $remarks, $courseId, $majorId) {
            $program = CurriculumProgramRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canView($actor, $program), 403);
            $this->checkRevision($program, $revision);
            $previous = $program->status;
            if ($action === 'submit') {
                abort_unless($this->canEdit($actor, $program), 403);
                if ($previous === 'returned' && $program->edit_count <= $program->returned_edit_count) {
                    throw ValidationException::withMessages(['program' => 'Save corrections before submitting this program again.']);
                }
                $program->status = 'submitted';
            } else {
                abort_unless($actor->hasPermissionTo($action === 'approve' ? 'curricula.approve' : 'curricula.return'), 403);
                if ($previous !== 'submitted') {
                    throw ValidationException::withMessages(['program' => 'Only a program For Approval can receive a decision.']);
                }
                if ($action === 'approve') {
                    $this->validateMapping($program, $courseId, $majorId);
                    $program->fill(['status' => 'approved', 'course_id' => $courseId,
                        'major_id' => $program->major_name === null ? null : $majorId,
                        'mapping_database' => DB::connection(config('curriculum.connection'))->getDatabaseName()]);
                } elseif ($action === 'return') {
                    if (trim($remarks ?? '') === '') {
                        throw ValidationException::withMessages(['remarks' => 'Enter the corrections required.']);
                    }
                    $program->status = 'returned';
                    $program->returned_edit_count = $program->edit_count;
                } else {
                    abort(422);
                }
            }
            $program->remarks = $action === 'submit' ? null : $remarks;
            $program->history = [...$program->history, ['from' => $previous, 'to' => $program->status,
                'user_id' => (string) $actor->getKey(), 'at' => now()->toIso8601String(), 'remarks' => $program->remarks]];
            $program->save();
        });
    }

    private function checkRevision(CurriculumProgramRequest $program, ?int $revision): void
    {
        if ($program->edit_count !== $revision) {
            throw ValidationException::withMessages(['program' => 'This program has changed. Refresh before continuing.']);
        }
    }

    private function validateMapping(CurriculumProgramRequest $program, ?int $courseId, ?int $majorId): void
    {
        $collegeId = app(ProgramMappings::class)->college($program->college_key);
        $course = $courseId ? Program::find($courseId) : null;
        if (! $collegeId || ! $course || (int) $course->college_id !== $collegeId
            || mb_strtolower(trim($course->course_desc)) !== mb_strtolower(trim($program->name))) {
            throw ValidationException::withMessages(['course_id' => 'Select the matching CAIS program in this college. Its full name must match the request.']);
        }
        if ($program->major_name !== null) {
            $major = $majorId ? Major::find($majorId) : null;
            if (! $major || (int) $major->course_id !== $courseId
                || mb_strtolower(trim($major->name)) !== mb_strtolower($program->major_name)) {
                throw ValidationException::withMessages(['major_id' => 'Select the matching major belonging to this CAIS program.']);
            }
        } elseif ($majorId !== null) {
            throw ValidationException::withMessages(['major_id' => 'This program request has no major. Leave the mapping blank.']);
        }
    }
}
