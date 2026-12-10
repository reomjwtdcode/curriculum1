<?php

namespace App\Services\Curriculum\Access;

use App\Data\Curriculum\CurriculumRecord;
use App\Models\Curriculum\ProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Reference\ProgramManifest;

/**
 * The one place for record-level permission rules (may this user see / edit / download this curriculum?).
 * ProgramManifest is looked up with app() when needed instead of being constructor-injected: it depends on
 * AccessScope too, and two classes that need each other cannot both be built first.
 */
class AccessScope
{
    /** Whether the user may open the curriculum module at all. */
    public function canEnter(?User $user): bool
    {
        return $user && $user->canAny([
            'curricula.view-approved', 'curricula.view-assigned', 'curricula.view-all',
        ]);
    }

    /**
     * Whether the user sees only their assigned programs: a Department Chair without view-approved or view-all.
     * The catalog then loads just those programs (CatalogRepository).
     */
    public function seesAssignedOnly(?User $user): bool
    {
        return $user !== null
            && $user->can('curricula.view-assigned')
            && ! $user->canAny(['curricula.view-approved', 'curricula.view-all']);
    }

    /**
     * Whether the user sees only their own department's programs: a department chair (department set in Manage
     * access) who sees assigned programs only. The explorer hides its college and department filters for them.
     */
    public function seesOwnDepartmentOnly(?User $user): bool
    {
        return $user?->curriculum_department_key !== null && $this->seesAssignedOnly($user);
    }

    /**
     * The line under the user's name in the workspace top bar: which department the user works as (Nov 24).
     * - A chair with a department: "<department> · <college>".
     * - Super Admin, OAD Admin, OLOI Approver or OLOI Viewer (they see every department): "<role> · All departments",
     *   for example "OAD Admin · All departments".
     * - A chair with an explicit program list, or whose department is no longer in the program list:
     *   "Department Chair · Assigned programs".
     * Null for a user without curriculum access. Describes the scope only; it decides nothing.
     */
    public function scopeLabel(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }
        $department = $user->curriculum_department_key !== null
            ? app(ProgramManifest::class)->department($user->curriculum_department_key)
            : null;
        if ($department !== null) {
            return $department['name'].' · '.$department['college_name'];
        }
        if ($user->can('curricula.view-all')) {
            $role = collect(Roles::ALL_DEPARTMENTS)->first(fn (string $role) => $user->hasRole($role));

            return ($role !== null ? $role.' · ' : '').'All departments';
        }

