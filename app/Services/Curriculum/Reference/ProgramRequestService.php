<?php

namespace App\Services\Curriculum\Reference;

use App\Data\Curriculum\ProgramSubmission;
use App\Models\Cais\Major;
use App\Models\Cais\Program;
use App\Models\Curriculum\ProgramMajor;
use App\Models\Curriculum\RequestedProgram;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Approval\ApprovalStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProgramRequestService
{
    public function __construct(
        private readonly AccessScope $accessScope,
        private readonly ProgramManifest $programManifest,
        private readonly ProgramMappings $programMappings,
    ) {
    }

    /** The colleges this user may request programs for. */
    public function colleges(User $actor): array
    {
        // Scope comes from the same assignment rule as the catalog (AccessScope), never from a
        // college posted by the browser. Only inventory programs count, so this never recurses
        // into program-request entries (whose access depends on these colleges).
        $scope = $this->accessScope;

        return collect($this->programManifest->inventoryPrograms())
            ->filter(fn ($entry) => $scope->assigned($actor, $entry['id']) || $scope->assigned($actor, $entry['base_program_id']))
            ->pluck('college_id')->unique()->values()->all();
    }

    /** Whether the user may see this program request. */
    public function canView(User $actor, RequestedProgram $program): bool
    {
        return $actor->can('curricula.view-all')
            || ($program->status === ApprovalStatus::APPROVED && $actor->can('curricula.view-approved'))
            || ($actor->can('curricula.view-assigned')
                && in_array($program->college_key, $this->colleges($actor), true));
    }

    /** Whether the user may edit this program request (its author, while draft or returned). */
    public function canEdit(User $actor, RequestedProgram $program): bool
    {
        return $actor->can('curricula.create')
            && (string) $program->user_id === (string) $actor->getKey()
            && in_array($program->college_key, $this->colleges($actor), true)
            && in_array($program->status, [ApprovalStatus::DRAFT, ApprovalStatus::RETURNED], true);
    }

    /** Saves a new or edited program request as a draft. */
    public function save(User $actor, ProgramSubmission $input, ?string $id = null): RequestedProgram
    {
        abort_unless($actor->can('curricula.create'), 403);
        abort_unless(in_array($input->college, $this->colleges($actor), true), 403);
        $normalize = static fn ($name) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
        foreach ($this->programManifest->inventoryPrograms() as $entry) {
            if (in_array($normalize($input->name), array_map($normalize, [
                $entry['base_program_name'], $entry['source_base_program_name'] ?? $entry['base_program_name'],
            ]), true)) {
                throw ValidationException::withMessages(['name' => 'This program already exists. Choose it in curriculum entry.']);
            }
        }
        try {
            return $actor->getConnection()->transaction(function () use ($actor, $input, $id, $normalize) {
                $program = $id ? RequestedProgram::whereKey($id)->lockForUpdate()->firstOrFail()
                    : new RequestedProgram(['id' => (string) Str::uuid(), 'user_id' => $actor->getKey(),
                        'status' => ApprovalStatus::DRAFT, 'edit_count' => 1, 'history' => []]);
                if ($id) {
                    abort_unless($this->canEdit($actor, $program), 403);
                    $this->checkRevision($program, $input->revision);
                }
                $program->fill([
                    'college_key' => $input->college, 'name' => $input->name,
                    'checklist_structure' => $input->checklistStructure,
                    // Reserve the base name across pending and approved requests, including retries.
                    'identity_hash' => hash('sha256', $normalize($input->name)),
                ]);
                // The program belongs to the requesting chair's department; a department in another college cannot own it.
                if (! $id) {
                    $department = $actor->curriculum_department_key;
                    $program->department_key = $department !== null && str_starts_with($department, $input->college.':')
                        ? $department : null;
                } elseif ($program->isDirty('college_key')) {
                    $program->department_key = null;
                }
                $detailsChanged = $program->isDirty(['college_key', 'name', 'checklist_structure']);
                $program->save();
                $majorsChanged = $this->saveMajors($program, $input->majors);
                if ($id && ($detailsChanged || $majorsChanged)) {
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

    /** Admin sets the department that owns a program request; it must belong to the request's college. */
    public function setDepartment(User $actor, string $id, string $department): RequestedProgram
    {
        abort_unless($actor->can('curricula.manage-access'), 403);
        $program = RequestedProgram::findOrFail($id);
        if (! in_array($department, array_column($this->departments($program->college_key), 'id'), true)) {
            throw ValidationException::withMessages(['department' => "Choose a department in this program's college."]);
        }
        $program->department_key = $department;
        $program->save();

        return $program;
    }

    /** The departments of one college (id and name), as the manifest lists them. */
    public function departments(string $college): array
    {
        return array_values(array_filter(
            $this->programManifest->reference()['departments'],
            fn (array $department) => $department['college_id'] === $college,
        ));
    }

    /** Submits, approves (with its CAIS mapping) or returns a program request. */
    public function transition(
        User $actor,
        string $id,
        string $action,
        int $revision,
        ?string $remarks,
        ?int $courseId,
        array $majorMappings,
    ): void {
        $actor->getConnection()->transaction(function () use ($actor, $id, $action, $revision, $remarks, $courseId, $majorMappings) {
            $program = RequestedProgram::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canView($actor, $program), 403);
            $this->checkRevision($program, $revision);
            $previous = $program->status;
            if ($action === 'submit') {
                abort_unless($this->canEdit($actor, $program), 403);
                if ($previous === ApprovalStatus::RETURNED && $program->edit_count <= $program->returned_edit_count) {
                    throw ValidationException::withMessages(['program' => 'Save corrections before submitting this program again.']);
                }
                $program->status = ApprovalStatus::SUBMITTED;
            } else {
                abort_unless($actor->can($action === 'approve' ? 'curricula.approve' : 'curricula.return'), 403);
                if ($previous !== ApprovalStatus::SUBMITTED) {
                    throw ValidationException::withMessages(['program' => 'Only a program For Approval can receive a decision.']);
                }
                if ($action === 'approve') {
                    $this->validateMapping($program, $courseId, $majorMappings);
                    $program->fill(['status' => ApprovalStatus::APPROVED, 'course_id' => $courseId,
                        'mapping_database' => DB::connection(config('curriculum.connection'))->getDatabaseName()]);
                    foreach ($program->majors as $major) {
                        $major->update(['major_id' => $majorMappings[$major->id]]);
                    }
                } elseif ($action === 'return') {
                    if (trim($remarks ?? '') === '') {
                        throw ValidationException::withMessages(['remarks' => 'Enter the corrections required.']);
                    }
                    $program->status = ApprovalStatus::RETURNED;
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

    private function checkRevision(RequestedProgram $program, ?int $revision): void
    {
        if ($program->edit_count !== $revision) {
            throw ValidationException::withMessages(['program' => 'This program has changed. Refresh before continuing.']);
        }
    }

    private function saveMajors(RequestedProgram $program, array $input): bool
    {
        $existing = $program->majors()->get()->keyBy('id');
        foreach ($input as $index => $major) {
            if (filled($major['id'] ?? null) && ! $existing->has($major['id'])) {
                throw ValidationException::withMessages(["majors.$index.id" => 'This major does not belong to this program. Refresh the request.']);
            }
        }
        $changed = $existing->pluck('name')->values()->all() !== array_column($input, 'name');
        // Clear active name reservations before renaming/reordering, including swaps.
        $program->majors()->update(['name_key' => null]);
        $retained = [];
        foreach ($input as $position => $fields) {
            $id = $fields['id'] ?? $existing->firstWhere('name', $fields['name'])?->id ?? (string) Str::uuid();
            $major = $existing->get($id) ?? new ProgramMajor([
                'id' => $id, 'program_request_id' => $program->id,
                'entry_key' => $program->programKey().'-major-'.$id,
            ]);
            $major->setAttribute('name_key', null)->syncOriginalAttribute('name_key');
            $major->fill(['name' => $fields['name'], 'position' => $position,
                'name_key' => hash('sha256', mb_strtolower($fields['name']))])->save();
            $retained[] = $id;
        }
        $program->majors()->whereNotIn('id', $retained)->delete();
        $program->unsetRelation('majors');

        return $changed;
    }

    private function validateMapping(RequestedProgram $program, ?int $courseId, array $majorMappings): void
    {
        $collegeId = $this->programMappings->college($program->college_key);
        $course = $courseId ? Program::find($courseId) : null;
        if (! $collegeId || ! $course || (int) $course->college_id !== $collegeId
            || mb_strtolower(trim($course->course_desc)) !== mb_strtolower(trim($program->name))) {
            throw ValidationException::withMessages(['course_id' => 'Select the matching CAIS program in this college. Its full name must match the request.']);
        }
        if (array_diff(array_keys($majorMappings), $program->majors->pluck('id')->all()) !== []) {
            throw ValidationException::withMessages(['major_mappings' => 'Only the listed program majors can be mapped.']);
        }
        foreach ($program->majors as $requested) {
            $majorId = $majorMappings[$requested->id] ?? null;
            $major = $majorId ? Major::find($majorId) : null;
            if (! $major || (int) $major->course_id !== $courseId
                || mb_strtolower(trim($major->name)) !== mb_strtolower($requested->name)) {
                throw ValidationException::withMessages([
                    'major_mappings.'.$requested->id => 'Select the matching CAIS major for '.$requested->name.'.',
                ]);
            }
        }
    }
}
