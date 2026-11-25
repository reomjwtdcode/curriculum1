<?php

namespace App\Services\Curriculum\Access;

use App\Models\Curriculum\ProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AccessManager
{
    public function __construct(
        private readonly ProgramManifest $programManifest,
    ) {
    }

    /** The Super Admin gives a user a role; a Chair also gets a department, which decides their programs. */
    public function assignDepartment(User $actor, User $target, string $role, ?string $college, ?string $department): void
    {
        abort_unless($actor->can('curricula.manage-access'), 403);
        $reference = $this->programManifest->reference();
        $departments = array_filter($reference['departments'], fn ($entry) => $entry['college_id'] === $college);
        Validator::make(compact('college', 'department'), [
            'college' => [$role === Roles::CHAIR ? 'required' : 'nullable', Rule::in(array_column($reference['colleges'], 'id'))],
            'department' => [$role === Roles::CHAIR ? 'required' : 'nullable', Rule::in(array_column($departments, 'id'))],
        ])->validate();
        $programs = $role === Roles::CHAIR
            ? array_column(array_filter(
                $reference['programs'],
                fn ($program) => in_array($department, array_column($program['departments'] ?? [], 'id'), true),
            ), 'id')
            : [];

        $this->assign($actor, $target, $role, $programs, $role === Roles::CHAIR ? $department : null);
    }

    /** The Super Admin gives a user a role and (for a Chair) programs; other CAIS modules' roles are kept. */
    public function assign(User $actor, User $target, string $role, array $programs, ?string $department = null): void
    {
        abort_unless($actor->can('curricula.manage-access'), 403);
        // A Super Admin cannot change their own role, so the last one cannot lock everyone out of Manage access.
        abort_if($actor->is($target) && $role !== Roles::SUPER_ADMIN, 422, 'Ask another Super Admin to change your role.');
        Validator::make(compact('role', 'programs'), [
            'role' => [Rule::in(array_keys(Roles::PERMISSIONS))],
            'programs' => ['array', 'max:100'],
            'programs.*' => ['string', 'distinct', Rule::in(array_column($this->programManifest->reference()['programs'], 'id'))],
        ])->validate();
        DB::connection($target->getConnectionName())->transaction(function () use ($target, $role, $programs, $department) {
            User::whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            // Preserve roles owned by other CAIS modules.
            $otherRoles = $target->roles->pluck('name')->diff(array_keys(Roles::PERMISSIONS))->all();
            $target->syncRoles([...$otherRoles, $role]);
            $target->curriculum_department_key = $department;
            $target->save();
            ProgramAssignment::where('user_id', $target->getKey())->delete();
            // For a department chair these rows are only a snapshot for the admin access page;
            // access decisions use the department live (AccessScope::assigned()).
            if ($role === Roles::CHAIR) {
                foreach ($programs as $program) {
                    ProgramAssignment::create(['user_id' => $target->getKey(), 'program_key' => $program]);
                }
            }
        });
    }
}