        return $user->can('curricula.view-assigned') ? Roles::CHAIR.' · Assigned programs' : null;
    }

    /**
     * Every program key (from ProgramManifest::reference()) this user is assigned to.
     * Built from the same rule as assigned(), so pages that list programs and pages that check
     * one program always agree. Department chairs get their department's programs live,
     * including programs added to the department after they were assigned.
     */
    public function programKeys(User $user): array
    {
        // Load the assignment rows once for the whole list instead of once per program.
        $assignments = ProgramAssignment::where('user_id', $user->getKey())->pluck('program_key');

        return collect(app(ProgramManifest::class)->reference()['programs'])->pluck('id')
            ->filter(fn ($program) => $this->assignedUsing($user, $program, $assignments))->values()->all();
    }

    /**
     * The one rule for "is this program assigned to this chair?".
     * - Department chairs (users.curriculum_department_key set): the program's departments in the
     *   inventory, read live. Their ProgramAssignment rows are only a display snapshot.
     * - Chairs assigned an explicit program list (no department key): their ProgramAssignment rows.
     */
    public function assigned(User $user, string $program): bool
    {
        return $this->assignedUsing($user, $program, null);
    }

    /** @param \Illuminate\Support\Collection|null $assignments Preloaded rows, or null to read them now. */
    private function assignedUsing(User $user, string $program, ?\Illuminate\Support\Collection $assignments): bool
    {
        $inventory = collect(app(ProgramManifest::class)->inventoryPrograms());
        if ($user->curriculum_department_key !== null) {
            $entry = $inventory->firstWhere('id', $program) ?? $inventory->firstWhere('base_program_id', $program);

            return in_array($user->curriculum_department_key, array_column($entry['departments'] ?? [], 'id'), true);
        }
        $assignments ??= ProgramAssignment::where('user_id', $user->getKey())->pluck('program_key');
        if ($assignments->contains($program)) {
            return true;
        }
        $entry = $inventory->firstWhere('id', $program);
        if (! $entry) {
            $specialty = $inventory->firstWhere('base_program_id', $program);
            $entry = $specialty ? [...$specialty, 'major_name' => null] : null;
        }
        if (! $entry) {
            return false;
        }
        // A specialty-only assignment cannot grant unrestricted access to its base program.
        if ($entry['major_name'] === null) {
            $siblings = $inventory->where('base_program_id', $program)->pluck('id');

            return $siblings->isNotEmpty() && $siblings->diff($assignments)->isEmpty();
        }

        return false;
    }

    /** Whether the user may create a curriculum for this program (a Chair assigned to it). */
    public function canCreate(?User $user, string $program): bool
    {
        return $user && $user->can('curricula.create') && $this->assigned($user, $program);
    }

    /*
     * The record checks below take a CurriculumRecord or a record/catalog array (cleanup Step 8 item 3):
     * arrays are converted once with CurriculumRecord::from(), so callers can switch to the DTO one at a time.
     */

    public function canView(?User $user, CurriculumRecord|array $record): bool
    {
        return $this->canViewUsing(
            $user,
            CurriculumRecord::from($record),
            null,
            $this->permissionAnswers($user),
            $this->statusLimit($user),
        );
    }

    /**
     * canView() for many records: returns fn (CurriculumRecord|array $record): bool using the same rule, with
     * the user's assignment rows loaded once and each permission asked once (not once per record).
     */
    public function viewChecker(?User $user): \Closure
    {
        $assignments = $user ? ProgramAssignment::where('user_id', $user->getKey())->pluck('program_key') : null;
        $can = $this->permissionAnswers($user);
        $limit = $this->statusLimit($user);

        return fn (CurriculumRecord|array $record): bool
            => $this->canViewUsing($user, CurriculumRecord::from($record), $assignments, $can, $limit);
    }

    /** canCompare() for many records, with the assignment rows and permissions loaded once (see viewChecker()). */
    public function compareChecker(?User $user): \Closure
    {
        $assignments = $user ? ProgramAssignment::where('user_id', $user->getKey())->pluck('program_key') : null;
        $can = $this->permissionAnswers($user);
        $limit = $this->statusLimit($user);
        $isChair = $user?->hasRole(Roles::CHAIR) ?? false;

        return function (CurriculumRecord|array $record) use ($user, $assignments, $can, $limit, $isChair): bool {
            $record = CurriculumRecord::from($record);

            return $this->canViewUsing($user, $record, $assignments, $can, $limit)
                && (! $isChair || $this->assignedUsing($user, $this->program($record), $assignments));
        };
    }

    /**
     * The statuses this user sees, in ApprovalStatus::LABELS order, for status filters and lists. Every status for a
     * user its roles do not limit (Super Admin, Department Chairs); none without a user.
     */
    public function visibleStatuses(?User $user): array
    {
        if ($user === null) {
            return [];
        }
        $limit = $this->statusLimit($user);

        return array_values(array_filter(
            array_keys(ApprovalStatus::LABELS),
            fn (string $status) => $limit === null || in_array($status, $limit, true),
        ));
    }

    /**
     * The statuses the user's office roles let it see among every department's curricula (Roles::VISIBLE_STATUSES,
     * the union when it has several), or null when they do not limit it: no listed role, or also an all-departments
     * role that is not listed (the Super Admin).
     */
    private function statusLimit(?User $user): ?array
    {
        $roles = $user?->getRoleNames()->all() ?? [];
        $listed = array_values(array_intersect($roles, array_keys(Roles::VISIBLE_STATUSES)));
        $unlisted = array_diff(array_intersect($roles, Roles::ALL_DEPARTMENTS), $listed);
        if ($listed === [] || $unlisted !== []) {
            return null;
        }

        return array_values(array_unique(array_merge(...array_map(fn (string $role) => Roles::VISIBLE_STATUSES[$role], $listed))));
    }

    /**
     * @param \Closure(string): bool $can answers "does the user have this permission?" (see permissionAnswers())
     * @param list<string>|null $limit statuses curricula.view-all covers (statusLimit()); null for every status
     */
    private function canViewUsing(
        ?User $user,
        CurriculumRecord $record,
        ?\Illuminate\Support\Collection $assignments,
        \Closure $can,
        ?array $limit,
    ): bool {
        if (! $user || $record->removedAt !== null) {
            return false;
        }
        // Every department, but an office role only in its statuses; otherwise the rules below still apply.
        if ($can('curricula.view-all') && ($limit === null || in_array($record->status, $limit, true))) {
            return true;
        }
        if ($this->ownsProposal($user, $record) && $can('curricula.revise-approved')) {
            return true;
        }
        if ($record->status === ApprovalStatus::APPROVED && $can('curricula.view-approved')) {
            return true;
        }

        return $can('curricula.view-assigned')
            && $this->assignedUsing($user, $this->program($record), $assignments);
    }

    /**
     * fn (string $permission): bool for one user that asks each permission once and remembers the answer.
     * A permission check costs about 0.15 ms, and list checks ask the same few for every record.
     */
    private function permissionAnswers(?User $user): \Closure
    {
        $answers = [];

        return function (string $permission) use ($user, &$answers): bool {
            return $answers[$permission] ??= ($user?->can($permission) ?? false);
        };
    }

    /**
     * Program of Study (Final Version) and OAD Checklist PDFs: approved, non-proposal records the user can view, for
     * users with curricula.download (Super Admin, OAD Admin, OLOI Approver, Department Chairs). The OLOI Viewer views
     * records but downloads nothing (MD/31).
     */
    public function canDownload(?User $user, CurriculumRecord|array $record): bool
    {
        $record = CurriculumRecord::from($record);

        return $record->status === ApprovalStatus::APPROVED
            && ! $record->isProposal
            && $this->canView($user, $record)
            && $user->can('curricula.download');
    }

    /**
     * The Program of Study sent to CHED (the Contents Noted checklist): only while the curriculum is Waiting for
     * CHED, for users with curricula.download (the OLOI Approver sends it), Chairs only for their programs.
     */
    public function canDownloadChedSubmission(?User $user, CurriculumRecord|array $record): bool
    {
        $record = CurriculumRecord::from($record);

        return $record->status === ApprovalStatus::AWAITING_CHED
            && $this->canView($user, $record)
            && $user->can('curricula.download');
    }

    /**
     * The change log page of a record's series: every all-departments role (view-all) for every curriculum, and
     * Department Chairs only for their assigned programs. Others (for example view-approved alone) cannot.
     */
    public function canViewChangeLog(?User $user, CurriculumRecord|array $record): bool
    {
        $record = CurriculumRecord::from($record);
        if (! $this->canView($user, $record)) {
            return false;
        }

        return $user->can('curricula.view-all')
            || ($user->hasRole(Roles::CHAIR) && $this->assigned($user, $this->program($record)));
    }

    /** The change log PDF: whoever sees the change log page and may download (not the OLOI Viewer). */
    public function canDownloadChangeLog(?User $user, CurriculumRecord|array $record): bool
    {
        return $this->canViewChangeLog($user, $record) && $user->can('curricula.download');
    }

    /**
     * Semester notes (stored as semester comments): while the curriculum is a draft or OLOI has returned it, by
     * someone who may edit it. Locked once it is submitted.
     */
    public function canCommentOnSemesters(?User $user, CurriculumRecord|array $record): bool
    {
        $record = CurriculumRecord::from($record);

        return in_array($record->status, [ApprovalStatus::DRAFT, ApprovalStatus::RETURNED], true)
            && $this->canEdit($user, $record);
    }

    /**
     * OAD (Admin) enters the BOR Resolution No. and form code on records it can download, and already while the
     * curriculum is Waiting for CHED: the CHED submission version prints the BOR number too.
     */
    public function canManageOadDetails(?User $user, CurriculumRecord|array $record): bool
    {
        $record = CurriculumRecord::from($record);

        return $user !== null
            && $user->can('curricula.manage-oad-details')
            && ($this->canDownload($user, $record)
                || ($record->status === ApprovalStatus::AWAITING_CHED && $this->canView($user, $record)));
    }

    /**
     * Whether the user may edit this record (drafts/returned for assigned Chairs, approved ones with the revise
     * permission). Never the OAD Admin or the Super Admin.
     */
    public function canEdit(?User $user, CurriculumRecord|array $record): bool
    {
        $record = CurriculumRecord::from($record);
        if (! $this->canView($user, $record) || $user->hasAnyRole([Roles::OAD_ADMIN, Roles::SUPER_ADMIN])) {
            return false;
        }
        if ($record->status === ApprovalStatus::APPROVED) {
            return $user->can('curricula.revise-approved');
        }
        $editable = in_array($record->status, [ApprovalStatus::DRAFT, ApprovalStatus::RETURNED], true);
        if ($editable && $this->ownsProposal($user, $record) && $user->can('curricula.revise-approved')) {
            return true;
        }

        return $editable
            && $user->can('curricula.edit-draft')
            && $this->assigned($user, $this->program($record));
    }

    /** Whether the user may compare this record (a Chair only within their own programs). */
    public function canCompare(?User $user, CurriculumRecord|array $record): bool
    {
        $record = CurriculumRecord::from($record);

        return $this->canView($user, $record)
            && (! $user->hasRole(Roles::CHAIR) || $this->assigned($user, $this->program($record)));
    }

    /** Whether the user may submit this record to OLOI. */
    public function canSubmit(User $user, CurriculumRecord|array $record): bool
    {
        $record = CurriculumRecord::from($record);

        return ($this->canEdit($user, $record) && $record->isProposal)
            || ($user->can('curricula.submit') && $this->assigned($user, $this->program($record)));
    }

    private function ownsProposal(User $user, CurriculumRecord $record): bool
    {
        return $record->isProposal && (string) $record->proposalOwnerId === (string) $user->getKey();
    }

    /** A record without a program is assigned to no one. */
    private function program(CurriculumRecord $record): string
    {
        return $record->programId ?? '';
    }
}
