<?php

namespace App\Services\Curriculum\Access;

use App\Models\CurriculumProgramAssignment;
use App\Models\User;

class CurriculumAccess
{
    public function canEnter(?User $user): bool
    {
        return $user && $user->hasAnyPermission([
            'curricula.view-approved', 'curricula.view-assigned', 'curricula.view-all',
        ]);
    }

    public function assigned(User $user, string $program): bool
    {
        return CurriculumProgramAssignment::where('user_id', $user->getKey())
            ->where('program_key', $program)->exists();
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
        if (($record['approval_status'] ?? 'draft') === 'approved'
            && $user->hasPermissionTo('curricula.view-approved')) {
            return true;
        }

        return $user->hasPermissionTo('curricula.view-assigned')
            && $this->assigned($user, $record['program_id']);
    }

    public function canEdit(?User $user, array $record): bool
    {
        if (! $this->canView($user, $record)) {
            return false;
        }
        $status = $record['approval_status'] ?? 'draft';
        if ($status === 'approved') {
            return $user->hasPermissionTo('curricula.revise-approved');
        }

        return in_array($status, ['draft', 'returned'], true)
            && $user->hasPermissionTo('curricula.edit-draft')
            && $this->assigned($user, $record['program_id']);
    }
}
