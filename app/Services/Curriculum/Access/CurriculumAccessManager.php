<?php

namespace App\Services\Curriculum\Access;

use App\Models\CurriculumProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CurriculumAccessManager
{
    public function assignDepartment(User $actor, User $target, string $role, ?string $college, ?string $department): void
    {
        abort_unless($actor->hasPermissionTo('curricula.manage-access'), 403);
        $reference = app(ProgramManifest::class)->reference();
        $departments = array_filter($reference['departments'], fn ($entry) => $entry['college_id'] === $college);
        Validator::make(compact('college', 'department'), [
            'college' => [$role === CurriculumRoles::CHAIR ? 'required' : 'nullable', Rule::in(array_column($reference['colleges'], 'id'))],
            'department' => [$role === CurriculumRoles::CHAIR ? 'required' : 'nullable', Rule::in(array_column($departments, 'id'))],
        ])->validate();
        $programs = $role === CurriculumRoles::CHAIR
            ? array_column(array_filter($reference['programs'], fn ($program) => in_array($department, array_column($program['departments'] ?? [], 'id'), true)), 'id')
            : [];

        $this->assign($actor, $target, $role, $programs, $role === CurriculumRoles::CHAIR ? $department : null);
    }

    public function assign(User $actor, User $target, string $role, array $programs, ?string $department = null): void
    {
        abort_unless($actor->hasPermissionTo('curricula.manage-access'), 403);
        // Prevent accidentally removing the current administrator's access.
        abort_if($actor->is($target) && $role !== CurriculumRoles::ADMIN, 422, 'Ask another administrator to change your role.');
        Validator::make(compact('role', 'programs'), [
            'role' => [Rule::in(array_keys(CurriculumRoles::PERMISSIONS))],
            'programs' => ['array', 'max:100'],
            'programs.*' => ['string', 'distinct', Rule::in(array_column(app(ProgramManifest::class)->reference()['programs'], 'id'))],
        ])->validate();
        DB::connection($target->getConnectionName())->transaction(function () use ($target, $role, $programs, $department) {
            User::whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            // Preserve roles owned by other CAIS modules.
            $otherRoles = $target->roles->pluck('name')->diff(array_keys(CurriculumRoles::PERMISSIONS))->all();
            $target->syncRoles([...$otherRoles, $role]);
            $target->curriculum_department_key = $department;
            $target->save();
            CurriculumProgramAssignment::where('user_id', $target->getKey())->delete();
            if ($role === CurriculumRoles::CHAIR) {
                foreach ($programs as $program) {
                    CurriculumProgramAssignment::create(['user_id' => $target->getKey(), 'program_key' => $program]);
                }
            }
        });
    }
}
