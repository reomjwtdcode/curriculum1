<?php

namespace App\Policies;

use App\Data\Curriculum\CurriculumRecord;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;

/**
 * Record-level permissions for a saved curriculum (cleanup Step 8 item 2). The rules themselves live in
 * AccessScope; this class is the Laravel entry point to them.
 *
 * - With a model:  $user->can('edit', $proposal), Gate::authorize('edit', $publication)
 *   (registered for both models in AuthServiceProvider).
 * - With a catalog/record array: the named Gates 'edit-curriculum', 'submit-curriculum' and
 *   'download-curriculum' (AppServiceProvider) call the same methods, so Blade's @can(..., [$record]) works.
 */
class CurriculumPolicy
{
    public function __construct(private readonly AccessScope $access)
    {
    }

    public function view(User $user, CurriculumProposal|CurriculumPublication|array $curriculum): bool
    {
        return $this->access->canView($user, $this->record($curriculum));
    }

    public function edit(User $user, CurriculumProposal|CurriculumPublication|array $curriculum): bool
    {
        return $this->access->canEdit($user, $this->record($curriculum));
    }

    public function submit(User $user, CurriculumProposal|CurriculumPublication|array $curriculum): bool
    {
        return $this->access->canSubmit($user, $this->record($curriculum));
    }

    public function download(User $user, CurriculumProposal|CurriculumPublication|array $curriculum): bool
    {
        return $this->access->canDownload($user, $this->record($curriculum));
    }

    public function downloadChedSubmission(User $user, CurriculumProposal|CurriculumPublication|array $curriculum): bool
    {
        return $this->access->canDownloadChedSubmission($user, $this->record($curriculum));
    }

    public function manageOadDetails(User $user, CurriculumProposal|CurriculumPublication|array $curriculum): bool
    {
        return $this->access->canManageOadDetails($user, $this->record($curriculum));
    }

    public function viewChangeLog(User $user, CurriculumProposal|CurriculumPublication|array $curriculum): bool
    {
        return $this->access->canViewChangeLog($user, $this->record($curriculum));
    }

    public function commentOnSemesters(User $user, CurriculumProposal|CurriculumPublication|array $curriculum): bool
    {
        return $this->access->canCommentOnSemesters($user, $this->record($curriculum));
    }

    private function record(CurriculumProposal|CurriculumPublication|array $curriculum): CurriculumRecord
    {
        return is_array($curriculum) ? CurriculumRecord::fromArray($curriculum) : CurriculumRecord::fromModel($curriculum);
    }
}
