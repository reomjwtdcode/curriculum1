<?php

namespace Tests\Feature;

use App\Data\Curriculum\CurriculumRecord;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Permission;
use App\Models\User;
use App\Policies\CurriculumPolicy;
use App\Services\Curriculum\Access\AccessManager;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Cleanup Step 8 item 2: CurriculumPolicy (for models) and the named record Gates (for arrays) must give
 * exactly the answers AccessScope gives, for every role.
 */
class CurriculumPolicyTest extends TestCase
{
    private const ASSIGNED = 'bachelor-of-science-in-agriculture';

    private const OTHER = 'bachelor-of-science-in-information-technology';

    public function test_policy_and_named_gates_match_access_scope_for_every_role(): void
    {
        $users = $this->users();
        $rows = $this->rows($users['reviser']);
        $this->assertSame(CurriculumPolicy::class, get_class(Gate::getPolicyFor(CurriculumProposal::class)));
        $this->assertSame(CurriculumPolicy::class, get_class(Gate::getPolicyFor(CurriculumPublication::class)));

        $scope = app(AccessScope::class);
        $checks = [
            // policy ability => [AccessScope method, named Gate for arrays or null]
            'view' => ['canView', null],
            'edit' => ['canEdit', 'edit-curriculum'],
            'submit' => ['canSubmit', 'submit-curriculum'],
            'download' => ['canDownload', 'download-curriculum'],
        ];
        $allowed = 0;
        foreach ($users as $name => $user) {
            $gate = Gate::forUser($user);
            foreach ($rows as $row) {
                $record = $row->record();
                $dto = CurriculumRecord::fromModel($row);
                foreach ($checks as $ability => [$method, $namedGate]) {
                    $expected = $scope->{$method}($user, $record);
                    $label = $name.' '.$ability.' '.$row->record_id;
                    // Step 8 item 3: the DTO built from the row gives the same answer as the array.
                    $this->assertSame($expected, $scope->{$method}($user, $dto), 'AccessScope (DTO): '.$label);
                    $this->assertSame($expected, $gate->allows($ability, $row), 'Policy (model): '.$label);
                    if ($namedGate !== null) {
                        $this->assertSame($expected, $gate->allows($namedGate, [$record]), 'Named Gate (array): '.$label);
                    }
                    $allowed += $expected ? 1 : 0;
                }
            }
        }
        // The sample must exercise both answers, or the comparison proves little.
        $this->assertGreaterThan(0, $allowed);
        $this->assertLessThan(count($users) * count($rows) * count($checks), $allowed);

        // Guests are refused by every record check.
        foreach ($rows as $row) {
            foreach (array_keys($checks) as $ability) {
                $this->assertFalse(Gate::forUser(null)->allows($ability, $row));
            }
            $this->assertFalse(Gate::forUser(null)->allows('edit-curriculum', [$row->record()]));
        }
    }

    /** @return array<string, User> */
    private function users(): array
    {
        $admin = $this->user(Roles::OAD_ADMIN);
        $departmentChair = $this->user(Roles::CHAIR);
        app(AccessManager::class)->assignDepartment($this->user(Roles::SUPER_ADMIN), $departmentChair, Roles::CHAIR, 'agriculture', 'agriculture:animal-science');
        $listChair = $this->user(Roles::CHAIR);
        $listChair->curriculumPrograms()->create(['program_key' => self::ASSIGNED]);
        $reviser = $this->user(Roles::CHAIR);
        foreach (['curricula.revise-approved', 'curricula.view-approved'] as $permission) {
            $reviser->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return [
            'super admin' => $this->user(Roles::SUPER_ADMIN), 'admin' => $admin, 'oloi' => $this->user(Roles::OLOI_APPROVER),
            'oloi viewer' => $this->user(Roles::OLOI_VIEWER), 'department chair' => $departmentChair,
            'program-list chair' => $listChair, 'reviser' => $reviser,
        ];
    }

    /** Proposals and publications for an assigned and an unassigned program, in every status. */
    private function rows(User $reviser): array
    {
        $rows = [];
        foreach ([self::ASSIGNED, self::OTHER] as $p => $program) {
            $mapping = config('curriculum_publication.programs')[$program];
            foreach (['draft', 'submitted', 'returned', 'approved'] as $s => $status) {
                $id = 'manual-'.hash('sha256', $program.$status.'proposal');
                $rows[] = CurriculumProposal::create([
                    'record_id' => $id, 'course_id' => $mapping['course_id'], 'major_id' => $mapping['major_id'], 'open_series_id' => $id,
                    'source_record' => ['id' => $id, 'program_id' => $program, 'label' => 'Proposal', 'subjects' => [],
                        'approval_status' => $status, 'version' => null, 'is_proposal' => true,
                        // Half the proposals belong to the reviser, so the owner rule is exercised.
                        'proposal_owner_id' => ($p + $s) % 2 ? (string) $reviser->id : 'someone-else'],
                ]);
                $id = 'manual-'.hash('sha256', $program.$status.'publication');
                $curriculumId = DB::connection(config('curriculum.connection'))->table('tbl_curriculum')->insertGetId(['code' => $id]);
                $rows[] = CurriculumPublication::create([
                    'record_id' => $id, 'record_hash' => str_repeat('0', 64), 'curriculum_id' => $curriculumId,
                    'course_id' => $mapping['course_id'], 'major_id' => $mapping['major_id'], 'subject_ids' => [],
                    'source_record' => ['id' => $id, 'program_id' => $program, 'label' => 'Publication', 'subjects' => [],
                        'approval_status' => $status, 'version' => 1],
                ]);
            }
        }

        return $rows;
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
