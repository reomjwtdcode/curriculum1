<?php

namespace App\Services\Curriculum\Access;

use App\Models\Curriculum\ProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Reference\ProgramRequestService;

class AccessScope
{
    public function canEnter(?User $user): bool
    {
        return $user && $user->hasAnyPermission([
            'curricula.view-approved', 'curricula.view-assigned', 'curricula.view-all',
        ]);
    }

    public function assigned(User $user, string $program): bool
    {
        if ($user->curriculum_department_key !== null) {
            $inventory = collect(app(ProgramManifest::class)->inventoryPrograms());
            $entry = $inventory->firstWhere('id', $program) ?? $inventory->firstWhere('base_program_id', $program);

            return in_array($user->curriculum_department_key, array_column($entry['departments'] ?? [], 'id'), true);
        }
        $assignments = ProgramAssignment::where('user_id', $user->getKey())->pluck('program_key');
        if ($assignments->contains($program)) {
            return true;
        }
        $manifest = app(ProgramManifest::class);
        $entry = collect(str_starts_with($program, 'program-') ? $manifest->reference()['programs'] : $manifest->inventoryPrograms())
            ->firstWhere('id', $program);
        if (! $entry && ! str_starts_with($program, 'program-')) {
            $specialty = collect($manifest->inventoryPrograms())->firstWhere('base_program_id', $program);
            $entry = $specialty ? [...$specialty, 'major_name' => null] : null;
        }
        if (! $entry) {
            return false;
        }
        if (isset($entry['program_request_id'])) {
            return in_array($entry['college_id'], app(ProgramRequestService::class)->colleges($user), true);
        }
        // A specialty-only assignment cannot grant unrestricted access to its base program.
        if ($entry['major_name'] === null) {
            $siblings = collect($manifest->inventoryPrograms())->where('base_program_id', $program)->pluck('id');

            return $siblings->isNotEmpty() && $siblings->diff($assignments)->isEmpty();
        }

        return false;
    }

    public function canCreate(?User $user, string $program): bool
    {
        return $user && $user->hasPermissionTo('curricula.create') && $this->assigned($user, $program);
    }

    public function canView(?User $user, array $record): bool
    {
        if (! $user || ! empty($record['removed_at'])) {
            return false;
        }
        if ($user->hasPermissionTo('curricula.view-all')) {
            return true;
        }
        if (($record['is_proposal'] ?? false) && $user->hasPermissionTo('curricula.revise-approved')
            && (string) ($record['proposal_owner_id'] ?? '') === (string) $user->getKey()) {
            return true;
        }
        if (($record['approval_status'] ?? 'draft') === 'approved'
            && $user->hasPermissionTo('curricula.view-approved')) {
            return true;
        }

        return $user->hasPermissionTo('curricula.view-assigned')
            && $this->assigned($user, $record['program_id']);
    }

    public function canDownload(?User $user, array $record): bool
    {
        return ($record['approval_status'] ?? '') === 'approved'
            && ! ($record['is_proposal'] ?? false)
            && $this->canView($user, $record);
    }

    public function canEdit(?User $user, array $record): bool
    {
        if (! $this->canView($user, $record) || $user->hasRole(Roles::ADMIN)) {
            return false;
        }
        $status = $record['approval_status'] ?? 'draft';
        if ($status === 'approved') {
            return $user->hasPermissionTo('curricula.revise-approved');
        }

        if (in_array($status, ['draft', 'returned'], true) && ($record['is_proposal'] ?? false)
            && $user->hasPermissionTo('curricula.revise-approved')
            && (string) ($record['proposal_owner_id'] ?? '') === (string) $user->getKey()) {
            return true;
        }

        return in_array($status, ['draft', 'returned'], true)
            && $user->hasPermissionTo('curricula.edit-draft')
            && $this->assigned($user, $record['program_id']);
    }

    public function canCompare(?User $user, array $record): bool
    {
        return $this->canView($user, $record)
            && (! $user->hasRole(Roles::CHAIR) || $this->assigned($user, $record['program_id']));
    }

    public function canSubmit(User $user, array $record): bool
    {
        return ($this->canEdit($user, $record) && ($record['is_proposal'] ?? false))
            || ($user->hasPermissionTo('curricula.submit') && $this->assigned($user, $record['program_id']));
    }
}
